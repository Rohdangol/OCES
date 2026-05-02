<?php
session_start();
date_default_timezone_set('Asia/Kathmandu');
include("../config/db.php");

/* ---------- Auth ---------- */
if (empty($_SESSION['teacher_id'])) {
    header("Location: ../login.php");
    exit();
}
$teacher_id  = (int)$_SESSION['teacher_id'];
$active_page = 'browse';

/* ---------- Helpers ---------- */
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ---------- Flash (PRG-safe) ---------- */
if (!isset($_SESSION['flash'])) $_SESSION['flash'] = null;

function set_flash($type, $msg){
    $_SESSION['flash'] = ['type'=>$type, 'msg'=>$msg];
}
function consume_flash(){
    $f = $_SESSION['flash'];
    $_SESSION['flash'] = null;
    return $f ?: ['type'=>null,'msg'=>null];
}

/* ---------- CSRF ---------- */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$CSRF = $_SESSION['csrf_token'];

/* =========================================================
   Handle POST actions (PRG redirect after success/error)
   ========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* ---------- AJAX: View proposal details (modal) ---------- */
    if (isset($_POST['ajax']) && $_POST['ajax'] === 'proposal_view') {
        header('Content-Type: application/json; charset=utf-8');

        $proposal_id = (int)($_POST['proposal_id'] ?? 0);
        if ($proposal_id <= 0) {
            echo json_encode(['ok'=>false,'msg'=>'Invalid proposal id']);
            exit();
        }

        $proposal = null;
        if ($st = $conn->prepare("
            SELECT proposal_id, course_name, category, duration, level, description, skills, syllabus, status, submitted_date
            FROM course_proposals
            WHERE proposal_id = ? AND teacher_id = ?
            LIMIT 1
        ")) {
            $st->bind_param("ii", $proposal_id, $teacher_id);
            $st->execute();
            $rs = $st->get_result();
            $proposal = $rs->fetch_assoc();
            $st->close();
        }

        if (!$proposal) {
            echo json_encode(['ok'=>false,'msg'=>'Proposal not found']);
            exit();
        }

        $syllabus_url = '';
        if (!empty($proposal['syllabus'])) {
            $p = (string)$proposal['syllabus'];
            if (preg_match('#^https?://#i', $p)) {
                $syllabus_url = $p;
            } elseif (str_starts_with($p, '../') || str_starts_with($p, '/')) {
                $syllabus_url = $p;
            } else {
                $syllabus_url = '../' . ltrim($p, '/');
            }
        }

        echo json_encode([
            'ok' => true,
            'proposal' => [
                'proposal_id'    => (int)$proposal['proposal_id'],
                'course_name'    => $proposal['course_name'] ?? '',
                'category'       => $proposal['category'] ?? '',
                'duration'       => $proposal['duration'] ?? '',
                'level'          => $proposal['level'] ?? '',
                'description'    => $proposal['description'] ?? '',
                'skills'         => $proposal['skills'] ?? '',
                'status'         => $proposal['status'] ?? '',
                'submitted_date' => $proposal['submitted_date'] ?? '',
                'syllabus_url'   => $syllabus_url
            ]
        ]);
        exit();
    }

    // CSRF check for any other POST form from this page
    if (!isset($_POST['csrf']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf'])) {
        set_flash('error', 'Invalid request token. Please try again.');
        header("Location: browse.php");
        exit();
    }

    /* ---------- Propose New Course ---------- */
    if (isset($_POST['propose_course'])) {

        $course_name   = trim($_POST['course_name'] ?? '');
        $category      = trim($_POST['category'] ?? '');
        $duration      = trim($_POST['duration'] ?? '');
        $level         = trim($_POST['level'] ?? '');
        $description   = trim($_POST['description'] ?? '');
        $syllabus_path = null;

        if ($level === '') $level = 'Beginner';

        // Collect skills (max 10)
        $skills = $_POST['skills'] ?? [];
        if (!is_array($skills)) $skills = [];
        $skills = array_map('trim', $skills);
        $skills = array_filter($skills, fn($s) => $s !== '');
        $skills = array_slice($skills, 0, 10);
        $skills_str = $skills ? implode(' | ', $skills) : null;

        if ($course_name === '') {
            set_flash('error', 'Course name is required.');
            header("Location: browse.php");
            exit();
        }

        // Optional syllabus upload
        if (!empty($_FILES['syllabus']['name'])) {
            $uploadDir = __DIR__ . '/../uploads/syllabus/';
            if (!is_dir($uploadDir)) @mkdir($uploadDir, 0777, true);

            $original = basename($_FILES['syllabus']['name']);
            $ext      = strtolower(pathinfo($original, PATHINFO_EXTENSION));
            $allowed  = ['pdf','doc','docx','txt'];

            if (!in_array($ext, $allowed, true)) {
                set_flash('error', 'Syllabus must be a PDF/DOC/DOCX/TXT file.');
                header("Location: browse.php");
                exit();
            }

            $newName = 'syllabus_' . time() . '_' . mt_rand(1000,9999) . '.' . $ext;
            $dest    = $uploadDir . $newName;

            if (move_uploaded_file($_FILES['syllabus']['tmp_name'], $dest)) {
                $syllabus_path = 'uploads/syllabus/' . $newName;
            } else {
                set_flash('error', 'Failed to upload syllabus.');
                header("Location: browse.php");
                exit();
            }
        }

        $sqlIns = "
            INSERT INTO course_proposals
                (teacher_id, course_name, category, duration, level, description, skills, syllabus, status)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, 'Pending')
        ";
        if ($ins = $conn->prepare($sqlIns)) {
            $ins->bind_param(
                "isssssss",
                $teacher_id,
                $course_name,
                $category,
                $duration,
                $level,
                $description,
                $skills_str,
                $syllabus_path
            );

            if ($ins->execute()) {
                set_flash('success', 'Proposal submitted! Admin will review it shortly.');
            } else {
                set_flash('error', 'Could not save proposal. Please try again.');
            }
            $ins->close();
        } else {
            set_flash('error', 'Database error while saving proposal.');
        }

        header("Location: browse.php");
        exit();
    }

    /* ---------- Apply for existing open course ---------- */
    if (($_POST['action'] ?? '') === 'apply') {

        $course_id = (int)($_POST['course_id'] ?? 0);
        if ($course_id <= 0) {
            set_flash('error', 'Invalid course.');
            header("Location: browse.php");
            exit();
        }

        // Fetch course info to copy into proposal
        $course = null;
        $sqlC = "SELECT course_name, category, duration, level, description FROM courses WHERE course_id = ? LIMIT 1";
        if ($st = $conn->prepare($sqlC)) {
            $st->bind_param("i", $course_id);
            $st->execute();
            $resC = $st->get_result();
            $course = $resC->fetch_assoc();
            $st->close();
        }

        if (!$course) {
            set_flash('error', 'Course not found.');
            header("Location: browse.php");
            exit();
        }

        $course_name = trim($course['course_name'] ?? '');
        $category    = trim($course['category'] ?? '');
        $duration    = trim($course['duration'] ?? '');
        $level       = trim($course['level'] ?? '');
        $description = trim($course['description'] ?? '');
        if ($level === '') $level = 'Beginner';

        // Block duplicate Pending for same teacher + same course_name
        $existsPending = 0;
        if ($chk = $conn->prepare("
            SELECT COUNT(*)
            FROM course_proposals
            WHERE teacher_id = ?
              AND TRIM(course_name) = TRIM(?)
              AND status = 'Pending'
        ")) {
            $chk->bind_param("is", $teacher_id, $course_name);
            $chk->execute();
            $chk->bind_result($existsPending);
            $chk->fetch();
            $chk->close();
        }

        if ($existsPending > 0) {
            set_flash('error', 'You have already applied for this course (Pending).');
            header("Location: browse.php");
            exit();
        }

        $skills_str   = null;
        $syllabusPath = null;
        $status       = 'Pending';

        $sqlIns = "
            INSERT INTO course_proposals
                (teacher_id, course_name, category, duration, level, description, skills, syllabus, status)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";
        if ($ins = $conn->prepare($sqlIns)) {
            $ins->bind_param(
                "issssssss",
                $teacher_id,
                $course_name,
                $category,
                $duration,
                $level,
                $description,
                $skills_str,
                $syllabusPath,
                $status
            );

            if ($ins->execute()) {
                set_flash('success', 'Application sent! Admin will review it.');
            } else {
                set_flash('error', 'Could not send application. Please try again.');
            }
            $ins->close();
        } else {
            set_flash('error', 'Database error while creating application.');
        }

        header("Location: browse.php");
        exit();
    }

    set_flash('error', 'Unknown action.');
    header("Location: browse.php");
    exit();
}

/* =========================================================
   GET rendering
   ========================================================= */
$flash = consume_flash();
$q = trim($_GET['q'] ?? '');

/* ---------- Browse open courses (no assigned_teacher) ---------- */
/* FIX: app_status now orders by proposal_id DESC (latest always wins) */
$sql = "
    SELECT 
        c.course_id,
        c.course_name,
        c.category,
        IFNULL(enr.enrolled_cnt, 0) AS enrolled,
        (
            SELECT cp.status
            FROM course_proposals cp
            WHERE cp.teacher_id = ?
              AND TRIM(cp.course_name) = TRIM(c.course_name)
            ORDER BY cp.proposal_id DESC
            LIMIT 1
        ) AS app_status
    FROM courses c
    LEFT JOIN (
        SELECT course_id, COUNT(*) AS enrolled_cnt
        FROM student_course_status
        GROUP BY course_id
    ) enr ON enr.course_id = c.course_id
    WHERE (c.assigned_teacher IS NULL OR c.assigned_teacher = 0)
";

$params = [$teacher_id];
$types  = "i";

if ($q !== '') {
    $sql .= " AND (c.course_name LIKE ? OR c.category LIKE ?)";
    $like     = "%{$q}%";
    $params[] = $like;
    $params[] = $like;
    $types   .= "ss";
}
$sql .= " ORDER BY c.created_at DESC";

$browse_courses = [];
if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $pastels = ['#fce2e8','#e3f2fd','#e6ffe6','#e0f2f7','#fff3e0','#ede7f6','#f3e5f5','#e8f5e9'];
    while ($row = $res->fetch_assoc()) {
        $title = $row['course_name'] ?? '';
        $browse_courses[] = [
            'course_id'  => (int)$row['course_id'],
            'title'      => $title,
            'category'   => $row['category'],
            'instructor' => 'admin',
            'enrolled'   => (int)$row['enrolled'],
            'icon_bg'    => $pastels[array_rand($pastels)],
            'icon_text'  => strtoupper(mb_substr($title, 0, 2, 'UTF-8')),
            'app_status' => $row['app_status'], // null/Pending/Approved/Rejected
        ];
    }
    $stmt->close();
}

/* ---------- Pending proposals (right panel) ---------- */
/* FIX: order by proposal_id DESC (always correct) */
$pending_proposals = [];
$sqlPending = "
    SELECT proposal_id, course_name, status, submitted_date
    FROM course_proposals
    WHERE teacher_id = ? AND status = 'Pending'
    ORDER BY proposal_id DESC
    LIMIT 20
";
if ($st = $conn->prepare($sqlPending)) {
    $st->bind_param("i", $teacher_id);
    $st->execute();
    $rs = $st->get_result();
    while ($row = $rs->fetch_assoc()) {
        $title = $row['course_name'] ?? '';
        $pending_proposals[] = [
            'proposal_id'  => (int)$row['proposal_id'],
            'course_name'  => $title,
            'status'       => $row['status'],
            'submitted_at' => !empty($row['submitted_date']) ? date("M j, Y", strtotime($row['submitted_date'])) : '—',
            'icon_text'    => strtoupper(mb_substr($title, 0, 2, 'UTF-8')),
        ];
    }
    $st->close();
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Apply For Courses</title>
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
            <div style="font-family:Poppins;">
                <label class="maintext">Apply For Courses</label>
            </div>
        </div>

        <?php if (!empty($flash['type'])): ?>
            <div class="flash <?php echo e($flash['type']); ?>" style="margin-bottom:10px;">
                <?php echo e($flash['msg']); ?>
            </div>
        <?php endif; ?>

        <!-- Search -->
        <form method="get" style="margin-bottom:12px;">
            <div class="search-box">
                <span class="search-icon">
                    <img src="../Assets/Images/search.png" width="20" height="auto" alt="">
                </span>
                <input type="text" name="q" placeholder="Search Courses by name"
                       value="<?php echo e($q); ?>">
            </div>
        </form>

        <!-- Courses list -->
        <div class="course-list">
            <?php if (!empty($browse_courses)): ?>
                <?php foreach ($browse_courses as $course): ?>
                    <div class="course-item">
                        <div class="course-icon" style="background-color:<?php echo e($course['icon_bg']); ?>;">
                            <span class="icon-text"><?php echo e($course['icon_text']); ?></span>
                        </div>
                        <div class="course-details">
                            <h4><?php echo e($course['title']); ?></h4>
                            <p>
                                By <?php echo e($course['instructor']); ?>
                                <?php if (!empty($course['category'])): ?>
                                    · <?php echo e($course['category']); ?>
                                <?php endif; ?>
                                <?php if ($course['enrolled'] > 0): ?>
                                    · <?php echo (int)$course['enrolled']; ?> enrolled
                                <?php endif; ?>
                            </p>
                        </div>

                        <div>
                            <?php
                              $status = $course['app_status'];
                              $status = $status ? ucfirst(strtolower(trim($status))) : null; // normalize
                            ?>
                            <?php if ($status === null): ?>
                                <form method="post" style="margin:0;">
                                    <input type="hidden" name="action" value="apply">
                                    <input type="hidden" name="csrf" value="<?php echo e($CSRF); ?>">
                                    <input type="hidden" name="course_id" value="<?php echo (int)$course['course_id']; ?>">
                                    <button style="color:#fff;">Apply</button>
                                </form>
                            <?php elseif ($status === 'Pending'): ?>
                                <button style="color:#fff;opacity:.7;cursor:default;" disabled>Pending</button>
                            <?php elseif ($status === 'Approved'): ?>
                                <button style="color:#fff;opacity:.7;cursor:default;" disabled>Approved</button>
                            <?php else: ?>
                                <form method="post" style="margin:0;">
                                    <input type="hidden" name="action" value="apply">
                                    <input type="hidden" name="csrf" value="<?php echo e($CSRF); ?>">
                                    <input type="hidden" name="course_id" value="<?php echo (int)$course['course_id']; ?>">
                                    <button style="color:#fff;">Re-apply</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="color:#777;">No open courses<?php echo $q ? ' matching "'.e($q).'"' : ''; ?>.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="container2">
        <div class="most-picked-courses-panel">
            <div class="panel-title" style="margin-bottom:10px">Propose a New Course</div>
            <div class="propose-course-card">
                <button type="button" class="propose-course-button" id="openProposeModal">
                    <div class="propose-icon-wrapper"><span class="plus-icon">+</span></div>
                    <span class="propose-text">Add Course</span>
                </button>
            </div>
        </div>

        <div class="most-picked-courses-panel">
            <h3 class="panel-title">Pending Proposals</h3>
            <div class="course-list small">
                <?php if (!empty($pending_proposals)): ?>
                    <?php foreach ($pending_proposals as $pp): ?>
                        <div class="course-item">
                            <div class="course-icon" style="background-color:#A0C4FF;">
                                <span class="icon-text"><?php echo e($pp['icon_text']); ?></span>
                            </div>
                            <div class="course-details">
                                <h4><?php echo e($pp['course_name']); ?></h4>
                                <p>Status: <?php echo e($pp['status']); ?> · Submitted: <?php echo e($pp['submitted_at']); ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="color:#777;">No pending proposals.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Propose New Course Modal -->
<div id="proposeModal" class="modal-overlay" style="display:none;">
    <div class="modal-card">
        <div class="modal-header">
            <h3>Propose a New Course</h3>
            <button type="button" class="modal-close" id="closeProposeModal" aria-label="Close">×</button>
        </div>

        <form method="post" enctype="multipart/form-data" class="modal-form">
            <input type="hidden" name="propose_course" value="1">
            <input type="hidden" name="csrf" value="<?php echo e($CSRF); ?>">

            <div class="modal-grid">
                <div class="modal-left">
                    <label class="modal-field">
                        <span>Course Name *</span>
                        <input type="text" name="course_name" required placeholder="e.g., Advanced UI/UX with Figma">
                    </label>

                    <label class="modal-field">
                        <span>Category</span>
                        <input type="text" name="category" placeholder="e.g., Design, IT">
                    </label>

                    <label class="modal-field">
                        <span>Duration</span>
                        <input type="text" name="duration" placeholder="Duration (e.g., 6 weeks)">
                    </label>

                    <label class="modal-field">
                        <span>Level</span>
                        <select name="level">
                            <option value="Beginner">Beginner</option>
                            <option value="Intermediate">Intermediate</option>
                            <option value="Advanced">Advanced</option>
                        </select>
                    </label>
                </div>

                <div class="modal-right">
                    <label class="modal-field">
                        <span>Course Description</span>
                        <textarea name="description" rows="6"
                                  placeholder="Brief overview of the course content, goals, and prerequisites."></textarea>
                    </label>
                </div>
            </div>

            <div class="modal-field">
                <span>Skills students will gain (max 10)</span>
                <div id="skillsContainer">
                    <input type="text" name="skills[]" class="skill-input" placeholder="e.g., UI Prototyping">
                    <input type="text" name="skills[]" class="skill-input" placeholder="e.g., Wireframing">
                    <input type="text" name="skills[]" class="skill-input" placeholder="e.g., Collaboration in Figma">
                </div>
                <button type="button" id="addSkillBtn" class="btn-skill-add">+ Add Skill</button>
                <small class="skill-hint">You can add up to 10 skills in total.</small>
            </div>

            <label class="modal-field">
                <span>Add Syllabus (PDF/DOC/DOCX/TXT)</span>
                <input type="file" name="syllabus" accept=".pdf,.doc,.docx,.txt">
            </label>

            <div class="modal-actions">
                <button type="button" class="btn-secondary" id="cancelProposeModal">Cancel</button>
                <button type="submit" class="btn-primary">Submit Proposal</button>
            </div>
        </form>
    </div>
</div>

<script>
(function(){
  const sb = document.querySelector('.search-box input[name="q"]');
  if (!sb) return;
  let t;
  sb.addEventListener('input', ()=>{
    clearTimeout(t);
    t = setTimeout(()=> sb.form.submit(), 500);
  });
})();

(function(){
  const openBtn  = document.getElementById('openProposeModal');
  const closeBtn = document.getElementById('closeProposeModal');
  const cancelBtn= document.getElementById('cancelProposeModal');
  const overlay  = document.getElementById('proposeModal');

  function openModal(){ overlay.style.display = 'flex'; }
  function closeModal(){ overlay.style.display = 'none'; }

  if (openBtn) openBtn.addEventListener('click', openModal);
  if (closeBtn) closeBtn.addEventListener('click', closeModal);
  if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
  if (overlay) overlay.addEventListener('click', (e)=>{ if (e.target === overlay) closeModal(); });
})();

(function(){
  const maxSkills = 10;
  const container = document.getElementById('skillsContainer');
  const addBtn    = document.getElementById('addSkillBtn');
  if (!container || !addBtn) return;

  addBtn.addEventListener('click', ()=>{
    const count = container.querySelectorAll('input[name="skills[]"]').length;
    if (count >= maxSkills) {
      alert("You can add up to 10 skills only.");
      return;
    }
    const input = document.createElement('input');
    input.type = 'text';
    input.name = 'skills[]';
    input.className = 'skill-input';
    input.placeholder = 'Skill ' + (count + 1);
    container.appendChild(input);
  });
})();
</script>
</body>
</html>
