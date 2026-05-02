<?php
session_start();
date_default_timezone_set('Asia/Kathmandu');
include("../config/db.php");

/*
  TEACHER Certificates page
  - Shows certificates issued for students in courses assigned to THIS teacher
  - Fixes redirect-to-login bug (old file was checking student_id)
*/

if (empty($_SESSION['teacher_id'])) {
    header("Location: ../login.php");
    exit();
}

$teacher_id   = (int)$_SESSION['teacher_id'];
$active_page  = 'home';

function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* Fetch certificates for teacher's courses */
$certificates = [];
$sql = "
    SELECT
        cert.certificate_id,
        crs.course_name AS course_title,
        COALESCE(NULLIF(st.fullname,''), NULLIF(st.username,''), 'Student') AS student_name,
        cert.issue_date
    FROM certificates cert
    JOIN courses crs   ON crs.course_id = cert.course_id
    JOIN students st   ON st.student_id = cert.student_id
    WHERE crs.assigned_teacher = ?
    ORDER BY cert.issue_date DESC
";

if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $teacher_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $certificates[] = [
            'id'           => (int)$row['certificate_id'],
            'course_title' => $row['course_title'],
            'student_name' => $row['student_name'],
            'issue_date'   => date("F j, Y", strtotime($row['issue_date'])),
        ];
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Certificates</title>
    <link rel="stylesheet" href="../Assets/CSS/style.css">
</head>

<body>
<?php
    include("../components/sidebar.php");
    include("../components/tchtop.php");
?>

<div class="bgcontainer">
    <div class="maintext" style="color:#333333; text-align:left;">Certificates Issued</div>

    <div class="certificate-list">
        <?php if (!empty($certificates)): ?>
            <?php foreach ($certificates as $cert): ?>
                <div class="certificate-item">
                    <div class="cert-details">
                        <h4><?php echo e($cert['course_title']); ?></h4>
                        <p>Student: <?php echo e($cert['student_name']); ?></p>
                        <small>Issued on: <?php echo e($cert['issue_date']); ?></small>
                    </div>

                    <!-- Optional: if you have a working download/view script, set the correct path here -->
                    <!--
                    <form method="post" action="download_certificate.php" style="display:inline;">
                        <input type="hidden" name="certificate_id" value="<?php echo (int)$cert['id']; ?>">
                        <button type="submit" class="download-cert-btn">Download PDF</button>
                    </form>
                    -->
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p style="color:#666; font-size:14px;">No certificates found for your assigned courses yet.</p>
        <?php endif; ?>
    </div>
</div>

</body>
</html>
