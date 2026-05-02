<?php
session_start();
include("../config/db.php");
date_default_timezone_set('Asia/Kathmandu');

if (empty($_SESSION['student_id'])) {
    header("Location: ../login.php");
    exit();
}

$student_id  = (int) $_SESSION['student_id'];
$course_id   = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;
$active_page = 'mycourse';

if ($course_id <= 0) {
    die("Invalid course ID.");
}

/* ---------------- Helper ---------------- */
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ---------------- Course Details ---------------- */
/*  FIX: use student_course_status instead of enrollments for enrolled count */
$sqlCourse = "
    SELECT 
        c.course_id,
        c.course_name,
        c.description,
        c.category,
        c.duration,
        c.level,
        c.skills,
        COALESCE(NULLIF(t.fullname,''), t.username, 'Admin') AS instructor_name,
        (
            SELECT COUNT(*) 
            FROM student_course_status scs
            WHERE scs.course_id = c.course_id
        ) AS enrolled
    FROM courses c
    LEFT JOIN teachers t ON t.teacher_id = c.assigned_teacher
    WHERE c.course_id = ?
    LIMIT 1
";
$course = null;
if ($stmt = $conn->prepare($sqlCourse)) {
    $stmt->bind_param("i", $course_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $course = $res->fetch_assoc();
    $stmt->close();
}
if (!$course) {
    die("Course not found.");
}

/* ---------------- Instructor initials ---------------- */
$initials = strtoupper(substr($course['instructor_name'], 0, 1));

/* ---------------- Enrolled Count (for sidebar if needed) ---------------- */
/*  FIX: again use student_course_status */
$enrolled_count = 0;
if ($st = $conn->prepare("SELECT COUNT(*) FROM student_course_status WHERE course_id = ?")) {
    $st->bind_param("i", $course_id);
    $st->execute();
    $st->bind_result($enrolled_count);
    $st->fetch();
    $st->close();
}

/* ---------------- Chapters ---------------- */
/*  FIX: safer GROUP BY to avoid ONLY_FULL_GROUP_BY issues */
$chapters = [];
$sqlCh = "
    SELECT 
        ch.chapter_id,
        ch.title,
        ch.description,
        ch.points,
        COUNT(cr.id) AS resources_count,
        SUM(CASE WHEN cr.type='assignment' THEN 1 ELSE 0 END) AS assignments_count
    FROM course_chapters ch
    LEFT JOIN chapter_resources cr ON cr.chapter_id = ch.chapter_id
    WHERE ch.course_id = ?
    GROUP BY ch.chapter_id, ch.title, ch.description, ch.points
    ORDER BY ch.created_at ASC, ch.chapter_id ASC
";
if ($st = $conn->prepare($sqlCh)) {
    $st->bind_param("i", $course_id);
    $st->execute();
    $rs = $st->get_result();
    while ($row = $rs->fetch_assoc()) {
        // handle NULLs for counts
        $row['resources_count']   = (int)($row['resources_count'] ?? 0);
        $row['assignments_count'] = (int)($row['assignments_count'] ?? 0);
        $row['points']            = (int)($row['points'] ?? 0);
        $chapters[] = $row;
    }
    $st->close();
}

/* ---------------- Assignments + Progress ---------------- */
$assignments = [];
$sqlAsg = "
    SELECT 
        a.assignment_id,
        a.title,
        COALESCE(NULLIF(a.description,''), '') AS description,
        a.total_mark,
        COALESCE(s.marks_obtained, 0) AS marks_obtained,
        s.status AS submission_status
    FROM assignment a
    LEFT JOIN assignment_submission s 
        ON s.assignment_id = a.assignment_id AND s.student_id = ?
    WHERE a.course_id = ?
";
if ($stmt = $conn->prepare($sqlAsg)) {
    $stmt->bind_param("ii", $student_id, $course_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $assignments[] = $row;
    }
    $stmt->close();
}

$total_points   = 0;
$earned_points  = 0;
$approved       = 0;
$pending        = 0;
$uncomplete     = 0;
$total_assignments = count($assignments);

foreach ($assignments as $asg) {
    $total_points   += (int)$asg['total_mark'];
    $earned_points  += (int)$asg['marks_obtained'];

    if ($asg['submission_status'] === 'reviewed') {
        $approved++;
    } elseif ($asg['submission_status'] === 'submitted') {
        $pending++;
    } else {
        $uncomplete++;
    }
}

if ($total_assignments > 0) {
    $approved_percent   = round(($approved / $total_assignments) * 100);
    $pending_percent    = round(($pending / $total_assignments) * 100);
    $uncomplete_percent = 100 - $approved_percent - $pending_percent;
} else {
    $approved_percent = $pending_percent = $uncomplete_percent = 0;
}

$points_current = $earned_points;
$points_total   = $total_points;

/* ---------------- Course resources (chapters only, no assignment files) ---------------- */
$resources = [];
$sqlRes = "
    SELECT resource_id, file_name, file_type, file_path, upload_date
    FROM resources
    WHERE course_id = ?
      AND (file_type IS NULL OR file_type <> 'assignment')
    ORDER BY upload_date DESC
";
if ($st = $conn->prepare($sqlRes)) {
    $st->bind_param("i", $course_id);
    $st->execute();
    $rs = $st->get_result();
    while ($row = $rs->fetch_assoc()) {
        $resources[] = $row;
    }
    $st->close();
}
?>
<html>
<head>
    <title><?php echo e($course['course_name']); ?> | Chapters</title>
    <link rel="stylesheet" href="../Assets/CSS/style.css">
</head>
<body>
<?php
include("../components/sidebar.php");
include("../components/stdtop.php");
?>

<div>
    <div class="dashhead" style="margin:30px 0 0 15px;">
        <div>
            <label class="maintext"><?php echo e($course['course_name']); ?></label>
            <p>By <?php echo e($course['instructor_name']); ?></p>
            <div class="course-meta">
                <span class="meta-pill"><?php echo (int)$course['enrolled']; ?> enrolled</span>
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
</div>

<div class="layout">
    <!-- LEFT: chapters / assignments / resources with tabs -->
    <div class="container1">
        <!-- Tab buttons -->
        <div class="filter-buttons" style="margin-bottom: 15px;">
            <button class="filter-btn active" type="button" onclick="showTab('assignments', this)">Assignments</button>
            <button class="filter-btn" type="button" onclick="showTab('resources', this)">Resources</button>
        </div>


        <!-- Assignments Tab -->
<!-- Assignments Tab -->
<section id="tab-assignments" class="course-resources-section" style="display:block;">
    <?php if (!empty($assignments)): ?>
        <div class="assignment-list">
            <?php foreach ($assignments as $a): ?>
                <div class="assignment-card">
                    <div class="assignment-header">
                        <div class="assignment-title">
                            <a href="notesuploaded.php?course_id=<?php echo (int)$course_id; ?>&assignment_id=<?php echo (int)$a['assignment_id']; ?>"
                               style="text-decoration:none; color:inherit;">
                                <?php echo !empty($a['title']) ? e($a['title']) : 'Assignment #'.(int)$a['assignment_id']; ?>
                            </a>
                        </div>
                        <div style="font-size:12px;color:#666;">
                            Total Marks: <?php echo (int)$a['total_mark']; ?> ·
                            Status: <?php echo !empty($a['submission_status']) ? e(ucfirst($a['submission_status'])) : 'Not submitted'; ?> ·
                            Scored: <?php echo (int)$a['marks_obtained']; ?>
                        </div>
                    </div>
                    <?php if (!empty($a['description'])): ?>
                        <p style="font-size:13px;color:#444;margin-top:4px;">
                            <?php echo e($a['description']); ?>
                        </p>
                    <?php endif; ?>

                    <a href="notesuploaded.php?course_id=<?php echo (int)$course_id; ?>&assignment_id=<?php echo (int)$a['assignment_id']; ?>"
                       style="font-size:13px; text-decoration:underline;">
                        Open assignment
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p style="color:#777;padding:10px;">No assignments for this course yet.</p>
    <?php endif; ?>
</section>


        <!-- Resources Tab -->
        <!-- Resources Tab -->
<section id="tab-resources" class="course-resources-section" style="display:none;">
    <?php if (!empty($resources)): ?>
        <div class="resource-list">
            <?php foreach ($resources as $r): ?>
                <div class="resource-item">
                    <div>
                        <strong><?php echo e($r['file_name']); ?></strong>
                        <div style="font-size:12px;color:#666;">
                            <?php echo e(strtoupper($r['file_type'] ?? '')); ?> ·
                            <?php echo date('M j, Y', strtotime($r['upload_date'])); ?>
                        </div>
                    </div>
                    <?php if (!empty($r['file_path'])): ?>
                        <a href="../<?php echo e($r['file_path']); ?>" target="_blank">
                            Open
                        </a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p style="color:#777;padding:10px;">No resources uploaded yet.</p>
    <?php endif; ?>
</section>

    </div>

    <div class="container2">
        <aside class="course-info-panel">
            <div class="sidebar-panel">
                <h3>Your Progress</h3>
                <div class="progress-bar-container">
                    <div class="progress-segment approved" style="width: <?php echo $approved_percent; ?>%;"></div>
                    <div class="progress-segment pending" style="width: <?php echo $pending_percent; ?>%;"></div>
                    <div class="progress-segment uncomplete" style="width: <?php echo $uncomplete_percent; ?>%;"></div>
                </div>

                <div class="progress-legend">
                    <div class="legend-item"><span class="dot approved-dot"></span> Approved</div>
                    <div class="legend-item"><span class="dot pending-dot"></span> Pending</div>
                    <div class="legend-item"><span class="dot uncomplete-dot"></span> Incomplete</div>
                </div>
                <p class="progress-points">
                    Your Points:
                    <span><?php echo $points_current; ?>/<?php echo $points_total; ?></span>
                </p>
                <p style="color: #333; font-size: 14px"> Note: Certificate will only be provided upon achieveing 80% of the total points</p>
            </div>

            <div class="info-card instructor-card">
                <div class="instructor-avatar"><?php echo e($initials); ?></div>
                <div class="instructor-details">
                    <p style="margin:0;">Instructor:</p>
                    <h4 style="margin:2px 0 0;"><?php echo e($course['instructor_name']); ?></h4>
                </div>
            </div>
        </aside>
    </div>
</div>

<script>
function showTab(tab, btn){
    const assignments = document.getElementById('tab-assignments');
    const resources  = document.getElementById('tab-resources');
    const btns       = document.querySelectorAll('.filter-buttons .filter-btn');

    if (assignments) assignments.style.display = 'none';
    if (resources)   resources.style.display   = 'none';

    if (tab === 'assignments' && assignments) assignments.style.display = 'block';
    if (tab === 'resources'   && resources)   resources.style.display   = 'block';

    btns.forEach(b => b.classList.remove('active'));
    if (btn) btn.classList.add('active');
}

</script>

</body>
</html>
