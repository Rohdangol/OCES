<?php
session_start();
date_default_timezone_set('Asia/Kathmandu');
include("../config/db.php");

// Ensure student login
if (empty($_SESSION['student_id'])) {
    header("Location: ../login.php");
    exit();
}

$student_id  = (int) $_SESSION['student_id'];
$active_page = 'browse';

// Get course_id from query
$course_id = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;
if ($course_id <= 0) {
    die("Invalid course.");
}

$enroll_success     = false;
$already_enrolled   = false;
$error_msg          = "";
$profile_incomplete = false;
$missing_fields     = [];

// Helper
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ---------- Fetch student profile (for completeness check) ---------- */
$student_email = $student_phone = $student_pic = '';

if ($st = $conn->prepare("SELECT email, phone_no, profile_pic FROM students WHERE student_id = ? LIMIT 1")) {
    $st->bind_param("i", $student_id);
    $st->execute();
    $st->bind_result($student_email, $student_phone, $student_pic);
    $st->fetch();
    $st->close();
}

if (empty($student_email)) { $profile_incomplete = true; $missing_fields[] = 'Email'; }
if (empty($student_phone)) { $profile_incomplete = true; $missing_fields[] = 'Phone number'; }
if (empty($student_pic))   { $profile_incomplete = true; $missing_fields[] = 'Profile picture'; }

/* ---------- Handle Enroll POST ---------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['enroll_now'])) {
    $cid = (int) $_POST['course_id'];

    if ($profile_incomplete) {
        $error_msg = "Please complete your profile (" . implode(', ', $missing_fields) . ") before enrolling.";
    } else {
        if ($chk = $conn->prepare("SELECT COUNT(*) FROM student_course_status WHERE student_id = ? AND course_id = ?")) {
            $chk->bind_param("ii", $student_id, $cid);
            $chk->execute();
            $chk->bind_result($exists);
            $chk->fetch();
            $chk->close();

            if ($exists > 0) {
                $already_enrolled = true;
            } else {
                if ($ins = $conn->prepare("
                    INSERT INTO student_course_status (course_id, student_id, status, join_date)
                    VALUES (?, ?, 'ongoing', NOW())
                ")) {
                    $ins->bind_param("ii", $cid, $student_id);
                    if ($ins->execute()) {
                        $enroll_success = true;
                    } else {
                        $error_msg = "Failed to enroll. Please try again.";
                    }
                    $ins->close();
                } else {
                    $error_msg = "Database error while enrolling.";
                }
            }
        }
    }
}

/* ---------------- Fetch course details ----------------
   ✅ Removed c.skills because skills are in course_skills table
------------------------------------------------------- */
$sqlCourse = "
    SELECT 
        c.course_id,
        c.course_name,
        c.description,
        c.category,
        c.duration,
        c.level,
        COALESCE(NULLIF(t.fullname,''), t.username, 'Admin') AS instructor_name
    FROM courses c
    LEFT JOIN teachers t ON t.teacher_id = c.assigned_teacher
    WHERE c.course_id = ?
    LIMIT 1
";
$course = null;
if ($st = $conn->prepare($sqlCourse)) {
    $st->bind_param("i", $course_id);
    $st->execute();
    $res = $st->get_result();
    $course = $res->fetch_assoc();
    $st->close();
}
if (!$course) {
    die("Course not found.");
}

/* ---------------- Instructor initials ---------------- */
$initials = 'IN';
if (!empty($course['instructor_name'])) {
    $parts  = preg_split('/\s+/', trim($course['instructor_name']));
    $first  = strtoupper(substr($parts[0] ?? '', 0, 1));
    $second = strtoupper(substr($parts[1] ?? '', 0, 1));
    $initials = $first . ($second ?: '');
}

/* ---------------- Enrolled count (from student_course_status) ---------------- */
$enrolled_count = 0;
if ($st = $conn->prepare("SELECT COUNT(*) FROM student_course_status WHERE course_id = ?")) {
    $st->bind_param("i", $course_id);
    $st->execute();
    $st->bind_result($enrolled_count);
    $st->fetch();
    $st->close();
}

/* ---------------- Assignments ---------------- */
$assignments = [];
$sqlAssignments = "
    SELECT 
        assignment_id,
        title,
        COALESCE(NULLIF(description,''), '') AS description,
        total_mark
    FROM assignment
    WHERE course_id = ?
";
if ($st = $conn->prepare($sqlAssignments)) {
    $st->bind_param("i", $course_id);
    $st->execute();
    $rs = $st->get_result();
    while ($row = $rs->fetch_assoc()) {
        $assignments[] = $row;
    }
    $st->close();
}

/* ---------------- Course resources (chapters only, no assignment files) ---------------- */
$resources = [];
$sqlRes = "
    SELECT resource_id, file_name, file_type, file_path, upload_date
    FROM resources
    WHERE course_id = ?
      AND (file_type IS NULL OR file_type <> 'assignment')
    ORDER BY upload_date DESC
    LIMIT 20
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

/* ---------------- ✅ Skills (from course_skills table) ---------------- */
$conn->query("CREATE TABLE IF NOT EXISTS course_skills (
  skill_id    INT AUTO_INCREMENT PRIMARY KEY,
  course_id   INT NOT NULL,
  skill_text  VARCHAR(100) NOT NULL,
  skill_order TINYINT UNSIGNED DEFAULT 0,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT cs_course_fk FOREIGN KEY (course_id)
    REFERENCES courses(course_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$skills = [];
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
        $skills[] = trim($r['skill_text']);
    }
    $st->close();
}
$skills = array_filter($skills, fn($s)=>$s!=='');
$skills = array_slice(array_values($skills), 0, 10);

// Split into 2 columns for UI
$half = (int)ceil(count($skills)/2);
$skills_col1 = array_slice($skills, 0, $half);
$skills_col2 = array_slice($skills, $half);
?>
<!DOCTYPE html>
<html>
<head>
    <title><?php echo e($course['course_name']); ?></title>
    <link rel="stylesheet" href="../Assets/CSS/style.css">
</head>
<body>
<?php
include("../components/sidebar.php");
include("../components/stdtop.php");
?>

<?php if ($error_msg): ?>
    <p class="msg" style="color:red; text-align:center;"><?php echo e($error_msg); ?></p>
<?php endif; ?>

<div>
    <div class="dashhead" style="margin:30px 0 0 15px;">
        <div>
            <label class="maintext"><?php echo e($course['course_name']); ?></label>
            <p>By <?php echo e($course['instructor_name']); ?></p>
            <div class="course-meta">
                <span class="meta-pill"><?php echo (int)$enrolled_count; ?> enrolled</span>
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
    <!-- Left side -->
    <div class="container1">
        <div class="containerbg">
            <div class="filter-buttons">
                <button class="filter-btn active" type="button" onclick="showTab('about', this)">About</button>
                <button class="filter-btn" type="button" onclick="showTab('assignments', this)">Assignments</button>
                <button class="filter-btn" type="button" onclick="showTab('resources', this)">Resources</button>
            </div>

            <!-- About Tab -->
            <div id="tab-about" class="about-section">
                <h3>What you'll learn</h3>
                <p>
                    <?php echo !empty($course['description'])
                        ? nl2br(e($course['description']))
                        : 'No description provided for this course yet.'; ?>
                </p>

                <h3 style="margin-top:16px;">Skills Students Will Gain</h3>

<?php
// $skills already comes from course_skills table in the updated code
$course_skills = $skills ?? [];
?>

<?php if (!empty($course_skills)): ?>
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

            <!-- Assignments Tab -->
            <div id="tab-assignments" class="about-section" style="display:none;">
                <h3>Assignments</h3>
                <?php if (!empty($assignments)): ?>
                    <div class="assignment-list">
                        <?php foreach ($assignments as $a): ?>
                            <div class="assignment-card" style="border:1px solid #eee; border-radius:10px; padding:10px; margin-bottom:10px;">
                                <div class="assignment-header">
                                    <div class="assignment-title"><?php echo e($a['title']); ?></div>
                                    <div style="font-size:12px;color:#666;">
                                        Total Marks: <?php echo (int)$a['total_mark']; ?>
                                    </div>
                                </div>
                                <?php if (!empty($a['description'])): ?>
                                    <p style="font-size:13px;color:#444;margin-top:4px;">
                                        <?php echo e($a['description']); ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="color:#777;">No assignments uploaded for this course yet.</p>
                <?php endif; ?>
            </div>

            <!-- Resources Tab -->
            <div id="tab-resources" class="about-section" style="display:none;">
                <h3>Latest uploads</h3>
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
                                    <a href="../<?php echo e($r['file_path']); ?>" target="_blank">Open</a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="color:#777;">No uploads yet for this course.</p>
                <?php endif; ?>
            </div>

        </div>
    </div>

    <!-- Right side -->
    <div class="container2">
        <div class="enroll-card">
            <form method="post" onsubmit="return confirmEnroll(<?php echo $profile_incomplete ? 'true' : 'false'; ?>);">
                <input type="hidden" name="course_id" value="<?php echo (int)$course['course_id']; ?>">
                <button type="submit" name="enroll_now" class="enroll-button">Enroll Now</button>
            </form>
        </div>

        <div class="info-card instructor-card">
            <div class="instructor-avatar"><?php echo e($initials); ?></div>
            <div class="instructor-details">
                <p style="margin:0;">Instructor:</p>
                <h4 style="margin:2px 0 0;"><?php echo e($course['instructor_name']); ?></h4>
            </div>
        </div>
    </div>
</div>

<script>
function showTab(tab, btn){
    const about  = document.getElementById('tab-about');
    const assign = document.getElementById('tab-assignments');
    const res    = document.getElementById('tab-resources');
    const btns   = document.querySelectorAll('.filter-buttons .filter-btn');

    if (about)  about.style.display  = 'none';
    if (assign) assign.style.display = 'none';
    if (res)    res.style.display    = 'none';

    if (tab === 'about' && about)        about.style.display  = 'block';
    if (tab === 'assignments' && assign) assign.style.display = 'block';
    if (tab === 'resources' && res)      res.style.display    = 'block';

    btns.forEach(b => b.classList.remove('active'));
    if (btn) btn.classList.add('active');
}

function confirmEnroll(profileIncomplete){
    if (profileIncomplete) {
        alert("Please complete your profile (Email, Phone number, and Profile picture) before enrolling.");
        window.location.href = "stdprofile.php";
        return false;
    }
    return true;
}
</script>

<?php if ($enroll_success): ?>
<script>
    alert("You’ve successfully enrolled in this course!");
    window.location.href = "continuecourse.php?course_id=<?php echo $course_id; ?>";
</script>
<?php elseif ($already_enrolled): ?>
<script>
    alert("You are already enrolled in this course.");
    window.location.href = "continuecourse.php?course_id=<?php echo $course_id; ?>";
</script>
<?php elseif ($profile_incomplete && isset($_POST['enroll_now'])): ?>
<script>
    alert("Please complete your profile (<?php echo e(implode(', ', $missing_fields)); ?>) before enrolling.");
    window.location.href = "stdprofile.php";
</script>
<?php endif; ?>

</body>
</html>
