<?php
session_start();
date_default_timezone_set('Asia/Kathmandu');
include("../config/db.php");

/* ---------- Auth ---------- */
if (empty($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit();
}
$admin_id    = (int) $_SESSION['admin_id'];
$active_page = 'managecourses';

/* ---------- CSRF ---------- */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$CSRF  = $_SESSION['csrf_token'];
$flash = ['type'=>null,'msg'=>null];

/* ---------- Helpers ---------- */
function sanitize_level($s) {
    $s = trim((string)$s);
    $allowed = ['Beginner','Intermediate','Advanced'];
    return in_array($s, $allowed, true) ? $s : 'Beginner';
}
function sanitize_status($s) {
    $s = trim((string)$s);
    $allowed = ['Active','Completed'];
    return in_array($s, $allowed, true) ? $s : 'Active';
}
function upload_syllabus_or_null(string $input_name): ?string {
    if (empty($_FILES[$input_name]['name'])) return null;
    $ext = strtolower(pathinfo($_FILES[$input_name]['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['pdf','doc','docx','txt'], true)) return null;

    $dir = __DIR__ . '/../uploads/syllabus/';
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
    $fname = 'syllabus_'.time().'_'.mt_rand(1000,9999).'.'.$ext;
    if (move_uploaded_file($_FILES[$input_name]['tmp_name'], $dir.$fname)) {
        return 'uploads/syllabus/'.$fname;
    }
    return null;
}
function collect_skills_from_post(string $field): array {
    $skills = $_POST[$field] ?? [];
    if (!is_array($skills)) $skills = [];
    $skills = array_map('trim', $skills);
    $skills = array_filter($skills, fn($s)=>$s!=='');
    $skills = array_slice(array_values($skills), 0, 10);
    return $skills;
}
function store_skills(mysqli $conn, int $course_id, array $skills): void {
    $del = $conn->prepare("DELETE FROM course_skills WHERE course_id=?");
    $del->bind_param("i", $course_id);
    $del->execute();
    $del->close();

    if (empty($skills)) return;
    $ins = $conn->prepare("INSERT INTO course_skills (course_id, skill_text, skill_order) VALUES (?, ?, ?)");
    $ord = 0;
    foreach ($skills as $s) {
        $ins->bind_param("isi", $course_id, $s, $ord);
        $ins->execute();
        $ord++;
    }
    $ins->close();
}

/* ---------- Ensure schema (status + course_skills) ---------- */
$conn->query("CREATE TABLE IF NOT EXISTS course_skills (
  skill_id    INT AUTO_INCREMENT PRIMARY KEY,
  course_id   INT NOT NULL,
  skill_text  VARCHAR(100) NOT NULL,
  skill_order TINYINT UNSIGNED DEFAULT 0,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT cs_course_fk FOREIGN KEY (course_id)
    REFERENCES courses(course_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

/* Create status column if missing */
$hasStatusCol = false;
$chk = $conn->query("SHOW COLUMNS FROM courses LIKE 'status'");
if ($chk && $chk->num_rows > 0) { $hasStatusCol = true; }
if (!$hasStatusCol) {
    @ $conn->query("ALTER TABLE courses ADD COLUMN status ENUM('Active','Completed') NOT NULL DEFAULT 'Active'");
}

/* ---------- Load teachers for dropdown ---------- */
$teachers = [];
$hasTStatus = false;
$check = $conn->query("SHOW COLUMNS FROM teachers LIKE 'status'");
if ($check && $check->num_rows > 0) { $hasTStatus = true; }

if ($hasTStatus) {
    $resT = $conn->query("SELECT teacher_id,
        COALESCE(NULLIF(fullname,''), username, CONCAT('Teacher #',teacher_id)) AS name
        FROM teachers
        WHERE status = 'active'
        ORDER BY name ASC");
} else {
    $resT = $conn->query("SELECT teacher_id,
        COALESCE(NULLIF(fullname,''), username, CONCAT('Teacher #',teacher_id)) AS name
        FROM teachers
        ORDER BY name ASC");
}
if ($resT) {
    while ($row = $resT->fetch_assoc()) {
        $teachers[] = ['id'=>(int)$row['teacher_id'], 'name'=>$row['name']];
    }
}

/* ======================================================
   ADD COURSE
   ====================================================== */
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action'] ?? '') === 'add') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $flash = ['type'=>'error','msg'=>'Invalid request.'];
    } else {
        $name  = trim($_POST['course_name'] ?? '');
        $cat   = trim($_POST['category'] ?? '');
        $dur   = trim($_POST['duration'] ?? '');
        $lvl   = sanitize_level($_POST['level'] ?? 'Beginner');
        $desc  = trim($_POST['description'] ?? '');
        $stat  = sanitize_status($_POST['status'] ?? 'Active');
        $syll  = upload_syllabus_or_null('syllabus');
        $skills= collect_skills_from_post('skills');
        $assigned_teacher = (int)($_POST['assigned_teacher'] ?? 0);
        if ($assigned_teacher <= 0) { $assigned_teacher = null; }

        if ($name === '') {
            $flash = ['type'=>'error','msg'=>'Course name is required.'];
        } else {
            $sql = "INSERT INTO courses
                    (course_name, description, category, duration, level, status, created_by, assigned_teacher)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            if ($st = $conn->prepare($sql)) {
                $st->bind_param("ssssssii", $name, $desc, $cat, $dur, $lvl, $stat, $admin_id, $assigned_teacher);
                if ($st->execute()) {
                    $newCourseId = (int)$st->insert_id;

                    if ($syll) {
                        $rs = $conn->prepare("INSERT INTO resources (course_id, file_name, file_type, file_path, uploaded_by)
                                              VALUES (?, ?, 'syllabus', ?, ?)");
                        $fileName = basename($syll);
                        $rs->bind_param("issi", $newCourseId, $fileName, $syll, $admin_id);
                        $rs->execute();
                        $rs->close();
                    }

                    store_skills($conn, $newCourseId, $skills);
                    $flash = ['type'=>'success','msg'=>'Course added.'];
                } else {
                    $flash = ['type'=>'error','msg'=>'Failed to add course: '.$st->error];
                }
                $st->close();
            } else {
                $flash = ['type'=>'error','msg'=>'Database error: '.$conn->error];
            }
        }
    }
}

/* ======================================================
   EDIT COURSE
   ====================================================== */
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action'] ?? '') === 'edit') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $flash = ['type'=>'error','msg'=>'Invalid request.'];
    } else {
        $cid   = (int)($_POST['course_id'] ?? 0);
        $name  = trim($_POST['course_name'] ?? '');
        $cat   = trim($_POST['category'] ?? '');
        $dur   = trim($_POST['duration'] ?? '');
        $lvl   = sanitize_level($_POST['level'] ?? 'Beginner');
        $desc  = trim($_POST['description'] ?? '');
        $stat  = sanitize_status($_POST['status'] ?? 'Active');
        $skills= collect_skills_from_post('edit_skills');
        $assigned_teacher = (int)($_POST['edit_assigned_teacher'] ?? 0);
        if ($assigned_teacher <= 0) { $assigned_teacher = null; }

        if ($cid <= 0 || $name === '') {
            $flash = ['type'=>'error','msg'=>'Missing course id or name.'];
        } else {
            $sql = "UPDATE courses
                    SET course_name=?, description=?, category=?, duration=?, level=?, status=?, assigned_teacher=?
                    WHERE course_id=?";
            if ($st = $conn->prepare($sql)) {
                $st->bind_param("ssssssii", $name, $desc, $cat, $dur, $lvl, $stat, $assigned_teacher, $cid);
                $ok = $st->execute();
                $err = $st->error;
                $st->close();

                // If marked completed: update all enrolled students for that course
                if ($ok && $stat === 'Completed') {
                    if ($up = $conn->prepare("UPDATE student_course_status SET status='finished' WHERE course_id=?")) {
                        $up->bind_param("i", $cid);
                        $up->execute();
                        $up->close();
                    }
                }

                $syll = upload_syllabus_or_null('edit_syllabus');
                if ($syll) {
                    // safer than raw query
                    if ($d = $conn->prepare("DELETE FROM resources WHERE course_id=? AND file_type='syllabus'")) {
                        $d->bind_param("i", $cid);
                        $d->execute();
                        $d->close();
                    }
                    $rs = $conn->prepare("INSERT INTO resources (course_id, file_name, file_type, file_path, uploaded_by)
                                          VALUES (?, ?, 'syllabus', ?, ?)");
                    $fileName = basename($syll);
                    $rs->bind_param("issi", $cid, $fileName, $syll, $admin_id);
                    $rs->execute();
                    $rs->close();
                }

                store_skills($conn, $cid, $skills);
                $flash = $ok ? ['type'=>'success','msg'=>'Course updated.'] : ['type'=>'error','msg'=>'Update failed: '.$err];
            } else {
                $flash = ['type'=>'error','msg'=>'Database error: '.$conn->error];
            }
        }
    }
}

/* ======================================================
   DELETE COURSE (FIXED - handles assignment + submissions)
   ====================================================== */
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        $flash = ['type'=>'error','msg'=>'Invalid request.'];
    } else {
        $cid = (int)($_POST['course_id'] ?? 0);

        if ($cid <= 0) {
            $flash = ['type'=>'error','msg'=>'Invalid course id.'];
        } else {
            $conn->begin_transaction();

            try {
                // 1) Delete assignment submissions for assignments in this course
                if ($st = $conn->prepare("
                    DELETE s
                    FROM assignment_submission s
                    INNER JOIN assignment a ON a.assignment_id = s.assignment_id
                    WHERE a.course_id = ?
                ")) {
                    $st->bind_param("i", $cid);
                    if (!$st->execute()) throw new Exception($st->error);
                    $st->close();
                }

                // 2) Delete assignments for this course (this is what was blocking you)
                if ($st = $conn->prepare("DELETE FROM assignment WHERE course_id=?")) {
                    $st->bind_param("i", $cid);
                    if (!$st->execute()) throw new Exception($st->error);
                    $st->close();
                }

                // 3) Other dependent rows (some may already be CASCADE, but safe)
                if ($st = $conn->prepare("DELETE FROM student_course_status WHERE course_id=?")) {
                    $st->bind_param("i", $cid);
                    if (!$st->execute()) throw new Exception($st->error);
                    $st->close();
                }

                if ($st = $conn->prepare("DELETE FROM enrollments WHERE course_id=?")) {
                    $st->bind_param("i", $cid);
                    if (!$st->execute()) throw new Exception($st->error);
                    $st->close();
                }

                if ($st = $conn->prepare("DELETE FROM resources WHERE course_id=?")) {
                    $st->bind_param("i", $cid);
                    if (!$st->execute()) throw new Exception($st->error);
                    $st->close();
                }

                if ($st = $conn->prepare("DELETE FROM course_skills WHERE course_id=?")) {
                    $st->bind_param("i", $cid);
                    if (!$st->execute()) throw new Exception($st->error);
                    $st->close();
                }

                // 4) Finally delete the course
                $affected = 0;
                if ($st = $conn->prepare("DELETE FROM courses WHERE course_id=?")) {
                    $st->bind_param("i", $cid);
                    if (!$st->execute()) throw new Exception($st->error);
                    $affected = $st->affected_rows;
                    $st->close();
                } else {
                    throw new Exception($conn->error);
                }

                $conn->commit();

                $flash = ($affected > 0)
                    ? ['type'=>'success','msg'=>'Course deleted successfully.']
                    : ['type'=>'error','msg'=>'Course not found or already deleted.'];

            } catch (Exception $e) {
                $conn->rollback();
                $flash = ['type'=>'error','msg'=>'Delete failed: '.$e->getMessage()];
            }
        }
    }
}


/* ======================================================
   LIST + STATS
   ====================================================== */
$courses = [];
$res = $conn->query("
    SELECT c.course_id, c.course_name, c.description, c.category, c.duration, c.level, c.status, c.created_at,
           c.assigned_teacher,
           COALESCE(NULLIF(t.fullname,''), t.username, CONCAT('Teacher #', t.teacher_id)) AS teacher_name
    FROM courses c
    LEFT JOIN teachers t ON t.teacher_id = c.assigned_teacher
    ORDER BY c.created_at DESC
");
if ($res) {
    while ($row = $res->fetch_assoc()) { $courses[] = $row; }
}

/* Fetch skills grouped by course */
$skills_map = [];
$sr = $conn->query("SELECT course_id, skill_text FROM course_skills ORDER BY skill_order ASC, skill_id ASC");
if ($sr) {
    while ($r = $sr->fetch_assoc()) {
        $skills_map[(int)$r['course_id']][] = $r['skill_text'];
    }
}

$course_stats = [
    'total_courses'  => (int)($conn->query("SELECT COUNT(*) c FROM courses")->fetch_row()[0] ?? 0),
    'active_courses' => (int)($conn->query("SELECT COUNT(*) c FROM courses WHERE status='Active'")->fetch_row()[0] ?? 0),
];
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Manage Courses</title>
  <link rel="stylesheet" href="../Assets/CSS/style.css">
  <link rel="stylesheet" href="../Assets/CSS/managecourses.css">
  <style>
    .status-pill{display:inline-block;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:600}
    .status-pill.active{background:#e8f5e9;color:#1b5e20;border:1px solid #c8e6c9}
    .status-pill.completed{background:#eceff1;color:#37474f;border:1px solid #cfd8dc}
  </style>
</head>
<body>
<?php include("../components/sidebar.php"); ?>
<?php include("../components/admintop.php"); ?>

<div class="layout">
  <div class="container1">
    <div class="dashhead-all">
      <div style="font-family:Poppins;">
        <label class="maintext">Manage Courses</label>
      </div>
    </div>

    <?php if($flash['type']): ?>
      <div class="flash <?= $flash['type']; ?>" style="margin:10px 0;">
        <?= htmlspecialchars($flash['msg']); ?>
      </div>
    <?php endif; ?>

    <div class="containerbg">
      <table class="course-table">
        <thead>
          <tr>
            <th>S.N</th>
            <th>Courses</th>
            <th>Status</th>
            <th>Assigned Teacher</th>
            <th>Date Created</th>
            <th>Category</th>
            <th style="text-align:center;">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($courses)): ?>
            <tr><td colspan="7" style="padding:18px;">No courses yet.</td></tr>
          <?php endif; ?>
          <?php $sn=1; foreach ($courses as $c):
              $cid = (int)$c['course_id'];
              $skills = $skills_map[$cid] ?? [];
              $skills_join = implode('||', $skills);
              $teacher_id  = (int)($c['assigned_teacher'] ?? 0);
              $teacher_name= $teacher_id ? ($c['teacher_name'] ?? ('Teacher #'.$teacher_id)) : '— None —';
              $stat_class  = strtolower($c['status'] ?? 'Active');
          ?>
            <tr>
              <td><?= $sn++; ?></td>
              <td><?= htmlspecialchars($c['course_name']); ?></td>
              <td>
                <span class="status-pill <?= $stat_class === 'completed' ? 'completed' : 'active'; ?>">
                  <?= htmlspecialchars($c['status'] ?: 'Active'); ?>
                </span>
              </td>
              <td><?= htmlspecialchars($teacher_name); ?></td>
              <td><?= date('M jS, Y', strtotime($c['created_at'])); ?></td>
              <td><?= htmlspecialchars($c['category'] ?: '-'); ?></td>
              <td class="td-actions">
                <button type="button"
                  class="edit-btn-table js-edit"
                  data-id="<?= $cid; ?>"
                  data-name="<?= htmlspecialchars($c['course_name']); ?>"
                  data-cat="<?= htmlspecialchars($c['category'] ?? ''); ?>"
                  data-dur="<?= htmlspecialchars($c['duration'] ?? ''); ?>"
                  data-level="<?= htmlspecialchars($c['level'] ?? 'Beginner'); ?>"
                  data-status="<?= htmlspecialchars($c['status'] ?? 'Active'); ?>"
                  data-desc="<?= htmlspecialchars($c['description'] ?? ''); ?>"
                  data-skills="<?= htmlspecialchars($skills_join); ?>"
                  data-teacher-id="<?= $teacher_id; ?>"
                >Edit</button>

                <button type="button" class="del-btn-table js-delete" data-id="<?= $cid; ?>">Delete</button>
              </td>
            </tr>
          <?php endforeach;?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="container2">
    <div class="most-picked-courses-panel">
      <div class="panel-title" style="margin-bottom:10px">Add New Course</div>
      <button type="button" class="propose-course-button" id="openAddModal">
        <div class="propose-icon-wrapper"><span class="plus-icon">+</span></div>
        <span class="propose-text">Add Course</span>
      </button>
    </div>

    <div class="management-stats-grid">
      <div class="stat-box-small">
        <span class="stat-count-small"><?= $course_stats['total_courses']; ?></span>
        <p>Total number of courses</p>
      </div>
      <div class="stat-box-small">
        <span class="stat-count-small"><?= $course_stats['active_courses']; ?></span>
        <p>Active courses</p>
      </div>
    </div>
  </div>
</div>

<!-- ===================== Add Modal ===================== -->
<div id="addCourseModal" class="modal-overlay" style="display:none;">
  <div class="modal-card">
    <div class="modal-header">
      <h3>Add New Course</h3>
      <button type="button" class="modal-close" id="closeAddModal">×</button>
    </div>
    <form method="post" enctype="multipart/form-data" class="modal-form">
      <input type="hidden" name="action" value="add">
      <input type="hidden" name="csrf" value="<?= $CSRF; ?>">
      <div class="modal-grid">
        <div class="modal-left">
          <label class="modal-field">
            <span>Course Name *</span>
            <input class="modal-input" type="text" name="course_name" placeholder="Course Name" required>
          </label>

          <label class="modal-field">
            <span>Category</span>
            <input class="modal-input" type="text" name="category" placeholder="Category">
          </label>

          <label class="modal-field">
            <span>Duration</span>
            <input class="modal-input" type="text" name="duration" placeholder="Duration (e.g., 6 weeks)">
          </label>

          <label class="modal-field">
            <span>Level</span>
            <select class="modal-input" name="level">
              <option>Beginner</option>
              <option>Intermediate</option>
              <option>Advanced</option>
            </select>
          </label>

          <label class="modal-field">
            <span>Status</span>
            <select class="modal-input" name="status">
              <option>Active</option>
              <option>Completed</option>
            </select>
          </label>

          <label class="modal-field">
            <span>Assign Teacher</span>
            <select class="modal-input" name="assigned_teacher">
              <option value="0">— None —</option>
              <?php foreach ($teachers as $t): ?>
                <option value="<?= $t['id']; ?>"><?= htmlspecialchars($t['name']); ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        </div>

        <div class="modal-right">
          <label class="modal-field">
            <span>Course Description</span>
            <textarea class="modal-textarea" name="description" placeholder="Course Description"></textarea>
          </label>

          <label class="modal-field">
            <span>Skills students will gain (max 10)</span>
            <div id="skillsContainerAdd">
              <input type="text" name="skills[]" class="skill-input" placeholder="e.g., UI Prototyping">
              <input type="text" name="skills[]" class="skill-input" placeholder="e.g., Wireframing">
              <input type="text" name="skills[]" class="skill-input" placeholder="e.g., Collaboration in Figma">
            </div>
            <button type="button" id="addSkillBtnAdd" class="btn-skill-add">+ Add Skill</button>
            <small class="skill-hint">You can add up to 10 skills in total.</small>
          </label>

          <label class="modal-field file-input">
            <span>Add Syllabus (PDF/DOC/DOCX/TXT)</span>
            <input type="file" name="syllabus" accept=".pdf,.doc,.docx,.txt">
          </label>

          <button class="btn-primary" type="submit">Submit</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ===================== Edit Modal ===================== -->
<div id="editCourseModal" class="modal-overlay" style="display:none;">
  <div class="modal-card">
    <div class="modal-header">
      <h3>Edit Course</h3>
      <button type="button" class="modal-close" id="closeEditModal">×</button>
    </div>

    <form method="post" enctype="multipart/form-data" class="modal-form" id="editCourseForm">
      <input type="hidden" name="action" value="edit">
      <input type="hidden" name="csrf" value="<?= $CSRF; ?>">
      <input type="hidden" name="course_id" id="edit_course_id">

      <div class="modal-grid">
        <div class="modal-left">
          <label class="modal-field">
            <span>Course Name *</span>
            <input class="modal-input" type="text" name="course_name" id="edit_course_name" placeholder="Course Name" required>
          </label>

          <label class="modal-field">
            <span>Category</span>
            <input class="modal-input" type="text" name="category" id="edit_category" placeholder="Category">
          </label>

          <label class="modal-field">
            <span>Duration</span>
            <input class="modal-input" type="text" name="duration" id="edit_duration" placeholder="Duration">
          </label>

          <label class="modal-field">
            <span>Level</span>
            <select class="modal-input" name="level" id="edit_level">
              <option>Beginner</option>
              <option>Intermediate</option>
              <option>Advanced</option>
            </select>
          </label>

          <label class="modal-field">
            <span>Status</span>
            <select class="modal-input" name="status" id="edit_status">
              <option>Active</option>
              <option>Completed</option>
            </select>
          </label>

          <label class="modal-field">
            <span>Assigned Teacher</span>
            <select class="modal-input" name="edit_assigned_teacher" id="edit_assigned_teacher">
              <option value="0">— None —</option>
              <?php foreach ($teachers as $t): ?>
                <option value="<?= $t['id']; ?>"><?= htmlspecialchars($t['name']); ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        </div>

        <div class="modal-right">
          <label class="modal-field">
            <span>Course Description</span>
            <textarea class="modal-textarea" name="description" id="edit_description" placeholder="Course Description"></textarea>
          </label>

          <label class="modal-field">
            <span>Skills students will gain (max 10)</span>
            <div id="skillsContainerEdit"></div>
            <button type="button" id="addSkillBtnEdit" class="btn-skill-add">+ Add Skill</button>
            <small class="skill-hint">You can add up to 10 skills in total.</small>
          </label>

          <label class="modal-field file-input">
            <span>Replace Syllabus (optional)</span>
            <input type="file" name="edit_syllabus" accept=".pdf,.doc,.docx,.txt">
          </label>

          <div class="flex-row" style="gap:8px;">
            <button class="btn-primary" type="submit">Save Changes</button>
            <button class="btn-danger" type="button" id="deleteFromEdit">Delete</button>
          </div>
        </div>
      </div>
    </form>

    <!-- Hidden delete form -->
    <form id="deleteCourseForm" method="post" style="display:none;">
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="csrf" value="<?= $CSRF; ?>">
      <input type="hidden" name="course_id" id="delete_course_id">
    </form>
  </div>
</div>

<script>
(function(){
  // Add modal
  const addModal = document.getElementById('addCourseModal');
  document.getElementById('openAddModal')?.addEventListener('click', ()=> addModal.style.display='flex');
  document.getElementById('closeAddModal')?.addEventListener('click', ()=> addModal.style.display='none');
  addModal?.addEventListener('click', (e)=>{ if(e.target===addModal) addModal.style.display='none'; });

  // Edit modal
  const editModal = document.getElementById('editCourseModal');
  document.getElementById('closeEditModal')?.addEventListener('click', ()=> editModal.style.display='none');
  editModal?.addEventListener('click', (e)=>{ if(e.target===editModal) editModal.style.display='none'; });

  // Skills helper
  function setupSkills(containerId, buttonId, inputName){
    const maxSkills = 10;
    const container = document.getElementById(containerId);
    const addBtn    = document.getElementById(buttonId);
    if (!container || !addBtn) return;

    function countInputs(){
      return container.querySelectorAll('input[name="'+inputName+'"]').length;
    }
    function addOne(value=''){
      const cnt = countInputs();
      if (cnt >= maxSkills) { alert("You can add up to 10 skills only."); return; }
      const input = document.createElement('input');
      input.type = 'text';
      input.name = inputName;
      input.className = 'skill-input';
      input.placeholder = 'Skill ' + (cnt + 1);
      if (value) input.value = value;
      container.appendChild(input);
    }
    addBtn.addEventListener('click', ()=> addOne());
  }

  setupSkills('skillsContainerAdd', 'addSkillBtnAdd', 'skills[]');
  setupSkills('skillsContainerEdit', 'addSkillBtnEdit', 'edit_skills[]');

  function openEdit(btn){
    document.getElementById('edit_course_id').value   = btn.dataset.id;
    document.getElementById('edit_course_name').value = btn.dataset.name || '';
    document.getElementById('edit_category').value    = btn.dataset.cat  || '';
    document.getElementById('edit_duration').value    = btn.dataset.dur  || '';
    document.getElementById('edit_level').value       = btn.dataset.level|| 'Beginner';
    document.getElementById('edit_description').value = btn.dataset.desc || '';
    document.getElementById('delete_course_id').value = btn.dataset.id;

    // status + teacher
    const s = document.getElementById('edit_status');
    if (s) s.value = (btn.dataset.status || 'Active');

    const sel = document.getElementById('edit_assigned_teacher');
    if (sel) {
      const tid = parseInt(btn.dataset.teacherId || '0', 10);
      sel.value = isNaN(tid) ? '0' : String(tid);
    }

    // skills
    const wrap = document.getElementById('skillsContainerEdit');
    wrap.innerHTML = '';
    const joined = btn.dataset.skills || '';
    const arr = joined ? joined.split('||') : [];
    if (arr.length){
      arr.forEach(sv => {
        const inp = document.createElement('input');
        inp.type='text';
        inp.name='edit_skills[]';
        inp.className='skill-input';
        inp.value = sv;
        wrap.appendChild(inp);
      });
    } else {
      const inp = document.createElement('input');
      inp.type='text';
      inp.name='edit_skills[]';
      inp.className='skill-input';
      inp.placeholder='Skill 1';
      wrap.appendChild(inp);
    }

    editModal.style.display='flex';
  }

  document.querySelectorAll('.js-edit').forEach(b=>{
    b.addEventListener('click', ()=> openEdit(b));
  });

  const delForm  = document.getElementById('deleteCourseForm');

  // Delete from edit modal
  document.getElementById('deleteFromEdit')?.addEventListener('click', ()=>{
    if (confirm('Are you sure you want to permanently delete this course?')) delForm.submit();
  });

  // Delete from table
  document.querySelectorAll('.js-delete').forEach(b=>{
    b.addEventListener('click', ()=>{
      if (confirm('Delete this course? This cannot be undone.')) {
        document.getElementById('delete_course_id').value = b.dataset.id;
        delForm.submit();
      }
    });
  });
})();
</script>
</body>
</html>
