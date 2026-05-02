<?php
session_start();
date_default_timezone_set('Asia/Kathmandu');
include("../config/db.php");

/*
  Teacher Students Page
  - Shows all students enrolled in courses assigned to the logged-in teacher
  - Table: Student Name, Course Name, Join Date
  - Includes: total counters + search (student/course)
*/

if (empty($_SESSION['teacher_id'])) {
    header("Location: ../login.php");
    exit();
}

$teacher_id  = (int)$_SESSION['teacher_id'];
$active_page = 'home';

function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$q = trim($_GET['q'] ?? '');

/* ---------- Build query (enrollments for teacher's courses) ---------- */
$rows = [];

$sql = "
    SELECT
        COALESCE(NULLIF(s.fullname,''), NULLIF(s.username,''), 'Student') AS student_name,
        c.course_name AS course_name,
        scs.join_date AS join_date
    FROM student_course_status scs
    JOIN students s ON s.student_id = scs.student_id
    JOIN courses  c ON c.course_id  = scs.course_id
    WHERE c.assigned_teacher = ?
";
$params = [$teacher_id];
$types  = "i";

if ($q !== '') {
    $sql .= " AND (s.fullname LIKE ? OR s.username LIKE ? OR c.course_name LIKE ?)";
    $like = "%{$q}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types   .= "sss";
}

$sql .= " ORDER BY scs.join_date DESC, c.course_name ASC, student_name ASC";

if ($st = $conn->prepare($sql)) {
    $st->bind_param($types, ...$params);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) {
        $rows[] = [
            'student_name' => $r['student_name'],
            'course_name'  => $r['course_name'],
            'join_date'    => $r['join_date'] ? date("M j, Y", strtotime($r['join_date'])) : '—'
        ];
    }
    $st->close();
}

/* ---------- Counters ---------- */
$total_enrollments = count($rows);
$total_students = 0;

$sqlCount = "
    SELECT COUNT(DISTINCT scs.student_id) AS cnt
    FROM student_course_status scs
    JOIN courses c ON c.course_id = scs.course_id
    JOIN students s ON s.student_id = scs.student_id
    WHERE c.assigned_teacher = ?
";
$params2 = [$teacher_id];
$types2  = "i";
if ($q !== '') {
    $sqlCount .= " AND (s.fullname LIKE ? OR s.username LIKE ? OR c.course_name LIKE ?)";
    $like = "%{$q}%";
    $params2[] = $like;
    $params2[] = $like;
    $params2[] = $like;
    $types2   .= "sss";
}
if ($ct = $conn->prepare($sqlCount)) {
    $ct->bind_param($types2, ...$params2);
    $ct->execute();
    $ct->bind_result($total_students);
    $ct->fetch();
    $ct->close();
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Students Enrolled</title>
    <link rel="stylesheet" href="../Assets/CSS/style.css">
    <style>
      .table-wrap{overflow:auto;}
      table.simple-table{width:100%; border-collapse:collapse; background:#fff; border-radius:14px; overflow:hidden;}
      table.simple-table th, table.simple-table td{padding:12px 14px; border-bottom:1px solid #eee; text-align:left; font-size:14px;}
      table.simple-table th{font-weight:700; color:#333;}
      table.simple-table tr:last-child td{border-bottom:none;}
      .top-row{display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;}
      .count-pill{background:#f3f4f6; padding:8px 12px; border-radius:999px; font-size:13px; color:#333;}
      .search-inline{display:flex; gap:8px; align-items:center; }
      .search-inline input{padding:10px 12px; border:1px solid #ddd; border-radius:10px; min-width:240px;}
      .btn-clear{padding:10px 12px; border-radius:10px; border:1px solid #ddd; background:#fff; cursor:pointer;}
      .muted{color:#666; font-size:14px; padding:10px 0;}
    </style>
</head>

<body>
<?php
    include("../components/sidebar.php");
    include("../components/tchtop.php");
?>

<div class="layout">
  <div class="container1">
      <div class="dashhead-all">
          <div style="font-family:Poppins;">
              <label class="maintext">Students Enrolled</label>
          </div>
      </div>

          <?php if (!empty($rows)): ?>
              <div class="table-wrap">
                <table class="simple-table">
                    <thead>
                        <tr>
                            <th style="width:40%;">Student Name</th>
                            <th style="width:40%;">Course</th>
                            <th style="width:20%;">Join Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><?php echo e($r['student_name']); ?></td>
                                <td><?php echo e($r['course_name']); ?></td>
                                <td><?php echo e($r['join_date']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
              </div>
          <?php else: ?>
              <div class="muted">
                <?php echo $q !== '' ? 'No results found for "'.e($q).'".' : 'No students have enrolled in your courses yet.'; ?>
              </div>
          <?php endif; ?>

  </div>

  <div class="container2">

    <div class="search-box">
                    <span class="search-icon">
                        <img src="../Assets/Images/search.png" width="20px" height="auto">
                    </span>
                    <input type="text" id="searchInput" placeholder="Search Students" value="<?php echo e($q); ?>">
                </div>

                <div class="statistics-panel"></div>

                <div class="summary-stats-grid">
                    <div class="summary-stat-box">
                        <div class="stat-number"><?php echo (int)$total_students; ?></div>
                        <p>Enrolled Students</p>
                    </div>
                    <div class="summary-stat-box">
                        <div class="stat-number"><?php echo (int)$total_enrollments; ?></div>
                        <p>Enrollments</p>
                    </div>
                </div>
  </div>
</div>

<script>
  // Auto search submit with small delay
  (function(){
    const inp = document.querySelector('form.search-inline input[name="q"]');
    if (!inp) return;
    let t;
    inp.addEventListener('input', ()=>{
      clearTimeout(t);
      t = setTimeout(()=> inp.form.submit(), 400);
    });
  })();
</script>

</body>
</html>
