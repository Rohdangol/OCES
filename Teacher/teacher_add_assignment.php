<?php
session_start();
date_default_timezone_set('Asia/Kathmandu');
include("../config/db.php");

// ---------- Auth ----------
if (empty($_SESSION['teacher_id'])) {
    header("Location: ../login.php");
    exit();
}
$teacher_id  = (int) $_SESSION['teacher_id'];
$active_page = 'mycourse';

// ---------- Input ----------
$course_id = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;
if ($course_id <= 0) { die("Invalid course."); }

// ---------- Verify ownership (teacher must be assigned to this course) ----------
$own = $conn->prepare("SELECT course_name FROM courses WHERE course_id=? AND assigned_teacher=?");
$own->bind_param("ii", $course_id, $teacher_id);
$own->execute();
$own->bind_result($course_name);
$has = $own->fetch();
$own->close();
if (!$has) { die("You are not assigned to this course."); }

// ---------- Ensure assignment.file_path column exists ----------
$colRes = $conn->query("SHOW COLUMNS FROM assignment LIKE 'file_path'");
if (!$colRes || $colRes->num_rows === 0) {
    // add a nullable column to store assignment file path
    $conn->query("ALTER TABLE assignment ADD COLUMN file_path VARCHAR(255) NULL AFTER total_mark");
}

// ---------- CSRF ----------
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$CSRF = $_SESSION['csrf_token'];

$flash = ['type'=>null,'msg'=>null];

// ---------- Helpers ----------
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function upload_assignment_file_or_null(string $field): ?array {
    // returns ['path' => 'uploads/assignments/xxx.ext', 'name' => 'xxx.ext'] or ['error'=>'...'] or null
    if (empty($_FILES[$field]['name'])) return null;

    $allowed_ext = ['pdf','doc','docx','zip','rar','ppt','pptx','txt','png','jpg','jpeg'];
    $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed_ext)) {
        return ['error' => 'Invalid file type. Allowed: '.implode(', ', $allowed_ext)];
    }

    $dir = __DIR__ . '/../uploads/assignments/';
    if (!is_dir($dir)) @mkdir($dir, 0777, true);

    $fname = 'assign_'.time().'_'.mt_rand(1000,9999).'.'.$ext;
    $dest  = $dir . $fname;

    if (!move_uploaded_file($_FILES[$field]['tmp_name'], $dest)) {
        return ['error' => 'Failed to upload file.'];
    }
    return ['path' => 'uploads/assignments/'.$fname, 'name' => $fname];
}

// ---------- Handle POST ----------
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action'] ?? '') === 'create') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $flash = ['type'=>'error','msg'=>'Invalid request.'];
    } else {
        $title       = trim($_POST['title'] ?? '');
        $desc        = trim($_POST['description'] ?? '');
        $total_mark  = (int)($_POST['total_mark'] ?? 100);
        // you have a due_date field in the form; add column in DB if you want to store it

        if ($title === '') {
            $flash = ['type'=>'error','msg'=>'Title is required.'];
        } else {
            // file upload   (optional)
            $upload = upload_assignment_file_or_null('assignment_file');
            if (isset($upload['error'])) {
                $flash = ['type'=>'error','msg'=>$upload['error']];
            } else {
                $file_path = $upload['path'] ?? null;

                // Insert into assignment (now with file_path)
                $sqlA = "INSERT INTO assignment 
                            (course_id, teacher_id, title, description, total_mark, file_path)
                         VALUES (?, ?, ?, ?, ?, ?)";
                if ($st = $conn->prepare($sqlA)) {
                    $st->bind_param("iissis",
                        $course_id,
                        $teacher_id,
                        $title,
                        $desc,
                        $total_mark,
                        $file_path
                    );

                    if ($st->execute()) {
                        $assignment_id = $st->insert_id;
                        $st->close();

                        // If a file was uploaded, also add it into resources as file_type='assignment'
                        if (!empty($file_path)) {
                            $file_name = basename($file_path);

                            $rs = $conn->prepare("INSERT INTO resources (course_id, file_name, file_type, file_path, uploaded_by) VALUES (?, ?, 'assignment', ?, ?)");
                            $rs->bind_param("issi", $course_id, $file_name, $file_path, $teacher_id);
                            $rs->execute();
                            $rs->close();
                        }

                        $_SESSION['flash_type'] = 'success';
                        $_SESSION['flash_msg']  = 'Assignment created successfully.';
                        header("Location: teacher_manage_course.php?course_id=".$course_id);
                        exit();
                    } else {
                        $flash = ['type'=>'error','msg'=>'Failed to create assignment.'];
                        $st->close();
                    }
                } else {
                    $flash = ['type'=>'error','msg'=>'Database error while creating assignment.'];
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title>Create Assignment · <?php echo e($course_name); ?></title>
  <link rel="stylesheet" href="../Assets/CSS/style.css">
<style>
  .form-card {
    background:#fff;
    border-radius:16px;
    padding:20px;
    box-shadow:0 4px 14px rgba(0,0,0,.06);
    overflow: hidden;
  }

  /* 2-column grid, responsive */
  .form-grid {
    display:grid;
    grid-template-columns: 1fr 1fr;
    gap:16px;
    width: 100%;
  }

  .form-grid .full { grid-column: 1 / -1; }

  @media (max-width: 768px) {
    .form-grid { grid-template-columns: 1fr; }
  }

  .label {
    font-weight:600;
    margin-bottom:6px;
    display:block;
  }

  /* Apply box-sizing ONLY to inputs inside this form */
  .form-card .input,
  .form-card .textarea,
  .form-card .select,
  .form-card .file {
    box-sizing: border-box;
    width: 100%;
    max-width: 100%;
    padding:10px 12px;
    border:1px solid #e5e7eb;
    border-radius:10px;
    font-family: inherit;
    outline: none;
  }

  .form-card .select { height: 42px; }
  .form-card .file { padding: 8px 12px; }

  .actions {
    margin-top:14px;
    display:flex;
    gap:10px;
    flex-wrap: wrap;
  }

  .btn-secondary { background:#f5f5f5; color:#333; }

  .hint { color:#666; font-size:12px; margin-top:6px; }
</style>

</head>
<body>
<?php
  include("../components/sidebar.php");
  include("../components/tchtop.php");
?>

<div class="layout">
  <div class="container1">
    <div class="dashhead">
      <div style="font-family:Poppins;">
        <label class="maintext">Create Assignment</label>
        <p>Course: <?php echo e($course_name); ?></p>
      </div>
      <img class="img2" src="../Assets/Images/Std2vector.png">
    </div>

    <?php if ($flash['type']): ?>
      <div class="flash <?php echo e($flash['type']); ?>" style="margin-bottom:12px;"><?php echo e($flash['msg']); ?></div>
    <?php endif; ?>

    <div class="form-card">
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="action" value="create">
        <input type="hidden" name="csrf"   value="<?php echo e($CSRF); ?>">

        <div class="form-grid">
          <div class="full">
            <label class="label">Title *</label>
            <input class="input" type="text" name="title" placeholder="e.g., Assignment 1: Wireframing" required>
          </div>

          <div class="full">
            <label class="label">Description</label>
            <textarea class="textarea" name="description" rows="6" placeholder="Instructions, grading rubric, resources link..."></textarea>
          </div>

          <div>
            <label class="label">Total Marks</label>
            <input class="input" type="number" min="1" name="total_mark" value="100">
          </div>

          <div>
            <label class="label">Due Date (optional)</label>
            <input class="input" type="datetime-local" name="due_date">
          </div>

          <div class="full">
            <label class="label">Attach File (optional)</label>
            <input class="file" type="file" name="assignment_file" accept=".pdf,.doc,.docx,.zip,.rar,.ppt,.pptx,.txt,.png,.jpg,.jpeg">
            <small style="color:#666;">Allowed: pdf, doc, docx, zip/rar, ppt/pptx, txt, png/jpg.</small>
          </div>
        </div>

        <div class="actions">
          <button class="btn btn-secondary" type="button" onclick="history.back()">Cancel</button>
          <button class="btn btn-primary"  type="submit">Create Assignment</button>
        </div>
      </form>
    </div>
  </div>

  <div class="container2">
    <div class="most-picked-courses-panel">
      <div class="panel-title">Tips</div>
      <p style="color:#555; line-height:1.5;">
        • Add clear instructions and rubric in the description.<br>
        • Upload a PDF brief so students can download easily.<br>
        • Remember to set a due date if needed.
      </p>
    </div>
  </div>
</div>
</body>
</html>
