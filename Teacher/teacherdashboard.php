<?php
session_start();
date_default_timezone_set('Asia/Kathmandu');
include("../config/db.php");

// Redirect if not logged in as teacher
if (empty($_SESSION['teacher_id'])) {
    header("Location: ../login.php");
    exit();
}

$teacher_id = (int) $_SESSION['teacher_id'];

/* ---------- CSRF (for AJAX) ---------- */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$CSRF = $_SESSION['csrf_token'];

/* ---------- AJAX: Toggle / Add / Delete ToDo ---------- */
if (isset($_POST['ajax']) && $_POST['ajax'] === 'todo') {
    header('Content-Type: application/json; charset=utf-8');

    // Basic CSRF check
    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        echo json_encode(['ok'=>false,'msg'=>'Invalid token']);
        exit;
    }

    $op = $_POST['op'] ?? '';

    if ($op === 'toggle') {
        $todo_id = (int)($_POST['todo_id'] ?? 0);
        $is_done = (int)($_POST['is_done'] ?? 0);
        if ($todo_id <= 0) {
            echo json_encode(['ok'=>false,'msg'=>'Invalid todo id']);
            exit;
        }

        $ok = false;
        if ($st = $conn->prepare("UPDATE todos SET is_done=? WHERE todo_id=? AND owner_type='teacher' AND owner_id=?")) {
            $st->bind_param('iii', $is_done, $todo_id, $teacher_id);
            $ok = $st->execute();
            $st->close();
        }

        // Return updated counts
        $total = 0; $done = 0;
        if ($q = $conn->prepare("SELECT COUNT(*), COALESCE(SUM(is_done),0) FROM todos WHERE owner_type='teacher' AND owner_id=?")) {
            $q->bind_param('i', $teacher_id);
            $q->execute();
            $q->bind_result($total, $done);
            $q->fetch();
            $q->close();
        }
        echo json_encode(['ok'=>$ok,'total'=>(int)$total,'done'=>(int)$done]);
        exit;
    }

    if ($op === 'add') {
        $title = trim($_POST['title'] ?? '');
        if ($title === '') {
            echo json_encode(['ok'=>false,'msg'=>'Title required']);
            exit;
        }

        $posMax = 0;
        if ($rs = $conn->prepare("SELECT IFNULL(MAX(position),0) FROM todos WHERE owner_type='teacher' AND owner_id=?")) {
            $rs->bind_param('i', $teacher_id);
            $rs->execute();
            $rs->bind_result($posMax);
            $rs->fetch();
            $rs->close();
        }
        $pos = ((int)$posMax) + 1;

        $ok = false; $newId = 0;
        if ($st = $conn->prepare("INSERT INTO todos (owner_type, owner_id, title, is_done, position) VALUES ('teacher', ?, ?, 0, ? )")) {
            $st->bind_param('isi', $teacher_id, $title, $pos);
            $ok = $st->execute();
            $newId = (int)$st->insert_id;
            $st->close();
        }

        echo json_encode(['ok'=>$ok,'todo'=>['todo_id'=>$newId,'title'=>$title,'is_done'=>0]]);
        exit;
    }

    if ($op === 'delete') {
        $todo_id = (int)($_POST['todo_id'] ?? 0);
        if ($todo_id <= 0) {
            echo json_encode(['ok'=>false,'msg'=>'Invalid todo id']);
            exit;
        }
        $ok = false;
        if ($st = $conn->prepare("DELETE FROM todos WHERE todo_id=? AND owner_type='teacher' AND owner_id=?")) {
            $st->bind_param('ii', $todo_id, $teacher_id);
            $ok = $st->execute();
            $st->close();
        }
        echo json_encode(['ok'=>$ok]);
        exit;
    }

    echo json_encode(['ok'=>false,'msg'=>'Unknown operation']);
    exit;
}

/* ---------- Helper ---------- */
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ------------------ Teacher identity ------------------ */
$name = "Teacher";
$username = "@teacher";

if ($stmt = $conn->prepare("SELECT fullname, username FROM teachers WHERE teacher_id = ?")) {
    $stmt->bind_param("i", $teacher_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $fn = trim((string)$row['fullname']);
        $un = trim((string)$row['username']);
        $name     = $fn !== "" ? $fn : ($un !== "" ? $un : "Teacher");
        $username = '@' . ($un !== "" ? $un : "teacher");
    }
    $stmt->close();
}

/* ------------------ Stats ------------------ */

/* Courses assigned */
$assigned_courses = 0;
if ($st = $conn->prepare("SELECT COUNT(*) FROM courses WHERE assigned_teacher = ?")) {
    $st->bind_param("i", $teacher_id);
    $st->execute();
    $st->bind_result($assigned_courses);
    $st->fetch();
    $st->close();
}

/* Application pending */
$application_pending = 0;
if ($st = $conn->prepare("SELECT COUNT(*) FROM course_proposals WHERE teacher_id = ? AND status = 'Pending'")) {
    $st->bind_param("i", $teacher_id);
    $st->execute();
    $st->bind_result($application_pending);
    $st->fetch();
    $st->close();
}

/* Enrolled students in this teacher's courses */
$tch_enrolled_students = 0;
if ($st = $conn->prepare("
    SELECT COUNT(*)
    FROM student_course_status scs
    JOIN courses co ON co.course_id = scs.course_id
    WHERE co.assigned_teacher = ?
")) {
    $st->bind_param("i", $teacher_id);
    $st->execute();
    $st->bind_result($tch_enrolled_students);
    $st->fetch();
    $st->close();
}

/* ✅ Recent enrollments (latest 3) */
$recent_enrollments = [];
if ($st = $conn->prepare("
    SELECT 
        s.fullname AS student_name,
        co.course_name AS course_name,
        scs.join_date
    FROM student_course_status scs
    JOIN students s ON s.student_id = scs.student_id
    JOIN courses co ON co.course_id = scs.course_id
    WHERE co.assigned_teacher = ?
    ORDER BY scs.join_date DESC
    LIMIT 3
")) {
    $st->bind_param("i", $teacher_id);
    $st->execute();
    $rs = $st->get_result();
    while ($row = $rs->fetch_assoc()) {
        $recent_enrollments[] = $row;
    }
    $st->close();
}

/* ------------------ Teaching assignments grid (top 4) ------------------ */
$courses = [];
$sql = "
    SELECT 
        c.course_id,
        c.course_name AS title,
        COALESCE(enr.enrolled_cnt, 0) AS enrolled
    FROM courses c
    LEFT JOIN (
        SELECT course_id, COUNT(*) AS enrolled_cnt
        FROM student_course_status
        GROUP BY course_id
    ) enr ON enr.course_id = c.course_id
    WHERE c.assigned_teacher = ?
    ORDER BY c.created_at DESC
    LIMIT 4
";

if ($st = $conn->prepare($sql)) {
    $st->bind_param("i", $teacher_id);
    $st->execute();
    $rs = $st->get_result();
    while ($row = $rs->fetch_assoc()) {
        $courses[] = [
            "course_id" => (int)$row["course_id"],
            "title"     => $row["title"],
            "enrolled"  => (int)$row["enrolled"],
        ];
    }
    $st->close();
}

/* ------------------ To-do (dynamic) ------------------ */
$todos = [];
if ($st = $conn->prepare("SELECT todo_id, title, is_done
                          FROM todos
                          WHERE owner_type='teacher' AND owner_id=?
                          ORDER BY position ASC, created_at DESC
                          LIMIT 200")) {
    $st->bind_param("i", $teacher_id);
    $st->execute();
    $rs = $st->get_result();
    while ($row = $rs->fetch_assoc()) {
        $todos[] = [
            'id' => (int)$row['todo_id'],
            'title' => $row['title'],
            'is_done' => (int)$row['is_done'],
        ];
    }
    $st->close();
}
$total_todos = count($todos);
$done_todos  = 0;
foreach ($todos as $t) { if ($t['is_done']) $done_todos++; }

$active_page = 'home';
?>
<html>
    <head>
        <title>Teacher Dashboard</title>
        <link rel="stylesheet" href="../Assets/CSS/style.css">
        <style>
            /* Minimal ToDo UI (same vibe as admin) */
            .todo-list { margin-top:8px; }
            .todo-row { display:flex; align-items:center; gap:10px; padding:6px 0; }
            .todo-row label { flex:1; cursor:pointer; }
            .todo-del { border:none; background:transparent; font-size:16px; cursor:pointer; color:#999; }
            .todo-del:hover { color:#e53935; }
            .todo-add { display:flex; gap:8px; margin-top:10px; }
            .todo-add input { flex:1; padding:8px; border:1px solid #ddd; border-radius:8px; }
            .todo-add button { padding:8px 12px; border-radius:8px; }
            .completed { margin-top:6px; color:#333333; font-weight:600; }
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
                    <div style="font-family: Poppins;">
                        <label class="maintext">Welcome back, <?php echo h(explode(' ', $name)[0]); ?></label>
                        <p>You’re currently assigned to <?php echo (int)$assigned_courses; ?> courses.<br>Keep guiding learners to success!</p>
                    </div>
                    <img class="img1" src="../Assets/Images/Stdvector.png" alt="illustration">
                </div>

                <div class="stats">
                    <div class="stat-box">
                        <h3>Courses Assigned</h3>
                        <div class="stat-sides">
                            <label class="maintext" style="color:#333333;"><?php echo (int)$assigned_courses; ?></label>
                            <img src="../Assets/Images/enrolled.png" width="50" height="50" alt="">
                        </div>
                    </div>
                    <div class="stat-box">
                        <h3>Application Pending</h3>
                        <div class="stat-sides">
                            <label class="maintext" style="color:#333333;"><?php echo (int)$application_pending; ?></label>
                            <img src="../Assets/Images/completed.png" width="50" height="50" alt="">
                        </div>
                    </div>
                    <div class="stat-box">
                        <h3>Enrolled Courses</h3>
                        <div class="stat-sides">
                            <label class="maintext" style="color:#333333;"><?php echo (int)$tch_enrolled_students; ?></label>
                            <img src="../Assets/Images/enrolled.png" width="50" height="50" alt="">
                        </div>
                    </div>
                </div>

                <div class="content">
                    <div class="courses">
                        <div class="section-header">
                            <h3>My Teaching Assignments</h3>
                            <a href="mycourse.php">View more</a>
                        </div>
                        <div class="course-grid">
                            <?php if (!empty($courses)): ?>
                                <?php foreach ($courses as $c): ?>
                                    <div class="course-card">
                                        <div class="card-gap">
                                            <img src="../Assets/Images/dummy.png" width="225px" height="auto" alt="Course">
                                            <label><b><?php echo h($c["title"]); ?></b></label>
                                            <p style="font-size:12px; margin-top:0px"><?php echo (int)$c["enrolled"]; ?> enrolled</p>
                                        </div>
                                        <a href="teacher_manage_course.php?course_id=<?php echo (int)$c['course_id']; ?>"
   class="btn-primary"
   style="display:inline-block; text-align:center; width:100%; color:#fff; padding:10px 12px; border-radius:10px; text-decoration:none;">
   Continue Teaching
</a>

                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p style="color:#666; font-size:14px; padding:8px 0;">No teaching assignments yet.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="container2">
                <div class="quick-actions">
                    <div class="content" style="margin-top:10px;">
      
                            <div class="section-header">
                                <h3>Recent Enrollments</h3>
                                <a href="Students.php">View more</a>
                            </div>

                                <table class="table" style="width:100%; border-collapse:collapse;">
                                    <thead>
                                        <tr>
                                            <th style="text-align:left; padding:10px; border-bottom:1px solid #eee;">Student Name</th>
                                            <th style="text-align:left; padding:10px; border-bottom:1px solid #eee;">Course</th>
                                            <th style="text-align:left; padding:10px; border-bottom:1px solid #eee;">Join Date</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!empty($recent_enrollments)): ?>
                                            <?php foreach ($recent_enrollments as $en): ?>
                                                <tr>
                                                    <td style="padding:10px; border-bottom:1px solid #f3f3f3;"><?php echo h($en['student_name']); ?></td>
                                                    <td style="padding:10px; border-bottom:1px solid #f3f3f3;"><?php echo h($en['course_name']); ?></td>
                                                    <td style="padding:10px; border-bottom:1px solid #f3f3f3;"><?php echo date('d M Y', strtotime($en['join_date'])); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="3" style="padding:12px; text-align:center; color:#666;">No enrollments yet.</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
       
     
                    </div>
                </div>

                <div class="todo" style="margin-top:15px;">
                    <h3>To do list:</h3>
                    <div class="todo-list" id="todoList">
                        <?php if ($total_todos === 0): ?>
                            <div style="color:#666;">No tasks yet. Add your first one below.</div>
                        <?php else: ?>
                            <?php foreach ($todos as $t): ?>
                                <div class="todo-row" data-id="<?php echo (int)$t['id']; ?>">
                                    <input type="checkbox"
                                           class="todo-check"
                                           id="td_<?php echo (int)$t['id']; ?>"
                                           <?php echo $t['is_done'] ? 'checked' : ''; ?>>
                                    <label for="td_<?php echo (int)$t['id']; ?>"><?php echo h($t['title']); ?></label>
                                    <button class="todo-del" title="Delete">&times;</button>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="completed" id="todoSummary">
                        <?php echo (int)$done_todos; ?> Completed<?php echo $total_todos ? " of ".(int)$total_todos : ""; ?>
                    </div>

                    <div class="todo-add">
                        <input type="text" id="todoInput" placeholder="Add a new task...">
                        <button id="todoAddBtn" class="btn-primary" style="color:#fff;">Add</button>
                    </div>
                </div>
            </div>
        </div>

        <script>
        // ToDo interactivity (AJAX)
        (function(){
          const list   = document.getElementById('todoList');
          const input  = document.getElementById('todoInput');
          const addBtn = document.getElementById('todoAddBtn');
          const sumEl  = document.getElementById('todoSummary');
          const CSRF   = "<?php echo h($CSRF); ?>";

          function updateSummary(done, total){
            if (!sumEl) return;
            sumEl.textContent = `${done} Completed${total ? ' of ' + total : ''}`;
          }

          function countFromDOM(){
            const rows = list ? list.querySelectorAll('.todo-row') : [];
            const total = rows.length;
            let done = 0;
            rows.forEach(r => { if (r.querySelector('.todo-check')?.checked) done++; });
            return {done, total};
          }

          function wireRow(row){
            const chk = row.querySelector('.todo-check');
            const del = row.querySelector('.todo-del');

            if (chk) {
              chk.addEventListener('change', function(){
                const id = row.dataset.id;
                const is_done = this.checked ? 1 : 0;
                const fd = new FormData();
                fd.append('ajax','todo');
                fd.append('op','toggle');
                fd.append('todo_id', id);
                fd.append('is_done', is_done);
                fd.append('csrf', CSRF);
                fetch('', { method:'POST', body: fd })
                  .then(r=>r.json())
                  .then(j=>{
                    if (j && j.ok) updateSummary(j.done || 0, j.total || 0);
                    else {
                      alert(j?.msg || 'Failed to update task');
                      this.checked = !this.checked;
                    }
                  })
                  .catch(()=>{ alert('Network error'); this.checked = !this.checked; });
              });
            }

            if (del) {
              del.addEventListener('click', function(){
                if (!confirm('Delete this task?')) return;
                const id = row.dataset.id;
                const fd = new FormData();
                fd.append('ajax','todo');
                fd.append('op','delete');
                fd.append('todo_id', id);
                fd.append('csrf', CSRF);
                fetch('', { method:'POST', body: fd })
                  .then(r=>r.json())
                  .then(j=>{
                    if (j && j.ok) {
                      row.remove();
                      const {done,total} = countFromDOM();
                      updateSummary(done,total);
                      if (total === 0) list.innerHTML = '<div style="color:#666;">No tasks yet. Add your first one below.</div>';
                    } else alert(j?.msg || 'Failed to delete task');
                  })
                  .catch(()=> alert('Network error'));
              });
            }
          }

          // wire existing
          if (list) list.querySelectorAll('.todo-row').forEach(wireRow);

          // add
          if (addBtn) {
            addBtn.addEventListener('click', function(){
              const title = (input?.value || '').trim();
              if (!title) { input?.focus(); return; }
              const fd = new FormData();
              fd.append('ajax','todo');
              fd.append('op','add');
              fd.append('title', title);
              fd.append('csrf', CSRF);
              fetch('', { method:'POST', body: fd })
                .then(r=>r.json())
                .then(j=>{
                  if (!(j && j.ok)) { alert(j?.msg || 'Failed to add task'); return; }
                  const t = j.todo;

                  // clear placeholder if exists
                  if (list.children.length === 1 && list.children[0].tagName === 'DIV' && list.children[0].style?.color) {
                    list.innerHTML = '';
                  }

                  const row = document.createElement('div');
                  row.className = 'todo-row';
                  row.dataset.id = t.todo_id;
                  row.innerHTML = `
                    <input type="checkbox" class="todo-check" id="td_${t.todo_id}">
                    <label for="td_${t.todo_id}">${String(t.title).replace(/</g,'&lt;')}</label>
                    <button class="todo-del" title="Delete">&times;</button>
                  `;
                  list.appendChild(row);
                  wireRow(row);

                  const {done,total} = countFromDOM();
                  updateSummary(done,total);
                  input.value = '';
                  input.focus();
                })
                .catch(()=> alert('Network error'));
            });
          }
        })();
        </script>
    </body>
</html>
