<?php
session_start();
include("../config/db.php");
date_default_timezone_set('Asia/Kathmandu');

/* ---------- Auth ---------- */
if (empty($_SESSION['student_id'])) {
    header("Location: ../login.php");
    exit();
}

$student_id    = (int) $_SESSION['student_id'];
$course_id     = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;
$assignment_id = isset($_GET['assignment_id']) ? (int)$_GET['assignment_id'] : 0;
$active_page   = 'taskpage';

/* ---------- Messages for UI ---------- */
$msg_success = '';
$msg_error   = '';

/* ---------- Handle POST (upload + mark complete) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* === 1) UPLOAD / UPDATE SUBMISSION === */
    if (isset($_POST['upload_submission'])) {

        if (!isset($_FILES['submission_file']) || $_FILES['submission_file']['error'] === UPLOAD_ERR_NO_FILE) {
            $msg_error = "Please choose a file to upload.";
        } else {
            $file = $_FILES['submission_file'];

            // Basic validation
            $allowed_ext = ['pdf','doc','docx','ppt','pptx','xls','xlsx','jpg','jpeg','png','zip','rar'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            if (!in_array($ext, $allowed_ext)) {
                $msg_error = "File type not allowed.";
            } elseif ($file['error'] !== UPLOAD_ERR_OK) {
                $msg_error = "Error while uploading file.";
            } else {

                // Destination folder (make sure this exists and is writable)
                $uploadDir = '../uploads/submissions/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }

                $newName  = 'sub_'.$assignment_id.'_'.$student_id.'_'.time().'_'.mt_rand(1000,9999).'.'.$ext;
                $destPath = $uploadDir . $newName;              // for moving the file
                $dbPath   = 'uploads/submissions/'.$newName;    // path to store in DB (relative)

                if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                    $msg_error = "Could not save uploaded file.";
                } else {
                    // Check if submission already exists
                    $sub_id = null;
                    if ($stSub = $conn->prepare("SELECT submission_id FROM assignment_submission WHERE assignment_id = ? AND student_id = ? LIMIT 1")) {
                        $stSub->bind_param("ii", $assignment_id, $student_id);
                        $stSub->execute();
                        $stSub->bind_result($sub_id);
                        $stSub->fetch();
                        $stSub->close();
                    }

                    if ($sub_id) {
                        // Update existing submission, keep status as 'pending'
                        if ($up = $conn->prepare("UPDATE assignment_submission SET submitted_file = ?, submitted_at = NOW(), status = 'pending' WHERE submission_id = ?")) {
                            $up->bind_param("si", $dbPath, $sub_id);
                            $up->execute();
                            $up->close();
                        }
                    } else {
                        // Insert new submission with status 'pending'
                        if ($ins = $conn->prepare("INSERT INTO assignment_submission (assignment_id, student_id, submitted_file, submitted_at, status) VALUES (?, ?, ?, NOW(), 'pending')")) {
                            $ins->bind_param("iis", $assignment_id, $student_id, $dbPath);
                            $ins->execute();
                            $ins->close();
                        }
                    }

                    $msg_success = "Submission uploaded. Now click 'Mark as Complete' when you’re ready to submit.";
                }
            }
        }
    }

    /* === 2) MARK AS COMPLETE (TURN BUTTON GREEN + UPDATE STATUS) === */
    if (isset($_POST['mark_complete'])) {

        // Only allow marking complete if there is already a submission
        $sub_id = null;
        if ($stSub = $conn->prepare("SELECT submission_id FROM assignment_submission WHERE assignment_id = ? AND student_id = ? LIMIT 1")) {
            $stSub->bind_param("ii", $assignment_id, $student_id);
            $stSub->execute();
            $stSub->bind_result($sub_id);
            $stSub->fetch();
            $stSub->close();
        }

        if ($sub_id) {
            // From student side: 'submitted' = completed
            if ($up = $conn->prepare("UPDATE assignment_submission SET status = 'submitted', submitted_at = NOW() WHERE submission_id = ?")) {
                $up->bind_param("i", $sub_id);
                $up->execute();
                $up->close();
                $msg_success = "Assignment marked as completed.";
            }
        } else {
            $msg_error = "Please upload your work before marking as complete.";
        }
    }

    // After handling POST, we will fetch fresh data below via $sqlAsg
}


if ($course_id <= 0 || $assignment_id <= 0) {
    die("Invalid request.");
}

/* ---------- Helper ---------- */
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ---------- Ensure student is enrolled in this course ---------- */
$enrolled = false;
if ($st = $conn->prepare("SELECT COUNT(*) FROM student_course_status WHERE course_id = ? AND student_id = ?")) {
    $st->bind_param("ii", $course_id, $student_id);
    $st->execute();
    $st->bind_result($cnt);
    $st->fetch();
    $st->close();
    $enrolled = ($cnt > 0);
}
if (!$enrolled) {
    die("You are not enrolled in this course.");
}

/* ---------- Fetch course + instructor ---------- */
$sqlCourse = "
    SELECT 
        c.course_id,
        c.course_name,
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

/* ---------- Fetch assignment + student's submission ---------- */
$sqlAsg = "
    SELECT a.assignment_id,
    a.title, a.file_path,
    COALESCE(NULLIF(a.description,''), '')
    AS description,
    a.total_mark,
    s.submission_id, 
    s.status AS submission_status, 
    COALESCE(s.marks_obtained, 0) AS marks_obtained 
    FROM assignment a 
    LEFT JOIN assignment_submission s ON 
    s.assignment_id = a.assignment_id AND 
    s.student_id = ? 
    WHERE a.assignment_id = ? AND 
    a.course_id = ? 
    LIMIT 1
";

$assignment = null;
if ($st = $conn->prepare($sqlAsg)) {
    $st->bind_param("iii", $student_id, $assignment_id, $course_id);
    $st->execute();
    $res = $st->get_result();
    $assignment = $res->fetch_assoc();
    $st->close();
}
if (!$assignment) {
    die("Assignment not found.");
}

/* ---------- Course resources for this task page ----------
   Split into:
   - notes: resources with file_type != 'assignment'


/* ---------- Progress for THIS assignment only ---------- */
$total_points  = (int)$assignment['total_mark'];
$earned_points = (int)$assignment['marks_obtained'];

$submission_status = $assignment['submission_status'] ?: 'not submitted';

$approved_percent   = 0;
$pending_percent    = 0;
$uncomplete_percent = 0;

// 'reviewed' = teacher checked, 'submitted' or 'pending' = waiting for review
if ($submission_status === 'reviewed') {
    $approved_percent = 100;
} elseif ($submission_status === 'submitted' || $submission_status === 'pending') {
    $pending_percent = 100;
} else {
    $uncomplete_percent = 100;
}

$points_current = $earned_points;
$points_total   = $total_points;

/* ---------- Prepare helper variables for view ---------- */
$task_title       = !empty($assignment['title']) ? $assignment['title'] : ('Assignment #'.$assignment['assignment_id']);
$task_instructor  = $course['instructor_name'];
$task_date        = !empty($assignment['created_at']) ? date("F jS, Y", strtotime($assignment['created_at'])) : '';
$task_points      = (int)$assignment['total_mark'];
$task_description = !empty($assignment['description'])
                    ? $assignment['description']
                    : 'No additional instructions provided for this assignment.';
$submission_status_label = ucfirst($submission_status);
$earned_marks           = (int)$assignment['marks_obtained'];

?>
<!DOCTYPE html>
<html>
<head>
    <title><?php echo e($task_title); ?></title>
    <link rel="stylesheet" href="../Assets/CSS/style.css">
</head>
<body>
<?php
include("../components/sidebar.php");
include("../components/stdtop.php");
?>

<div class="layout task-page-layout">
    
    <!-- LEFT: Assignment content -->
    <div class="container1 task-content-container">
        <div class="task-header">
            <div class="task-icon-bg">
                <img src="../Assets/Images/enrolled.png" alt="Task Icon" class="task-main-icon">
            </div>
            <div class="task-info">
                <h1><?php echo e($task_title); ?></h1>
                <p>
                    By <?php echo e($task_instructor); ?>
                    <?php if ($task_date): ?> • <?php echo e($task_date); ?><?php endif; ?>
                    <?php if (!empty($assignment['due_date'])): ?>
                        • Due: <?php echo date("M j, Y g:ia", strtotime($assignment['due_date'])); ?>
                    <?php endif; ?>
                </p>
                <p style="font-size:13px; color:#666;">
                    Status: <?php echo e($submission_status_label); ?> ·
                    Marks: <?php echo $earned_marks; ?>/<?php echo $task_points; ?>
                </p>
            </div>
            <div class="task-points">
                <p><?php echo $task_points; ?> points</p>
            </div>
        </div>
        
        <div class="containerbg">
            <p class="task-description">
                <?php echo nl2br(e($task_description)); ?>
            </p>

            <h3>Assignments</h3>
            <div class="task-buttons-grid">
                <?php if (!empty($assignment)): ?>
                    <a class="task-assignment-button"
                           href="../<?php echo e($assignment['file_path']); ?>" target="_blank"> <?php echo nl2br(e($task_title ));?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        </div>
    

    <!-- RIGHT: work, comments, progress -->

    <div class="container2">

        <div class="sidebar-panel your-work-panel">
            <h3>Your work</h3>
    
            <?php if (!empty($msg_success)): ?>
                <p style="color: #16a34a; font-size: 13px; margin-bottom:8px;"><?php echo e($msg_success); ?></p>
            <?php endif; ?>
    
            <?php if (!empty($msg_error)): ?>
                <p style="color: #dc2626; font-size: 13px; margin-bottom:8px;"><?php echo e($msg_error); ?></p>
            <?php endif; ?>
    
            <!-- Upload submission -->
            <form method="post" enctype="multipart/form-data" style="margin-bottom:10px;">
                <input type="file" name="submission_file" style="margin-bottom:8px; width:100%;">
                <button type="submit" name="upload_submission"
                        class="action-button primary-btn"
                        style="margin-bottom: 15px; width:100%;">
                    + Add / Update Submission
                </button>
            </form>
    
            <!-- Mark as complete -->
            <form method="post">
                <button type="submit"
                        name="mark_complete"
                        class="action-button secondary-btn"
                        style="<?php echo ($submission_status === 'submitted') ? 'background-color:#22c55e;color:#fff;' : ''; ?>; width:100%;">
                    Mark as Complete
                </button>
            </form>
        </div>
    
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
        </div>
    
    
    </aside>
    </div>


    </form>
</div>

        
        <!--<div class="sidebar-panel comments-panel">
            <h3>Comments</h3>
            <div class="comment-section private-comment">
                <h4>Private Comment</h4>
                <p>Add private comment to the teacher</p>
            </div>
            <div class="comment-section class-comment">
                <h4>Class Comment</h4>
                <p>Add a class comment</p>
            </div>
        </div>-->


    </div>
</div>

</body>
</html>
