<?php
session_start();
include("../config/db.php");

$active_page = 'browse';

// Allow only logged-in users (student/teacher/admin)
if (empty($_SESSION['student_id']) && empty($_SESSION['teacher_id']) && empty($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit();
}

// --- simple search (from the search box) ---
$q = trim($_GET['q'] ?? '');

// basic helper
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* --------- Student profile (if logged in as student) ---------- */
$name     = 'Student';
$username = '@student';

$student_id = isset($_SESSION['student_id']) ? (int)$_SESSION['student_id'] : null;

if ($student_id !== null) {
    if ($stmt = $conn->prepare("SELECT fullname, username FROM students WHERE student_id = ? LIMIT 1")) {
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            $rawFullname = trim((string)$row['fullname']);
            $rawUsername = trim((string)$row['username']);
            $name        = $rawFullname !== '' ? $rawFullname : 'Student';
            $username    = '@' . ($rawUsername !== '' ? $rawUsername : 'student');
        }
        $stmt->close();
    }
}

/*
 * Build "Browse courses" list
 * - Show all ACTIVE courses
 * - Show instructor (if assigned)
 * - Show enrolled count from student_course_status
 */
$sql = "
    SELECT 
        c.course_id,
        c.course_name,
        COALESCE(NULLIF(t.fullname,''), t.username, 'Unassigned') AS instructor,
        IFNULL(cnt.enrolled, 0) AS enrolled
    FROM courses c
    LEFT JOIN teachers t ON t.teacher_id = c.assigned_teacher
    LEFT JOIN (
        SELECT course_id, COUNT(*) AS enrolled
        FROM student_course_status
        GROUP BY course_id
    ) cnt ON cnt.course_id = c.course_id
    WHERE c.status = 'Active'
      AND (? = '' OR c.course_name LIKE ? OR COALESCE(NULLIF(t.fullname,''), t.username, '') LIKE ?)
    ORDER BY c.created_at DESC
    LIMIT 50
";

$browse_courses = [];
if ($stmt = $conn->prepare($sql)) {
    $like = "%{$q}%";
    $stmt->bind_param("sss", $q, $like, $like);
    $stmt->execute();
    $res = $stmt->get_result();

    // light theming for icons
    $colors = ['#5E60CE', '#A0C4FF' , '#FFC107' ];
    while ($row = $res->fetch_assoc()) {
        $bg = $colors[array_rand($colors)];
        $browse_courses[] = [
            'course_id' => (int)$row['course_id'],
            'title'     => $row['course_name'],
            'instructor'=> $row['instructor'],
            'icon_bg'   => $bg,
            'icon_text' => strtoupper(substr($row['course_name'], 0, 2)), // e.g., "DB"
            'enrolled'  => (int)$row['enrolled'],
        ];
    }
    $stmt->close();
}

/*
 * "Most Picked" = top by student_course_status counts
 */
$sqlTop = "
    SELECT 
        c.course_id,
        c.course_name,
        COALESCE(NULLIF(t.fullname,''), t.username, 'Unknown') AS instructor,
        COUNT(scs.id) AS enrolled
    FROM courses c
    LEFT JOIN student_course_status scs ON scs.course_id = c.course_id
    LEFT JOIN teachers t ON t.teacher_id = c.assigned_teacher
    WHERE c.status = 'Active'
    GROUP BY c.course_id, c.course_name, t.fullname, t.username
    ORDER BY enrolled DESC, c.course_name ASC
    LIMIT 3
";

$picked_courses = [];
if ($st = $conn->prepare($sqlTop)) {
    $st->execute();
    $rs = $st->get_result();
    while ($row = $rs->fetch_assoc()) {
        $picked_courses[] = [
            'course_id' => (int)$row['course_id'],
            'title'     => $row['course_name'],
            'instructor'=> $row['instructor'],
            'icon_text' => strtoupper(substr($row['course_name'], 0, 2)),
            'enrolled'  => (int)$row['enrolled'],
        ];
    }
    $st->close();
}
?>
<html>
  <head>
    <title>Browse</title>
    <link rel="stylesheet" href="../Assets/CSS/style.css">
  </head>

  <body>
    <?php
      include("../components/sidebar.php");
      include("../components/stdtop.php");
    ?>

    <div class="layout">
      <div class="container1">
        <div class="dashhead-all">
          <div style="font-family: Poppins;">
            <label class="maintext">Enroll Courses</label>
          </div>
        </div>

        <!-- Search box -->
        <form method="get" style="margin-bottom:12px;">
          <div class="search-box">
            <span class="search-icon">
              <img src="../Assets/Images/search.png" width="20" height="auto">
            </span>
            <input type="text" name="q" placeholder="Search Courses"
                   value="<?php echo e($q); ?>">
          </div>
        </form>

        <div class="course-list">
          <?php if (!empty($browse_courses)): ?>
            <?php foreach ($browse_courses as $course): ?>
              <div class="course-item">
                <div class="course-icon" style="background-color: <?php echo $course['icon_bg']; ?>;">
                  <span class="icon-text"><?php echo e($course['icon_text']); ?></span>
                </div>
                <div class="course-details">
                  <h4><?php echo e($course['title']); ?></h4>
                  <p>Instructor: <?php echo e($course['instructor']); ?></p>
                  <p><?php echo $course['enrolled']; ?> enrolled</p>
                </div>
                <a href="enrollcourses.php?course_id=<?php echo $course['course_id']; ?>">
                  <button style="color:#fff;">View Course</button>
                </a>
              </div>
            <?php endforeach; ?>
          <?php else: ?>
            <p style="color:#777;">No courses found.</p>
          <?php endif; ?>
        </div>
      </div>

      <div class="container2">
        <aside class="most-picked-courses-panel">
          <h3 class="panel-title" style="margin-top:16px;">Most Picked Courses</h3>
          <div class="course-list small">
            <?php if (!empty($picked_courses)): ?>
              <?php foreach ($picked_courses as $pc): ?>
                <div class="course-item">
                  <div class="course-icon" style="background-color:#f2f2f2;">
                    <span class="icon-text"><?php echo e($pc['icon_text']); ?></span>
                  </div>
                  <div class="course-details">
                    <h4><?php echo e($pc['title']); ?></h4>
                    <p>Instructor: <?php echo e($pc['instructor']); ?></p>
                    <p><?php echo $pc['enrolled']; ?> enrolled</p>
                  </div>
                  <a href="enrollcourses.php?course_id=<?php echo $pc['course_id']; ?>">
                    <button style="color:#fff;">View</button>
                  </a>
                </div>
              <?php endforeach; ?>
            <?php else: ?>
              <p style="color:#777;">No data yet.</p>
            <?php endif; ?>
          </div>
        </aside>
      </div>
    </div>
  </body>
</html>

<script>
const sb = document.querySelector('.search-box input[name="q"]');
let t;
if (sb) {
  sb.addEventListener('input', () => {
    clearTimeout(t);
    t = setTimeout(() => sb.form.submit(), 400);
  });
}
</script>
