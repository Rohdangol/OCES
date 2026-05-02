<?php
session_start();
date_default_timezone_set('Asia/Kathmandu');
include("../config/db.php");

// Ensure teacher login
if (empty($_SESSION['teacher_id'])) {
    header("Location: ../login.php");
    exit();
}

$teacher_id  = (int) $_SESSION['teacher_id'];
$active_page = 'mycourse';

$course_id = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;
if ($course_id <= 0) {
    die("Invalid course.");
}

/* ---------------- Helpers ---------------- */
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* --------------------------------------------------
   Detect remarks column (optional)
-------------------------------------------------- */
$remarks_column = '';
if ($rs = $conn->query("SHOW COLUMNS FROM assignment_submission")) {
    $cols = [];
    while ($r = $rs->fetch_assoc()) $cols[] = $r['Field'];
    $rs->free();

    // prefer these names (you can add more)
    foreach (['remarks','teacher_remarks','feedback'] as $c) {
        if (in_array($c, $cols, true)) { $remarks_column = $c; break; }
    }
}

/* --------------------------------------------------
   Certificate auto-issue (>= 80% overall marks)
   Runs after a submission is graded (status reviewed)
-------------------------------------------------- */
function maybe_issue_certificate(mysqli $conn, int $student_id, int $course_id, float $threshold = 80.0): void {
    // Already issued?
    if ($chk = $conn->prepare("SELECT 1 FROM certificates WHERE student_id = ? AND course_id = ? LIMIT 1")) {
        $chk->bind_param("ii", $student_id, $course_id);
        $chk->execute();
        $chk->store_result();
        if ($chk->num_rows > 0) { $chk->close(); return; }
        $chk->close();
    }

    // Total marks for the course (all assignments)
    $total = 0;
    if ($st = $conn->prepare("SELECT COALESCE(SUM(total_mark),0) FROM assignment WHERE course_id = ?")) {
        $st->bind_param("i", $course_id);
        $st->execute();
        $st->bind_result($totalRaw);
        $st->fetch();
        $st->close();
        $total = (int)$totalRaw;
    }
    if ($total <= 0) return;

    // Earned marks (reviewed submissions only; others count as 0)
    $earned = 0;
    if ($st = $conn->prepare("
        SELECT COALESCE(SUM(COALESCE(s.marks_obtained,0)),0) AS earned
        FROM assignment a
        LEFT JOIN assignment_submission s
          ON s.assignment_id = a.assignment_id
         AND s.student_id = ?
         AND s.status = 'reviewed'
        WHERE a.course_id = ?
    ")) {
        $st->bind_param("ii", $student_id, $course_id);
        $st->execute();
        $st->bind_result($earnedRaw);
        $st->fetch();
        $st->close();
        $earned = (int)$earnedRaw;
    }

    $percent = ($earned / $total) * 100.0;
    if ($percent + 1e-9 < $threshold) return;

    // Issue certificate
    if ($ins = $conn->prepare("INSERT INTO certificates (student_id, course_id) VALUES (?, ?)")) {
        $ins->bind_param("ii", $student_id, $course_id);
        $ins->execute();
        $ins->close();
    }
}

/**
 * Fix file URLs safely:
 * - If DB stores: uploads/x.pdf  -> ../uploads/x.pdf
 * - If DB stores: ../uploads/x.pdf -> stays same
 * - If DB stores: /OCES/uploads/x.pdf -> stays same
 */
function file_url($path){
    $p = trim((string)$path);
    if ($p === '') return '';
    if (preg_match('#^https?://#i', $p)) return $p;
    if (str_starts_with($p, '../') || str_starts_with($p, '/')) return $p;
    return '../' . ltrim($p, '/');
}

/* --------------------------------------------------
   1) Load course (and verify the teacher is assigned)
-------------------------------------------------- */
$sqlCourse = "
    SELECT 
        c.course_id,
        c.course_name,
        COALESCE(NULLIF(c.description,''), '') AS description,
        COALESCE(NULLIF(c.category,''), '') AS category,
        COALESCE(NULLIF(c.duration,''), '') AS duration,
        COALESCE(NULLIF(c.level,''), '') AS level,
        COALESCE(NULLIF(t.fullname,''), t.username, 'You') AS teacher_name
    FROM courses c
    JOIN teachers t ON t.teacher_id = c.assigned_teacher
    WHERE c.course_id = ? AND c.assigned_teacher = ?
    LIMIT 1
";
$course = null;
if ($st = $conn->prepare($sqlCourse)) {
    $st->bind_param("ii", $course_id, $teacher_id);
    $st->execute();
    $res = $st->get_result();
    $course = $res->fetch_assoc();
    $st->close();
}
if (!$course) {
    die("Course not found, or you are not assigned to this course.");
}
/* --------------------------------------------------
   1.2) Course Skills (from course_skills table)
-------------------------------------------------- */
// Ensure table exists (in case DB didn't have it yet)
$conn->query("CREATE TABLE IF NOT EXISTS course_skills (
  skill_id    INT AUTO_INCREMENT PRIMARY KEY,
  course_id   INT NOT NULL,
  skill_text  VARCHAR(100) NOT NULL,
  skill_order TINYINT UNSIGNED DEFAULT 0,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT cs_course_fk FOREIGN KEY (course_id)
    REFERENCES courses(course_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$course_skills = [];
if ($st = $conn->prepare("
    SELECT skill_text
    FROM course_skills
    WHERE course_id = ?
    ORDER BY skill_order ASC, skill_id ASC
")) {
    $st->bind_param("i", $course_id);
    $st->execute();
    $rs = $st->get_result();
    while ($r = $rs->fetch_assoc()) {
        $course_skills[] = $r['skill_text'];
    }
    $st->close();
}


/* --------------------------------------------------
   1.5) Handle grading submission (POST)
-------------------------------------------------- */
$grade_success = '';
$grade_error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['grade_submission'])) {
    $submission_id  = isset($_POST['submission_id']) ? (int)$_POST['submission_id'] : 0;
    $marks_obtained = isset($_POST['marks_obtained']) ? (int)$_POST['marks_obtained'] : 0;
    $remarks_in     = trim((string)($_POST['remarks'] ?? ''));

    if ($submission_id <= 0) {
        $grade_error = "Invalid submission.";
    } else {
        $total_mark = null;
        $sub_student_id = 0;

        if ($chk = $conn->prepare("
            SELECT a.total_mark, s.student_id
            FROM assignment_submission s
            JOIN assignment a ON a.assignment_id = s.assignment_id
            WHERE s.submission_id = ? AND a.course_id = ?
            LIMIT 1
        ")) {
            $chk->bind_param("ii", $submission_id, $course_id);
            $chk->execute();
            $chk->bind_result($total_mark, $sub_student_id);
            $chk->fetch();
            $chk->close();
        }

        if ($total_mark === null) {
            $grade_error = "Submission not found for this course.";
        } else {
            if ($marks_obtained < 0) $marks_obtained = 0;
            if ($marks_obtained > $total_mark) $marks_obtained = (int)$total_mark;

            // update with remarks if column exists
            $ok = false;
            if (!empty($remarks_column)) {
                $sqlUp = "UPDATE assignment_submission
                          SET marks_obtained = ?, status = 'reviewed', {$remarks_column} = ?
                          WHERE submission_id = ?";
                if ($up = $conn->prepare($sqlUp)) {
                    $up->bind_param("isi", $marks_obtained, $remarks_in, $submission_id);
                    $ok = $up->execute();
                    $up->close();
                }
            } else {
                if ($up = $conn->prepare("
                    UPDATE assignment_submission
                    SET marks_obtained = ?, status = 'reviewed'
                    WHERE submission_id = ?
                ")) {
                    $up->bind_param("ii", $marks_obtained, $submission_id);
                    $ok = $up->execute();
                    $up->close();
                }
            }

            if ($ok) {
                $grade_success = "Marks updated and submission marked as completed.";
                // Auto-issue certificate if student reached >= 80% overall marks in this course
                if (!empty($sub_student_id)) {
                    maybe_issue_certificate($conn, (int)$sub_student_id, (int)$course_id, 80.0);
                }
            } else {
                $grade_error = "Failed to update marks.";
            }
        }
    }
}

/* --------------------------------------------------
   2) Assignments + student submissions (grouped)
-------------------------------------------------- */
$assignments = [];

/**
 * IMPORTANT:
 * This line requires a.teacher_id column to exist.
 */
$sqlAssignments = "
    SELECT 
        a.assignment_id,
        a.title,
        COALESCE(NULLIF(a.description,''), '') AS description,
        a.total_mark,
        a.file_path,

        ssub.submission_id,
        ssub.student_id,
        ssub.submitted_file,
        ssub.submitted_at,
        ssub.status,
        ssub.marks_obtained
";

if (!empty($remarks_column)) {
    $sqlAssignments .= ", ssub.$remarks_column AS remarks";
} else {
    $sqlAssignments .= ", NULL AS remarks";
}

$sqlAssignments .= "
        ,COALESCE(NULLIF(st.fullname,''), st.username, 'Student') AS student_name
    FROM assignment a
    LEFT JOIN assignment_submission ssub 
        ON ssub.assignment_id = a.assignment_id
    LEFT JOIN students st 
        ON st.student_id = ssub.student_id
    WHERE a.course_id = ?
      AND a.teacher_id = ?
    ORDER BY a.assignment_id DESC, ssub.submitted_at DESC
";

if ($st = $conn->prepare($sqlAssignments)) {
    $st->bind_param("ii", $course_id, $teacher_id);
    $st->execute();
    $rs = $st->get_result();
    while ($row = $rs->fetch_assoc()) {
        $aid = (int)$row['assignment_id'];
        if (!isset($assignments[$aid])) {
            $assignments[$aid] = [
                'assignment_id' => $aid,
                'title'         => $row['title'],
                'description'   => $row['description'],
                'total_mark'    => (int)$row['total_mark'],
                'file_path'     => $row['file_path'],
                'submissions'   => []
            ];
        }

        if (!empty($row['submission_id'])) {
            $assignments[$aid]['submissions'][] = [
                'submission_id'  => (int)$row['submission_id'],
                'student_id'     => (int)$row['student_id'],
                'student_name'   => $row['student_name'],
                'submitted_file' => $row['submitted_file'],
                'submitted_at'   => $row['submitted_at'],
                'status'         => $row['status'],
                'marks_obtained' => (int)$row['marks_obtained'],
                'remarks'        => (string)($row['remarks'] ?? '')
            ];
        }
    }
    $st->close();
}
$assignments = array_values($assignments);

/* --------------------------------------------------
   3) Materials (resources uploaded by this teacher)
-------------------------------------------------- */
$resources = [];
$sqlRes = "
    SELECT 
        resource_id,
        file_name,
        file_type,
        file_path,
        upload_date
    FROM resources
    WHERE course_id = ?
      AND uploaded_by = ?
      AND (file_type IS NULL OR file_type <> 'assignment')
    ORDER BY upload_date DESC
";
if ($st = $conn->prepare($sqlRes)) {
    $st->bind_param("ii", $course_id, $teacher_id);
    $st->execute();
    $rs = $st->get_result();
    while ($row = $rs->fetch_assoc()) {
        $resources[] = $row;
    }
    $st->close();
}

/* --------------------------------------------------
   4) Enrolled students list
-------------------------------------------------- */
$enrolled_students = [];
$sqlEnrolled = "
    SELECT 
        s.student_id,
        COALESCE(NULLIF(s.fullname,''), s.username, 'Student') AS name
    FROM student_course_status scs
    JOIN students s ON s.student_id = scs.student_id
    WHERE scs.course_id = ?
    ORDER BY name ASC
";
if ($st = $conn->prepare($sqlEnrolled)) {
    $st->bind_param("i", $course_id);
    $st->execute();
    $rs = $st->get_result();
    while ($row = $rs->fetch_assoc()) {
        $enrolled_students[] = $row;
    }
    $st->close();
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Manage Course · <?php echo e($course['course_name']); ?></title>
    <link rel="stylesheet" href="../Assets/CSS/style.css">

    <style>
        /* --- Review button (left) --- */
        .review-btn{
            border: none;
            background: #5b5bd6;
            color: #fff;
            padding: 7px 12px;
            border-radius: 10px;
            font-size: 12px;
            cursor: pointer;
            transition: transform .08s ease, opacity .2s ease;
            white-space: nowrap;
        }
        .review-btn:hover{ opacity:.95; }
        .review-btn:active{ transform: translateY(1px); }

        /* --- Modal --- */
        .modal-backdrop{
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,.45);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            padding: 18px;
        }
        .modal-backdrop.show{ display: flex; }
        .modal-card{
            width: min(720px, 100%);
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 10px 40px rgba(0,0,0,.18);
            overflow: hidden;
            font-family: Poppins, Arial, sans-serif;
        }
        .modal-head{
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 16px;
            background: #f6f7fb;
            border-bottom: 1px solid #eee;
        }
        .modal-head h3{
            margin: 0;
            font-size: 15px;
            color: #333;
        }
        .modal-close{
            border: none;
            background: transparent;
            font-size: 22px;
            cursor: pointer;
            line-height: 1;
            color: #555;
        }
        .modal-body{
            padding: 14px 16px 16px;
        }
        .modal-meta{
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 12px;
        }
        .meta-box{
            background: #fafafa;
            border: 1px solid #eee;
            border-radius: 12px;
            padding: 10px 12px;
            font-size: 12px;
            color: #444;
        }
        .meta-box b{ color:#222; }
        .modal-actions{
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
            margin-top: 8px;
        }
        .btn-ghost2{
            display:inline-block;
            padding: 8px 12px;
            border-radius: 10px;
            border: 1px solid #ddd;
            background: #fff;
            font-size: 12px;
            cursor: pointer;
            text-decoration: none;
            color: #333;
        }
        .btn-primary2{
            padding: 9px 14px;
            border-radius: 10px;
            border: none;
            background: #5b5bd6;
            color: #fff;
            font-size: 12px;
            cursor: pointer;
        }
        .mark-row{
            display:flex;
            align-items:center;
            gap:8px;
            flex-wrap: wrap;
            margin-top: 10px;
        }
        .mark-row input[type="number"]{
            width: 90px;
            padding: 8px 10px;
            border-radius: 10px;
            border: 1px solid #ddd;
            font-size: 12px;
        }
        .remarks-area{
            width: 100%;
            margin-top: 10px;
        }
        .remarks-area textarea{
            width: 100%;
            min-height: 90px;
            resize: vertical;
            padding: 10px 12px;
            border-radius: 12px;
            border: 1px solid #ddd;
            font-size: 12px;
            outline: none;
        }
        .badge-mini{
            display:inline-block;
            padding: 5px 10px;
            border-radius: 999px;
            font-size: 11px;
            background: #f3f4f6;
            color: #333;
            border: 1px solid #e5e7eb;
        }

        /* Keep assignment row layout nice */
        .assignment-sub-row{
            display:flex;
            align-items:center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .sub-left{
            display:flex;
            align-items:center;
            gap: 10px;
            flex-wrap: wrap;
        }
    </style>
</head>
<body>
<?php
  include("../components/sidebar.php");
  include("../components/tchtop.php");
?>

<div class="layout">
    <div class="container1">
        <div class="dashhead">
            <div style="font-family:Poppins;">
                <label class="maintext"><?php echo e($course['course_name']); ?></label>
                <div class="course-meta">
                    <?php if (!empty($course['level'])): ?>
                        <span class="meta-pill">Level: <?php echo e($course['level']); ?></span>
                    <?php endif; ?>
                    <?php if (!empty($course['duration'])): ?>
                        <span class="meta-pill">Duration: <?php echo e($course['duration']); ?></span>
                    <?php endif; ?>
                    <?php if (!empty($course['category'])): ?>
                        <span class="meta-pill">Category: <?php echo e($course['category']); ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <img class="img2" src="../Assets/Images/Std2vector.png" alt="illustration">
        </div>

        <div class="course-main-card">
            <?php if (!empty($grade_success)): ?>
                <p style="color:#16a34a; font-size:13px; margin-bottom:8px;"><?php echo e($grade_success); ?></p>
            <?php endif; ?>
            <?php if (!empty($grade_error)): ?>
                <p style="color:#dc2626; font-size:13px; margin-bottom:8px;"><?php echo e($grade_error); ?></p>
            <?php endif; ?>

            <div class="course-tabs">
                <button class="course-tab-btn active" data-tab="about">About</button>
                <button class="course-tab-btn" data-tab="assignments">Assignments</button>
                <button class="course-tab-btn" data-tab="submitted">Submitted</button>
                <button class="course-tab-btn" data-tab="materials">Materials</button>
            </div>

            <div id="tab-about" class="course-tab-panel active">
                <h3>Course Description</h3>
                <p style="white-space:pre-line; font-size:14px; margin:0">
                    <?php echo $course['description'] !== '' ? e($course['description']) : 'No description added yet for this course.'; ?>
                </p>
                <?php if (!empty($course_skills)): ?>
  <h3 style="margin-top:16px;">Skills Students Will Gain</h3>
  <div style="display:flex; flex-wrap:wrap; gap:8px; margin-top:8px;">
    <?php foreach ($course_skills as $sk): ?>
      <span style="padding:6px 10px; border-radius:999px; background:#f3f4f6; border:1px solid #e5e7eb; font-size:12px;">
        <?php echo e($sk); ?>
      </span>
    <?php endforeach; ?>
  </div>
<?php else: ?>
  <p style="margin-top:12px; color:#777; font-size:13px;">No skills added for this course.</p>
<?php endif; ?>

            </div>

            <div id="tab-assignments" class="course-tab-panel">
                <?php if (!empty($assignments)): ?>
                    <?php foreach ($assignments as $a): ?>
                        <div class="assignment-card">
                            <div class="assignment-header">
                                <div>
                                    <div class="assignment-title"><?php echo e($a['title']); ?></div>
                                    <div style="font-size:12px;color:#666;">
                                        Total Marks: <?php echo (int)$a['total_mark']; ?>
                                    </div>
                                </div>
                            </div>

                            <?php if (!empty($a['description'])): ?>
                                <p style="font-size:13px;color:#444;margin:4px 0 0;">
                                    <?php echo e($a['description']); ?>
                                </p>
                            <?php endif; ?>

                            <?php $url = file_url($a['file_path'] ?? ''); ?>
                            <?php if ($url !== ''): ?>
                                <div style="margin-top:6px;">
                                    <a href="<?php echo e($url); ?>" target="_blank" style="font-size:12px;text-decoration:underline;">
                                        View Assignment File
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="color:#777;font-size:14px;">No assignments uploaded yet for this course.</p>
                <?php endif; ?>
            </div>

            <!-- ✅ SUBMITTED TAB (with Review modal trigger) -->
            <div id="tab-submitted" class="course-tab-panel">
                <?php
                $hasAnySubmission = false;
                foreach ($assignments as $a) {
                    if (!empty($a['submissions'])) { $hasAnySubmission = true; break; }
                }
                ?>

                <?php if ($hasAnySubmission): ?>
                    <?php foreach ($assignments as $a): ?>
                        <?php if (empty($a['submissions'])) continue; ?>

                        <div class="assignment-card">
                            <div class="assignment-header">
                                <div>
                                    <div class="assignment-title"><?php echo e($a['title']); ?></div>
                                    <div style="font-size:12px;color:#666;">
                                        Total Marks: <?php echo (int)$a['total_mark']; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="assignment-sub-list">
                                <?php foreach ($a['submissions'] as $sub): ?>

                                    <?php
                                        $badgeClass = 'badge-pending';
                                        if ($sub['status'] === 'reviewed') $badgeClass = 'badge-reviewed';
                                        elseif ($sub['status'] === 'submitted') $badgeClass = 'badge-submitted';

                                        $subUrl = file_url($sub['submitted_file'] ?? '');
                                    ?>

                                    <div class="assignment-sub-row">
                                        <div class="sub-left">
                                            <!-- ✅ Review button on LEFT -->
                                            <button
                                                class="review-btn jsReviewBtn"
                                                type="button"
                                                data-submission-id="<?php echo (int)$sub['submission_id']; ?>"
                                                data-student="<?php echo e($sub['student_name']); ?>"
                                                data-assignment="<?php echo e($a['title']); ?>"
                                                data-submitted-at="<?php echo e(date("M j, Y g:ia", strtotime($sub['submitted_at']))); ?>"
                                                data-status="<?php echo e($sub['status']); ?>"
                                                data-total="<?php echo (int)$a['total_mark']; ?>"
                                                data-marks="<?php echo (int)$sub['marks_obtained']; ?>"
                                                data-url="<?php echo e($subUrl); ?>"
                                                data-remarks="<?php echo e($sub['remarks']); ?>"
                                            >
                                                Review
                                            </button>

                                            <div>
                                                <strong><?php echo e($sub['student_name']); ?></strong>
                                                <span style="font-size:11px;color:#777;">
                                                    · <?php echo date("M j, Y g:ia", strtotime($sub['submitted_at'])); ?>
                                                </span>
                                            </div>
                                        </div>

                                        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; justify-content:flex-end;">
                                            <span class="badge-status <?php echo $badgeClass; ?>">
                                                <?php echo e(ucfirst($sub['status'])); ?>
                                            </span>

                                            <span style="font-size:12px;color:#333;">
                                                <?php echo (int)$sub['marks_obtained']; ?> / <?php echo (int)$a['total_mark']; ?>
                                            </span>
                                        </div>
                                    </div>

                                <?php endforeach; ?>
                            </div>
                        </div>

                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="color:#777;font-size:14px;">No student submissions yet for this course.</p>
                <?php endif; ?>
            </div>

            <div id="tab-materials" class="course-tab-panel">
                <?php if (!empty($resources)): ?>
                    <div class="resource-list">
                        <?php foreach ($resources as $r): ?>
                            <div class="resource-item">
                                <div>
                                    <strong><?php echo e($r['file_name']); ?></strong>
                                    <div style="font-size:12px;color:#666;">
                                        <?php echo strtoupper(e($r['file_type'])); ?> ·
                                        <?php echo date("M j, Y", strtotime($r['upload_date'])); ?>
                                    </div>
                                </div>
                                <?php $rurl = file_url($r['file_path'] ?? ''); ?>
                                <?php if ($rurl !== ''): ?>
                                    <a class="btn-ghost" href="<?php echo e($rurl); ?>" target="_blank">Open</a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="color:#777;font-size:14px;">No materials uploaded by you for this course yet.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="container2">
        <div class="quick-actions">
            <h3>Quick Actions</h3>
            <a href="resources_upload.php?course_id=<?php echo (int)$course_id; ?>">
                <button style="color:#333333;">Upload Resources</button>
            </a>
            <a href="teacher_add_assignment.php?course_id=<?php echo (int)$course_id; ?>">
                <button style="color:#333333;">Upload Assignments</button>
            </a>
        </div>

        <div class="enrolled-card">
            <h3>Enrolled Students (<?php echo count($enrolled_students); ?>)</h3>
            <?php if (!empty($enrolled_students)): ?>
                <ol class="enrolled-list">
                    <?php foreach ($enrolled_students as $s): ?>
                        <li><?php echo e($s['name']); ?></li>
                    <?php endforeach; ?>
                </ol>
            <?php else: ?>
                <p style="color:#777;font-size:14px;">No students enrolled yet.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ✅ Review Modal -->
<div class="modal-backdrop" id="reviewModal">
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
    <div class="modal-head">
      <h3 id="modalTitle">Review Submission</h3>
      <button class="modal-close" type="button" id="modalCloseBtn">&times;</button>
    </div>

    <div class="modal-body">
      <div class="modal-meta">
        <div class="meta-box"><b>Student:</b> <span id="mStudent">-</span></div>
        <div class="meta-box"><b>Assignment:</b> <span id="mAssignment">-</span></div>
        <div class="meta-box"><b>Submitted:</b> <span id="mSubmittedAt">-</span></div>
        <div class="meta-box"><b>Status:</b> <span class="badge-mini" id="mStatus">-</span></div>
      </div>

      <div class="modal-actions">
        <a href="#" target="_blank" class="btn-ghost2" id="mViewBtn">View Submitted Work</a>
      </div>

      <form method="post" id="mForm" style="margin-top:10px;">
        <input type="hidden" name="submission_id" id="mSubmissionId" value="">
        <input type="hidden" name="grade_submission" value="1">

        <div class="mark-row">
          <label style="font-size:12px;color:#444;"><b>Marks:</b></label>
          <input type="number" name="marks_obtained" id="mMarks" min="0" value="0">
          <span style="font-size:12px;">/ <span id="mTotal">0</span></span>
        </div>

        <div class="remarks-area">
          <label style="font-size:12px;color:#444;"><b>Remarks:</b></label>
          <textarea name="remarks" id="mRemarks" placeholder="Write feedback / remarks for the student..."></textarea>
          <?php if (empty($remarks_column)): ?>
            <div style="margin-top:6px; font-size:11px; color:#777;">
              Note: Your DB table has no remarks column (remarks/teacher_remarks/feedback). Add one to store remarks.
            </div>
          <?php endif; ?>
        </div>

        <div class="modal-actions" style="margin-top:12px;">
          <button type="button" class="btn-ghost2" id="mCancelBtn">Cancel</button>
          <button type="submit" class="btn-primary2">Save &amp; Complete</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
/* Tabs */
document.querySelectorAll('.course-tab-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    const tab = btn.dataset.tab;
    document.querySelectorAll('.course-tab-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    document.querySelectorAll('.course-tab-panel').forEach(p => p.classList.remove('active'));
    const panel = document.getElementById('tab-' + tab);
    if (panel) panel.classList.add('active');
  });
});

/* Review modal logic */
(function(){
  const modal = document.getElementById('reviewModal');
  const closeBtn = document.getElementById('modalCloseBtn');
  const cancelBtn = document.getElementById('mCancelBtn');

  const mStudent = document.getElementById('mStudent');
  const mAssignment = document.getElementById('mAssignment');
  const mSubmittedAt = document.getElementById('mSubmittedAt');
  const mStatus = document.getElementById('mStatus');

  const mViewBtn = document.getElementById('mViewBtn');
  const mSubmissionId = document.getElementById('mSubmissionId');
  const mMarks = document.getElementById('mMarks');
  const mTotal = document.getElementById('mTotal');
  const mRemarks = document.getElementById('mRemarks');

  function openModal(){
    modal.classList.add('show');
    document.body.style.overflow = 'hidden';
  }
  function closeModal(){
    modal.classList.remove('show');
    document.body.style.overflow = '';
  }

  // close on backdrop click
  modal.addEventListener('click', function(e){
    if (e.target === modal) closeModal();
  });

  // close buttons
  closeBtn.addEventListener('click', closeModal);
  cancelBtn.addEventListener('click', closeModal);

  // esc close
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && modal.classList.contains('show')) closeModal();
  });

  // open modal on Review click
  document.querySelectorAll('.jsReviewBtn').forEach(btn => {
    btn.addEventListener('click', () => {
      const sid = btn.dataset.submissionId || '';
      const student = btn.dataset.student || '-';
      const assignment = btn.dataset.assignment || '-';
      const submittedAt = btn.dataset.submittedAt || '-';
      const status = btn.dataset.status || '-';
      const total = btn.dataset.total || '0';
      const marks = btn.dataset.marks || '0';
      const url = btn.dataset.url || '#';
      const remarks = btn.dataset.remarks || '';

      mStudent.textContent = student;
      mAssignment.textContent = assignment;
      mSubmittedAt.textContent = submittedAt;
      mStatus.textContent = status;

      mSubmissionId.value = sid;
      mTotal.textContent = total;

      mMarks.value = marks;
      mMarks.max = total;
      mMarks.min = 0;

      mViewBtn.href = url !== '' ? url : '#';
      mViewBtn.style.pointerEvents = url !== '' ? 'auto' : 'none';
      mViewBtn.style.opacity = url !== '' ? '1' : '.5';

      mRemarks.value = remarks;

      openModal();
      setTimeout(()=>mMarks.focus(), 50);
    });
  });
})();
</script>

</body>
</html>
