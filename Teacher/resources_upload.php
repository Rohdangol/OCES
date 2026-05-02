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

// ---------- CSRF ----------
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$CSRF = $_SESSION['csrf_token'];

$flash = ['type'=>null,'msg'=>null];

// ---------- Helpers ----------
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// returns ['path'=>'uploads/resources/xxx.ext','name'=>'xxx.ext','type'=>'<detected>'] or ['error'=>...]
function upload_resource_file_or_null(string $field): ?array {
    if (empty($_FILES[$field]['name'])) return null;

    $allowed_ext = ['pdf','doc','docx','ppt','pptx','xls','xlsx','zip','rar','txt','png','jpg','jpeg','gif','mp4','mov','avi','mkv','csv'];
    $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed_ext)) {
        return ['error' => 'Invalid file type. Allowed: '.implode(', ', $allowed_ext)];
    }

    $dir = __DIR__ . '/../uploads/resources/';
    if (!is_dir($dir)) @mkdir($dir, 0777, true);

    $fname = 'res_'.time().'_'.mt_rand(1000,9999).'.'.$ext;
    $dest  = $dir.$fname;

    if (!move_uploaded_file($_FILES[$field]['tmp_name'], $dest)) {
        return ['error' => 'Failed to upload file.'];
    }

    // auto-derive a generic type from extension 
    $map = [
        'pdf'=>'pdf','doc'=>'doc','docx'=>'doc',
        'ppt'=>'slide','pptx'=>'slide',
        'xls'=>'sheet','xlsx'=>'sheet','csv'=>'sheet',
        'zip'=>'archive','rar'=>'archive',
        'txt'=>'text',
        'png'=>'image','jpg'=>'image','jpeg'=>'image','gif'=>'image',
        'mp4'=>'video','mov'=>'video','avi'=>'video','mkv'=>'video'
    ];
    $detected = $map[$ext] ?? 'file';

    return ['path'=>'uploads/resources/'.$fname,'name'=>$fname,'type'=>$detected];
}

// ---------- Handle POST ----------
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action'] ?? '') === 'upload') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $flash = ['type'=>'error','msg'=>'Invalid request.'];
    } else {
        $title       = trim($_POST['resource_title'] ?? '');
        $chosen_type = trim($_POST['resource_type'] ?? 'file');  // 'file','link','pdf','image', etc.
        $url         = trim($_POST['resource_url'] ?? '');

        if ($title === '') {
            $flash = ['type'=>'error','msg'=>'Title is required.'];
        } else {
            // must have either a file or a URL
            $upload = upload_resource_file_or_null('resource_file');
            if (!$upload && $url === '') {
                $flash = ['type'=>'error','msg'=>'Please upload a file or provide a URL.'];
            } else {
                $file_path = null;
                $file_name = $title; // store title in file_name column for links; for files we can keep title but okay
                $file_type = $chosen_type;

                if ($upload && empty($upload['error'])) {
                    $file_path = $upload['path'];
                    // keep the chosen type if teacher picked one; else use detected
                    if ($file_type === 'file' || $file_type === '') {
                        $file_type = $upload['type']; // pdf/image/video/etc
                    }
                } elseif ($upload && isset($upload['error'])) {
                    $flash = ['type'=>'error','msg'=>$upload['error']];
                }

                if (!$flash['type']) {
                    if ($url !== '' && !$file_path) {
                        // treat as link resource
                        $file_type = ($file_type === 'file') ? 'link' : $file_type; // default to link
                        $file_path = $url; // store URL in file_path
                    }

                    $sql = "INSERT INTO resources (course_id, file_name, file_type, file_path, uploaded_by)
                            VALUES (?, ?, ?, ?, ?)";
                    if ($st = $conn->prepare($sql)) {
                        $st->bind_param("isssi", $course_id, $title, $file_type, $file_path, $teacher_id);
                        if ($st->execute()) {
                            $_SESSION['flash_type'] = 'success';
                            $_SESSION['flash_msg']  = 'Resource uploaded successfully.';
                            header("Location: teacher_manage_course.php?course_id=".$course_id);
                            exit();
                        } else {
                            $flash = ['type'=>'error','msg'=>'Failed to save resource.'];
                        }
                        $st->close();
                    } else {
                        $flash = ['type'=>'error','msg'=>'Database error.'];
                    }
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
  <title>Upload Resource · <?php echo e($course_name); ?></title>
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
        <label class="maintext">Upload Resource</label>
        <p>Course: <?php echo e($course_name); ?></p>
      </div>
      <img class="img2" src="../Assets/Images/Std2vector.png">
    </div>

    <?php if ($flash['type']): ?>
      <div class="flash <?php echo e($flash['type']); ?>" style="margin-bottom:12px;"><?php echo e($flash['msg']); ?></div>
    <?php endif; ?>

    <div class="form-card">
      <form method="post" enctype="multipart/form-data" id="resForm">
        <input type="hidden" name="action" value="upload">
        <input type="hidden" name="csrf"   value="<?php echo e($CSRF); ?>">

        <div class="form-grid">
          <div class="full">
            <label class="label">Title *</label>
            <input class="input" type="text" name="resource_title" placeholder="e.g., Week 1 Notes" required>
          </div>

          <div class="full">
            <label class="label">Type</label>
            <select class="select" name="resource_type">
              <option value="file">Auto (based on file/link)</option>
              <option value="pdf">PDF</option>
              <option value="doc">Document</option>
              <option value="slide">Slides</option>
              <option value="image">Image</option>
              <option value="video">Video</option>
              <option value="link">Link</option>
              <option value="other">Other</option>
            </select>
          </div>

          

          <div class="full">
            <label class="label">Upload File (optional)</label>
            <input class="file" type="file" name="resource_file" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.zip,.rar,.txt,.png,.jpg,.jpeg,.gif,.mp4,.mov,.avi,.mkv,.csv">
            <div class="hint">You can either upload a file or provide a URL (or both).</div>
          </div>
        </div>

        <div class="actions">
          <button class="btn btn-secondary" type="button" onclick="history.back()">Cancel</button>
          <button   type="submit">Upload Resource</button>
        </div>
      </form>
    </div>
  </div>

  <div class="container2">
    <div class="most-picked-courses-panel">
      <div class="panel-title">Tips</div>
      <p style="color:#555; line-height:1.5;">
        • Use a clear title (e.g., “Week 2 Slides”).<br>
        • Prefer PDF for notes for consistent viewing.<br>
        • For Drive/YouTube, paste the shareable link in the URL field.
      </p>
    </div>
  </div>
</div>

</body>
</html>
