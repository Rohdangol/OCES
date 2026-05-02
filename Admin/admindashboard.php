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
$active_page = 'home';

/* ---------- CSRF ---------- */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$CSRF = $_SESSION['csrf_token'];

/* ---------- AJAX: Toggle / Add / Delete ToDo ---------- */
if (isset($_POST['ajax']) && $_POST['ajax'] === 'todo') {
    header('Content-Type: application/json; charset=utf-8');

    if (!hash_equals($CSRF, $_POST['csrf'] ?? '')) {
        echo json_encode(['ok'=>false,'msg'=>'Invalid token']);
        exit;
    }

    $op = $_POST['op'] ?? '';
    if ($op === 'toggle') {
        $todo_id = (int)($_POST['todo_id'] ?? 0);
        $is_done = (int)($_POST['is_done'] ?? 0);

        if ($todo_id > 0) {
            $st = $conn->prepare("UPDATE todos SET is_done=? WHERE todo_id=? AND owner_type='admin' AND owner_id=?");
            $st->bind_param("iii", $is_done, $todo_id, $admin_id);
            $ok = $st->execute();
            $st->close();

            $total = $done = 0;
            if ($q = $conn->prepare("SELECT COUNT(*), SUM(is_done) FROM todos WHERE owner_type='admin' AND owner_id=?")) {
                $q->bind_param("i", $admin_id);
                $q->execute();
                $q->bind_result($total, $doneRaw);
                $q->fetch();
                $q->close();
                $done = (int)$doneRaw;
            }

            echo json_encode(['ok'=>$ok, 'total'=>$total, 'done'=>$done]);
            exit;
        }

        echo json_encode(['ok'=>false, 'msg'=>'Invalid todo id']);
        exit;

    } elseif ($op === 'add') {
        $title = trim($_POST['title'] ?? '');
        if ($title === '') {
            echo json_encode(['ok'=>false, 'msg'=>'Title required']);
            exit;
        }

        $pos = 0;
        $rs = $conn->prepare("SELECT IFNULL(MAX(position),0) FROM todos WHERE owner_type='admin' AND owner_id=?");
        $rs->bind_param("i", $admin_id);
        $rs->execute();
        $rs->bind_result($posMax);
        $rs->fetch();
        $rs->close();
        $pos = ((int)$posMax) + 1;

        $st = $conn->prepare("INSERT INTO todos (owner_type, owner_id, title, is_done, position) VALUES ('admin', ?, ?, 0, ?)");
        $st->bind_param("isi", $admin_id, $title, $pos);
        $ok = $st->execute();
        $newId = $st->insert_id;
        $st->close();

        echo json_encode([
            'ok'=>$ok,
            'todo'=>[
                'todo_id'=>$newId,
                'title'=>$title,
                'is_done'=>0
            ]
        ]);
        exit;

    } elseif ($op === 'delete') {
        $todo_id = (int)($_POST['todo_id'] ?? 0);
        if ($todo_id > 0) {
            $st = $conn->prepare("DELETE FROM todos WHERE todo_id=? AND owner_type='admin' AND owner_id=?");
            $st->bind_param("ii", $todo_id, $admin_id);
            $ok = $st->execute();
            $st->close();
            echo json_encode(['ok'=>$ok]);
            exit;
        }

        echo json_encode(['ok'=>false, 'msg'=>'Invalid todo id']);
        exit;
    }

    echo json_encode(['ok'=>false, 'msg'=>'Unknown operation']);
    exit;
}

/* ---------- Admin display name ---------- */
$admin_name = "Boss";
if ($stmt = $conn->prepare("SELECT username FROM admin WHERE admin_id = ?")) {
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $u = trim($row['username'] ?? '');
        if ($u !== '') $admin_name = $u;
    }
    $stmt->close();
}

/* ---------- Stats ---------- */
$total_students = $total_teachers = $total_courses = 0;

if ($stmt = $conn->prepare("SELECT COUNT(*) FROM students")) {
    $stmt->execute();
    $stmt->bind_result($total_students);
    $stmt->fetch();
    $stmt->close();
}
if ($stmt = $conn->prepare("SELECT COUNT(*) FROM teachers")) {
    $stmt->execute();
    $stmt->bind_result($total_teachers);
    $stmt->fetch();
    $stmt->close();
}
if ($stmt = $conn->prepare("SELECT COUNT(*) FROM courses")) {
    $stmt->execute();
    $stmt->bind_result($total_courses);
    $stmt->fetch();
    $stmt->close();
}

/* ---------- System Updates: Build ALL updates once ---------- */
$all_updates = [];

/* Proposals */
$sqlProposals = "
    SELECT 
      cp.submitted_date AS ts,
      CONCAT(
        'Teacher \"',
        COALESCE(NULLIF(t.fullname,''), t.username, 'Teacher'),
        '\" proposed a new course \"',
        cp.course_name,
        '\".'
      ) AS message
    FROM course_proposals cp
    LEFT JOIN teachers t ON t.teacher_id = cp.teacher_id
";
$res1 = $conn->query($sqlProposals);
if ($res1) {
    while ($r = $res1->fetch_assoc()) {
        $all_updates[] = ['ts' => strtotime($r['ts'] ?? '') ?: 0, 'msg'=> $r['message'] ?? ''];
    }
}

/* Enrollments */
$sqlEnroll = "
    SELECT 
      e.enrollment_date AS ts,
      CONCAT(
        'Student \"',
        COALESCE(NULLIF(s.fullname,''), s.username, 'Student'),
        '\" enrolled in Course \"',
        c.course_name,
        '\".'
      ) AS message
    FROM enrollments e
    JOIN students s ON s.student_id = e.student_id
    JOIN courses  c ON c.course_id = e.course_id
";
$res2 = $conn->query($sqlEnroll);
if ($res2) {
    while ($r = $res2->fetch_assoc()) {
        $all_updates[] = ['ts' => strtotime($r['ts'] ?? '') ?: 0, 'msg'=> $r['message'] ?? ''];
    }
}

/* Certificates (if table/columns exist; ignore if fails) */
$sqlCerts = "
    SELECT 
      cert.issued_date AS ts,
      CONCAT(
        'Certificate issued for \"',
        c.course_name,
        '\" to \"',
        COALESCE(NULLIF(s.fullname,''), s.username, 'Student'),
        '\".'
      ) AS message
    FROM certificates cert
    JOIN students s ON s.student_id = cert.student_id
    JOIN courses  c ON c.course_id = cert.course_id
";
$res3 = $conn->query($sqlCerts);
if ($res3) {
    while ($r = $res3->fetch_assoc()) {
        $all_updates[] = ['ts' => strtotime($r['ts'] ?? '') ?: 0, 'msg'=> $r['message'] ?? ''];
    }
}

/* Sort newest first */
usort($all_updates, function($a,$b){ return $b['ts'] <=> $a['ts']; });

/* Show only 3 on card */
$updates = array_slice($all_updates, 0, 3);

function fmt_time($ts) { return date('g:ia', $ts); }
function fmt_date($ts) { return date('F jS, Y', $ts); }

/* ---------- ToDo: fetch list + counts ---------- */
$todos = [];
if ($st = $conn->prepare("SELECT todo_id, title, is_done
                          FROM todos
                          WHERE owner_type='admin' AND owner_id=?
                          ORDER BY position ASC, created_at DESC
                          LIMIT 200")) {
    $st->bind_param("i", $admin_id);
    $st->execute();
    $r = $st->get_result();
    while ($row = $r->fetch_assoc()) {
        $todos[] = [
            'id'     => (int)$row['todo_id'],
            'title'  => $row['title'],
            'is_done'=> (int)$row['is_done']
        ];
    }
    $st->close();
}
$total_todos = count($todos);
$done_todos  = 0;
foreach ($todos as $t) if ($t['is_done']) $done_todos++;
?>
<!doctype html>
<html>
<head>
    <title>Admin Dashboard</title>
    <link rel="stylesheet" href="../Assets/CSS/style.css">

</head>
<body>
    <?php
      include("../components/sidebar.php");
      include("../components/admintop.php");
    ?>

    <div class="layout">
        <div class="container1">
            <div class="dashhead">
                <div style="font-family: Poppins;">
                    <label class="maintext">Welcome back, <?php echo htmlspecialchars($admin_name); ?></label>
                    <p>Here’s an overview of system activity. Manage courses, approve teachers, and keep everything running smoothly!</p>
                </div>
                <img class="img1" src="../Assets/Images/Stdvector.png" alt="illustration">
            </div>

            <div class="stats">
                <div class="stat-box">
                    <h3>Total Registered Students</h3>
                    <div class="stat-sides">
                        <label class="maintext" style="color:#333333;"><?php echo (int)$total_students; ?></label>
                        <img src="../Assets/Images/enrolled.png" width="50" height="50" alt="">
                    </div>
                </div>
                <div class="stat-box">
                    <h3>Total Teachers</h3>
                    <div class="stat-sides">
                        <label class="maintext" style="color:#333333;"><?php echo (int)$total_teachers; ?></label>
                        <img src="../Assets/Images/completed.png" width="50" height="50" alt="">
                    </div>
                </div>
                <div class="stat-box">
                    <h3>Total Courses</h3>
                    <div class="stat-sides">
                        <label class="maintext" style="color:#333333;"><?php echo (int)$total_courses; ?></label>
                        <img src="../Assets/Images/certiearned.png" width="50" height="50" alt="">
                    </div>
                </div>
            </div>

            <div class="system-updates-card">
                <div class="section-header">
                    <h3>System Updates</h3>
                    <button type="button" id="viewMoreUpdates" class="view-more-btn">View more</button>
                </div>

                <div class="updates-list">
                    <?php if (!empty($updates)): ?>
                        <?php foreach ($updates as $u): ?>
                            <div class="update-item">
                                <div class="update-text"><?php echo htmlspecialchars($u['msg']); ?></div>
                                <div class="update-time"><?php echo fmt_time((int)$u['ts']); ?> · <?php echo fmt_date((int)$u['ts']); ?></div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="update-item">
                            <div class="update-text" style="color:#666;">No recent activity.</div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="container2">
            <!-- DYNAMIC TODO -->
            <div class="todo" style="margin-top:15px;">
                <h3>To do list:</h3>

                <div class="todo-list" id="todoList">
                    <?php if ($total_todos === 0): ?>
                        <div style="color:#666;">No tasks yet. Add your first one below.</div>
                    <?php else: ?>
                        <?php foreach ($todos as $t): ?>
                            <div class="todo-row" data-id="<?php echo $t['id']; ?>">
                              <input type="checkbox"
                                     class="todo-check"
                                     id="td_<?php echo $t['id']; ?>"
                                     <?php echo $t['is_done'] ? 'checked' : ''; ?>>
                              <label for="td_<?php echo $t['id']; ?>">
                                <?php echo htmlspecialchars($t['title']); ?>
                              </label>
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

    <!-- View More Modal -->
    <div id="updatesModal" class="modal-overlay">
      <div class="modal-card large">
        <div class="modal-header">
          <h3>All System Updates</h3>
          <button type="button" class="modal-close" id="closeUpdatesModal" aria-label="Close">×</button>
        </div>

        <div class="modal-scroll">
          <?php if (!empty($all_updates)): ?>
              <?php foreach ($all_updates as $u): ?>
                  <div class="update-item">
                      <div class="update-text"><?php echo htmlspecialchars($u['msg']); ?></div>
                      <div class="update-time"><?php echo fmt_time((int)$u['ts']); ?> · <?php echo fmt_date((int)$u['ts']); ?></div>
                  </div>
              <?php endforeach; ?>
          <?php else: ?>
              <p style="color:#666;">No updates found.</p>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <script>
    // Updates modal (reliable)
    (function () {
      const openBtn  = document.getElementById('viewMoreUpdates');
      const closeBtn = document.getElementById('closeUpdatesModal');
      const overlay  = document.getElementById('updatesModal');

      if (!openBtn || !closeBtn || !overlay) return;

      function openModal(e){
        e.preventDefault();
        overlay.style.display = 'flex';
        document.body.style.overflow = 'hidden';
      }
      function closeModal(){
        overlay.style.display = 'none';
        document.body.style.overflow = '';
      }

      openBtn.addEventListener('click', openModal);
      closeBtn.addEventListener('click', closeModal);

      overlay.addEventListener('click', (e) => {
        if (e.target === overlay) closeModal();
      });

      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && overlay.style.display === 'flex') closeModal();
      });
    })();

    // ToDo interactivity
    (function(){
      const list   = document.getElementById('todoList');
      const input  = document.getElementById('todoInput');
      const addBtn = document.getElementById('todoAddBtn');
      const sumEl  = document.getElementById('todoSummary');
      const CSRF   = "<?php echo $CSRF; ?>";

      function updateSummary(done, total){
        sumEl.textContent = `${done} Completed${total ? ' of '+total : ''}`;
      }

      function wireRowEvents(row){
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
                if (j && j.ok) {
                  updateSummary(j.done || 0, j.total || 0);
                } else {
                  alert(j.msg || 'Failed to update task');
                  this.checked = !this.checked;
                }
              })
              .catch(()=> { alert('Network error'); this.checked = !this.checked; });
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
                  const rows = list.querySelectorAll('.todo-row');
                  const total = rows.length;
                  let done = 0;
                  rows.forEach(x=> { if (x.querySelector('.todo-check')?.checked) done++; });
                  updateSummary(done, total);
                  if (total === 0) {
                    list.innerHTML = '<div style="color:#666;">No tasks yet. Add your first one below.</div>';
                  }
                } else {
                  alert(j.msg || 'Failed to delete task');
                }
              })
              .catch(()=> alert('Network error'));
          });
        }
      }

      // Wire existing rows
      list.querySelectorAll('.todo-row').forEach(wireRowEvents);

      // Add new task
      if (addBtn) {
        addBtn.addEventListener('click', function(){
          const title = (input.value || '').trim();
          if (!title) { input.focus(); return; }

          const fd = new FormData();
          fd.append('ajax','todo');
          fd.append('op','add');
          fd.append('title', title);
          fd.append('csrf', CSRF);

          fetch('', { method:'POST', body: fd })
            .then(r=>r.json())
            .then(j=>{
              if (j && j.ok) {
                // remove placeholder if present
                if (list.innerText.includes('No tasks yet')) list.innerHTML = '';

                const t = j.todo;
                const row = document.createElement('div');
                row.className = 'todo-row';
                row.dataset.id = t.todo_id;
                row.innerHTML = `
                  <input type="checkbox" class="todo-check" id="td_${t.todo_id}">
                  <label for="td_${t.todo_id}">${String(t.title).replace(/</g,'&lt;')}</label>
                  <button class="todo-del" title="Delete">&times;</button>
                `;
                list.appendChild(row);
                wireRowEvents(row);

                const rows = list.querySelectorAll('.todo-row');
                const total = rows.length;
                let done = 0;
                rows.forEach(x=> { if (x.querySelector('.todo-check')?.checked) done++; });
                updateSummary(done, total);

                input.value = '';
                input.focus();
              } else {
                alert(j.msg || 'Failed to add task');
              }
            })
            .catch(()=> alert('Network error'));
        });
      }
    })();
    </script>
</body>
</html>
