<?php
session_start();
include("../config/db.php");

// Redirect if not logged in
if (empty($_SESSION['student_id'])) {
    header("Location: ../login.php");
    exit();
}

$student_id  = (int) $_SESSION['student_id'];
$active_page = 'home';

/* Small helper for safe output */
function e($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/*
 * Fetch resource list for this student.
 * Show resources for courses that the student is enrolled in
 * according to student_course_status.
 * Also (optionally) exclude file_type = 'assignment' so only
 * notes/chapters/syllabus appear here.
 */
$sql = "
    SELECT 
        r.resource_id,
        r.file_name,
        r.file_type,
        r.file_path,
        c.course_name,
        COALESCE(NULLIF(t.fullname,''), t.username, 'Unknown') AS instructor,
        r.upload_date
    FROM resources r
    JOIN courses c 
        ON c.course_id = r.course_id
    LEFT JOIN teachers t 
        ON t.teacher_id = r.uploaded_by
    WHERE r.course_id IN (
        SELECT scs.course_id 
        FROM student_course_status scs
        WHERE scs.student_id = ?
    )
      AND (r.file_type IS NULL OR r.file_type <> 'assignment')
    ORDER BY c.course_name ASC, r.upload_date DESC
";

$resources = [];
if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $course = $row['course_name'];

        if (!isset($resources[$course])) {
            $resources[$course] = [];
        }

        $resources[$course][] = [
            'file_name'   => $row['file_name'],
            'file_type'   => $row['file_type'],
            'file_path'   => $row['file_path'],
            'instructor'  => $row['instructor'],
            'upload_date' => date("M j, Y", strtotime($row['upload_date'])),
        ];
    }
    $stmt->close();
}
?>
<html>
<head>
    <title>Resources</title>
    <link rel="stylesheet" href="../Assets/CSS/style.css">
</head>

<body>
    <?php
    include("../components/sidebar.php");
    include("../components/stdtop.php");
    ?>
    
    <div class="bgcontainer">
        <div class="maintext" style="color:#333333; text-align:left;">Resources</div>

        <div class="resources-card">
            <?php if (!empty($resources)): ?>
                <?php foreach ($resources as $courseName => $files): ?>
                    <div class="resource-section">
                        <h3 style="color:#333; margin-bottom:10px;"><?php echo e($courseName); ?></h3>

                        <div class="resource-buttons-container">
                            <?php foreach ($files as $res): ?>
                                <form method="post" action="download_resource.php" style="display:inline;">
                                    <input type="hidden" name="file_path" value="<?php echo e($res['file_path']); ?>">
                                    <button 
                                        class="task-note-button" 
                                        title="Uploaded by <?php echo e($res['instructor']); ?> on <?php echo e($res['upload_date']); ?>">
                                        <?php echo e($res['file_name']); ?>
                                    </button>
                                </form>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="color:#777;">No resources available for your enrolled courses yet.</p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
