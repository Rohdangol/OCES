<?php
session_start();
date_default_timezone_set('Asia/Kathmandu');
include("../config/db.php");

if (empty($_SESSION['student_id'])) {
    header("Location: ../login.php");
    exit();
}

$student_id = (int)$_SESSION['student_id'];

function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* Fetch student certificates */
$certificates = [];
$sql = "
    SELECT
        cert.certificate_id,
        cert.issue_date,
        c.course_name
    FROM certificates cert
    JOIN courses c ON c.course_id = cert.course_id
    WHERE cert.student_id = ?
    ORDER BY cert.issue_date DESC
";

if ($st = $conn->prepare($sql)) {
    $st->bind_param("i", $student_id);
    $st->execute();
    $rs = $st->get_result();
    while ($row = $rs->fetch_assoc()) {
        $certificates[] = [
            'certificate_id' => (int)$row['certificate_id'],
            'course_name'    => $row['course_name'],
            'issue_date'     => date("F j, Y", strtotime($row['issue_date']))
        ];
    }
    $st->close();
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>My Certificates</title>
    <link rel="stylesheet" href="../Assets/CSS/style.css">
</head>
<body>

<?php
include("../components/sidebar.php");
include("../components/stdtop.php");
?>

    <div class="bgcontainer">
        <div class="maintext" style="color:#333333; text-align:left;">My Certificates</div>


    <?php if (!empty($certificates)): ?>
      <div class="course-list">
        <?php foreach ($certificates as $cert): ?>
          <div class="course-item">
            <div class="course-icon" style="background:#E3F2FD;">
              <span class="icon-text">
                <?php echo strtoupper(substr($cert['course_name'], 0, 2)); ?>
              </span>
            </div>

            <div class="course-details">
              <h4><?php echo e($cert['course_name']); ?></h4>
              <p>Issued on <?php echo e($cert['issue_date']); ?></p>
            </div>

            <!-- ✅ CORRECT DOWNLOAD LINK -->
            <a href="download_certificate.php?certificate_id=<?php echo (int)$cert['certificate_id']; ?>">
              <button style="color:#fff;">Show Certificate</button>
            </a>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p style="color:#666;">No certificates earned yet.</p>
    <?php endif; ?>
  </div>

</div>

</body>
</html>
