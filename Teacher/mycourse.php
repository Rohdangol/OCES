<?php
session_start();
date_default_timezone_set('Asia/Kathmandu');
include("../config/db.php");

if (empty($_SESSION['teacher_id'])) {
    header("Location: ../login.php");
    exit();
}

$teacher_id  = (int) $_SESSION['teacher_id'];
$active_page = 'mycourse';

// Filters
$q      = trim($_GET['q'] ?? '');
$filter = strtolower(trim($_GET['status'] ?? 'all'));
if (!in_array($filter, ['all','active','completed'], true)) {
    $filter = 'all';
}

// small helper
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ---------------- Stats (right column) ---------------- */

// Courses assigned (from courses.assigned_teacher)
$assigned_courses = 0;
if ($st = $conn->prepare("SELECT COUNT(*) FROM courses WHERE assigned_teacher = ?")) {
    $st->bind_param("i", $teacher_id);
    $st->execute();
    $st->bind_result($assigned_courses);
    $st->fetch();
    $st->close();
}

// Application pending (still from proposals)
$application_pending = 0;
if ($st = $conn->prepare("SELECT COUNT(*) FROM course_proposals WHERE teacher_id=? AND status='Pending'")) {
    $st->bind_param("i", $teacher_id);
    $st->execute();
    $st->bind_result($application_pending);
    $st->fetch();
    $st->close();
}

/* ---------------- Assigned courses list ----------------
   Pull from courses.assigned_teacher and respect:
   - search (?q=)
   - course status (Active / Completed) from admin
-------------------------------------------------------- */

$sql = "
    SELECT 
        c.course_id,
        c.course_name,
        COALESCE(NULLIF(c.description,''), '') AS description,
        COALESCE(c.status, 'Active') AS status
    FROM courses c
    WHERE c.assigned_teacher = ?
";

$params = [$teacher_id];
$types  = "i";

// optional search
if ($q !== '') {
    $sql .= " AND c.course_name LIKE ? ";
    $like    = "%{$q}%";
    $params[] = $like;
    $types   .= "s";
}

// optional status filter (use courses.status)
if ($filter === 'active') {
    $sql .= " AND (c.status = 'Active' OR c.status IS NULL) ";
} elseif ($filter === 'completed') {
    $sql .= " AND c.status = 'Completed' ";
}

$sql .= " ORDER BY c.created_at DESC";

$courses = [];
if ($st = $conn->prepare($sql)) {
    $st->bind_param($types, ...$params);
    $st->execute();
    $rs = $st->get_result();

    $palette = ['#f7a35e','#3b5998','#ff9a00','#6a5acd','#28a745','#e91e63','#00bcd4','#8bc34a'];
    while ($row = $rs->fetch_assoc()) {
        $color     = $palette[array_rand($palette)];
        $statusRaw = $row['status'] ?: 'Active';

        $courses[] = [
            'course_id' => (int)$row['course_id'],
            'title'     => $row['course_name'],
            'desc'      => $row['description'],
            'status'    => $statusRaw, // 'Active' / 'Completed'
            'color'     => $color,
            'icon_text' => strtoupper(mb_substr($row['course_name'], 0, 2, 'UTF-8')),
        ];
    }
    $st->close();
}
?>

<html>
    <head>
        <title>My Assigned Courses</title>
        <link rel="stylesheet" href="../Assets/CSS/style.css">

    </head>


    <body>
        <?php
        include("../components/sidebar.php");
        include("../components/tchtop.php");
        ?>
        <div class="layout">
            <div class="container1">
                <div class="dashhead-all">
                    <div style="font-family: Poppins;">
                        <label class="maintext">My Assigned Courses</label>
                    </div>
                </div>

                <div class="filter-buttons">
                    <button class="filter-btn <?php echo ($filter==='all')?'active':''; ?>" data-status="all">Show all</button>
                    <button class="filter-btn <?php echo ($filter==='active')?'active':''; ?>" data-status="active">Active</button>
                    <button class="filter-btn <?php echo ($filter==='completed')?'active':''; ?>" data-status="completed">Completed</button>
                </div>

                <div class="course-list">
                    <?php if (!empty($courses)): ?>
                        <?php foreach ($courses as $course): ?>
                            <div class="course-item">
                                <div class="course-icon" style="background-color: <?php echo e($course['color']); ?>;">
                                    <span class="icon-text"><?php echo e($course['icon_text']); ?></span>
                                </div>
                                <div class="course-details">
                                    <h4><?php echo e($course['title']); ?></h4>
                                    <?php if (!empty($course['desc'])): ?>
  <p class="course-desc"><?php echo e($course['desc']); ?></p>
<?php else: ?>
  <p class="course-desc">No description provided.</p>
<?php endif; ?>

<p class="course-status">Status: <b><?php echo e($course['status']); ?></b></p>

                                </div>
                                <a href="teacher_manage_course.php?course_id=<?php echo $course['course_id']; ?>">
                                    <button style="color:#fff;">Manage Courses</button>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p style="color:#777;">
                            No assigned courses<?php echo $q ? ' matching "'.e($q).'"' : ""; ?>.
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="container2">
                <div class="search-box">
                    <span class="search-icon">
                        <img src="../Assets/Images/search.png" width="20px" height="auto">
                    </span>
                    <input type="text" id="searchInput" placeholder="Search Assigned Courses" value="<?php echo e($q); ?>">
                </div>

                <div class="statistics-panel"></div>

                <div class="summary-stats-grid">
                    <div class="summary-stat-box">
                        <div class="stat-number"><?php echo (int)$assigned_courses; ?></div>
                        <p>Courses Assigned</p>
                    </div>
                    <div class="summary-stat-box">
                        <div class="stat-number"><?php echo (int)$application_pending; ?></div>
                        <p>Application Pending</p>
                    </div>
                </div>
            </div>
        </div>

        <script>
// Hook up the filter buttons
document.querySelectorAll('.filter-buttons .filter-btn').forEach(btn=>{
  btn.addEventListener('click', ()=>{
    const status = btn.dataset.status;
    const url = new URL(window.location.href);
    url.searchParams.set('status', status);
    const qInput = document.getElementById('searchInput');
    if (qInput && qInput.value.trim()) {
      url.searchParams.set('q', qInput.value.trim());
    }
    window.location.href = url.toString();
  });
});

// Wire the right-side search box
(function(){
  const input = document.getElementById('searchInput');
  if (!input) return;
  let t;
  input.addEventListener('input', function(){
    clearTimeout(t);
    t = setTimeout(function(){
      const url = new URL(window.location.href);
      const val = input.value.trim();
      if (val) url.searchParams.set('q', val); else url.searchParams.delete('q');
      // preserve current status tab
      const currentStatus = "<?php echo $filter; ?>";
      url.searchParams.set('status', currentStatus);
      window.location.href = url.toString();
    }, 500);
  });
  input.addEventListener('keydown', function(e){
    if (e.key === 'Enter') {
      e.preventDefault();
      const url = new URL(window.location.href);
      const val = input.value.trim();
      if (val) url.searchParams.set('q', val); else url.searchParams.delete('q');
      const currentStatus = "<?php echo $filter; ?>";
      url.searchParams.set('status', currentStatus);
      window.location.href = url.toString();
    }
  });
})();
        </script>

    </body>
</html>
