<?php
// certificate.php

include("../config/db.php"); // must create $conn (mysqli)
$active_page = 'home';

// 1) Get certificate_id from GET
if (!isset($_GET['certificate_id'])) {
    die("Certificate ID missing. Use ?certificate_id=123");
}

$certificate_id = (int)$_GET['certificate_id'];
if ($certificate_id <= 0) {
    die("Invalid Certificate ID.");
}

// 2) Fetch certificate + student + course
$sql = "
  SELECT 
    c.certificate_id,
    c.issue_date,
    s.fullname AS student_name,
    co.course_name AS course_title
  FROM certificates c
  JOIN students s ON s.student_id = c.student_id
  JOIN courses co ON co.course_id = c.course_id
  WHERE c.certificate_id = ?
  LIMIT 1
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    die("SQL Prepare failed: " . $conn->error);
}

$stmt->bind_param("i", $certificate_id);

if (!$stmt->execute()) {
    die("SQL Execute failed: " . $stmt->error);
}

$r = $stmt->get_result();
if ($r->num_rows === 0) {
    die("Invalid certificate (not found).");
}

$row = $r->fetch_assoc();

// 3) Values to print on certificate
$studentName = $row['student_name'] ?? '';
$courseTitle = $row['course_title'] ?? '';
$issuedDate  = !empty($row['issue_date']) ? date("F j, Y", strtotime($row['issue_date'])) : '';
$certNo      = $row['certificate_code'] ?? ('CERT-' . $row['certificate_id']);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
          <link rel="stylesheet" href="../Assets/CSS/style.css">

  <!-- html2canvas + jsPDF (CDN) -->
  <script src="https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>

  <style>
    body{ margin:0; font-family:Arial, sans-serif; background:#f4f6fb; }
    .topbar{
      padding:16px 22px; display:flex; justify-content:space-between; align-items:center;
      background:#ffffff; border-radius: 25px; margin-top: 10px;
    }
    .btn{
      background:#5b5fd3; color:#fff; border:0; padding:10px 14px; border-radius:10px;
      cursor:pointer; font-weight:700;
    }
    .page{ padding:22px; display:flex; justify-content:center; }

    #certArea{
      width:min(80vw, 1200px);
      aspect-ratio: 3 / 2;
      position:relative;
      background:#fff;
      overflow:hidden;
      border-radius:14px;
      box-shadow:0 10px 30px rgba(0,0,0,.1);
    }
    #certArea img{
      width:100%; height:100%; object-fit:cover; display:block;
      user-select:none; pointer-events:none;
    }
    .t{
      position:absolute;
      left:50%;
      transform:translateX(-50%);
      color:#1a1a1a;
      text-align:center;
      white-space:nowrap;
    }
    .student-name{ top:45%; font-size: clamp(18px, 2.3vw, 30px); font-weight:900; letter-spacing:0.5px; }
    /* override centering for course title so it aligns with the blank line */
.course-title{
  top: 52%;
  left: 57%;              /* tweak: 56%–60% depending on your template */
  transform: none;        /* IMPORTANT: stop translateX(-50%) */
  text-align: left;
  font-size: clamp(12px, 1.5vw, 18px);
  font-weight: 700;
  white-space: nowrap;
}

    .issue-date{ top:56%; left: 32%; font-size: clamp(12px, 1.5vw, 18px); font-weight:700; }
    .cert-no{ top:83%; left:54% ;font-size: clamp(12px, 1.4vw, 16px); font-weight:700; }

    @media print { .topbar, .page { display:none; } }
  </style>
</head>

<body>
  <?php
      include("../components/sidebar.php");
    ?>
  <div class="topbar">
    <div class="maintext" style="color:#333333; text-align:left;">Certificate Preview</div>
    <button class="btn" id="downloadBtn">Download PDF</button>
  </div>

  <div class="page">
    <div id="certArea">
      <!-- IMPORTANT: Fix this path based on where this file is located -->
      <img src="../Assets/Images/certificate_template.png" alt="Certificate Template" />

      <div class="t student-name" id="studentName"></div>
      <div class="t course-title" id="courseTitle"></div>
      <div class="t issue-date" id="issueDate"></div>
      <div class="t cert-no" id="certNo"></div>
    </div>
  </div>

<script>
  const data = {
    studentName: <?= json_encode($studentName) ?>,
    courseTitle: <?= json_encode($courseTitle) ?>,
    issueDate: <?= json_encode($issuedDate) ?>,
    certNo: <?= json_encode($certNo) ?>
  };

  document.getElementById('studentName').textContent = data.studentName;
  document.getElementById('courseTitle').textContent = data.courseTitle;
  document.getElementById('issueDate').textContent   = data.issueDate;
  document.getElementById('certNo').textContent      = data.certNo;

  document.getElementById('downloadBtn').addEventListener('click', async () => {
    const cert = document.getElementById('certArea');

    const canvas = await html2canvas(cert, {
      scale: 3,
      useCORS: true,
      backgroundColor: null
    });

    const imgData = canvas.toDataURL('image/png');
    const { jsPDF } = window.jspdf;

    const pdf = new jsPDF({ orientation:'landscape', unit:'pt', format:'a4' });

    const pageWidth  = pdf.internal.pageSize.getWidth();
    const pageHeight = pdf.internal.pageSize.getHeight();

    const imgWidth = pageWidth;
    const imgHeight = (canvas.height * imgWidth) / canvas.width;

    let x = 0;
    let y = (pageHeight - imgHeight) / 2;

    if (imgHeight > pageHeight) {
      const newHeight = pageHeight;
      const newWidth = (canvas.width * newHeight) / canvas.height;
      x = (pageWidth - newWidth) / 2;
      y = 0;
      pdf.addImage(imgData, 'PNG', x, y, newWidth, newHeight);
    } else {
      pdf.addImage(imgData, 'PNG', x, y, imgWidth, imgHeight);
    }

    pdf.save(`Certificate-${data.certNo}.pdf`);
  });
</script>
</body>
</html>
