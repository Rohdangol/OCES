<?php
session_start();
date_default_timezone_set('Asia/Kathmandu');

include("../config/db.php");

// guard: must be logged in as a student
if (empty($_SESSION['student_id'])) {
    header("Location: ../login.php");
    exit();
}
$student_id = (int) $_SESSION['student_id'];

/* -------------------------------------------------
   To-do list (DB: todos table)
   owner_type = 'student', owner_id = student_id
--------------------------------------------------*/

// Handle to-do actions (toggle/add/delete) before fetching list
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['todo_action'])) {
    $action = (string)$_POST['todo_action'];

    if ($action === 'toggle' && isset($_POST['todo_id'], $_POST['is_done'])) {
        $todo_id = (int)$_POST['todo_id'];
        $is_done = (int)($_POST['is_done'] ? 1 : 0);

        if ($stmt = $conn->prepare("UPDATE todos SET is_done = ? WHERE todo_id = ? AND owner_type = 'student' AND owner_id = ?")) {
            $stmt->bind_param('iii', $is_done, $todo_id, $student_id);
            $stmt->execute();
            $stmt->close();
        }
    }

    if ($action === 'add' && isset($_POST['title'])) {
        $title = trim((string)$_POST['title']);
        if ($title !== '') {
            // next position
            $next_pos = 1;
            if ($stmt = $conn->prepare("SELECT COALESCE(MAX(position), 0) + 1 FROM todos WHERE owner_type = 'student' AND owner_id = ?")) {
                $stmt->bind_param('i', $student_id);
                $stmt->execute();
                $stmt->bind_result($next_pos);
                $stmt->fetch();
                $stmt->close();
            }

            if ($stmt = $conn->prepare("INSERT INTO todos (owner_type, owner_id, title, is_done, position) VALUES ('student', ?, ?, 0, ? )")) {
                $stmt->bind_param('isi', $student_id, $title, $next_pos);
                $stmt->execute();
                $stmt->close();
            }
        }
    }

    if ($action === 'delete' && isset($_POST['todo_id'])) {
        $todo_id = (int)$_POST['todo_id'];
        if ($stmt = $conn->prepare("DELETE FROM todos WHERE todo_id = ? AND owner_type = 'student' AND owner_id = ?")) {
            $stmt->bind_param('ii', $todo_id, $student_id);
            $stmt->execute();
            $stmt->close();
        }
    }

    // PRG pattern (prevents form re-submit on refresh)
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

/* ---------- Helper: safe html ---------- */
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ---------- Student profile ---------- */
$name = 'Student';
$username = '@student';

if ($stmt = $conn->prepare("SELECT fullname, username FROM students WHERE student_id = ? LIMIT 1")) {
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $rawFullname = trim((string)$row['fullname']);
        $rawUsername = trim((string)$row['username']);
        $name        = $rawFullname !== '' ? $rawFullname : 'Student';
        $username    = '@' . ($rawUsername !== '' ? $rawUsername : 'student');
    }
    $stmt->close();
}

/* ---------- Time strings (you can show if needed) ---------- */
$time = date('g:ia');
$date = date('F jS, Y');

/* ---------- Stats (NOW USING student_course_status) ---------- */

// Total enrolled courses
$total_courses = 0;
if ($stmt = $conn->prepare("SELECT COUNT(*) FROM student_course_status WHERE student_id = ?")) {
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $stmt->bind_result($total_courses);
    $stmt->fetch();
    $stmt->close();
}

// Courses completed (status = 'finished')
$courses_completed = 0;
if ($stmt = $conn->prepare("SELECT COUNT(*) FROM student_course_status WHERE student_id = ? AND status = 'finished'")) {
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $stmt->bind_result($courses_completed);
    $stmt->fetch();
    $stmt->close();
}

// Certificates (same as before)
$certificates_earned = 0;
if ($stmt = $conn->prepare("SELECT COUNT(*) FROM certificates WHERE student_id = ?")) {
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $stmt->bind_result($certificates_earned);
    $stmt->fetch();
    $stmt->close();
}

/* ---------- Enrolled courses (limit 4, USING student_course_status) ---------- */
$courses = [];
$sql = "
    SELECT 
        c.course_id,
        c.course_name AS title,
        COALESCE(NULLIF(t.fullname, ''), NULLIF(t.username, ''), 'Unknown') AS instructor,
        scs.join_date
    FROM student_course_status scs
    JOIN courses c ON c.course_id = scs.course_id
    LEFT JOIN teachers t ON t.teacher_id = c.assigned_teacher
    WHERE scs.student_id = ?
    ORDER BY scs.join_date DESC
    LIMIT 4
";
if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $courses[] = [
            'course_id'  => (int)$row['course_id'],
            'title'      => $row['title'],
            'instructor' => $row['instructor'],
        ];
    }
    $stmt->close();
}

/* ---------- To-do list (dynamic from DB) ---------- */
$todos = [];
$todos_completed = 0;
$todos_total = 0;
if ($stmt = $conn->prepare("SELECT todo_id, title, is_done FROM todos WHERE owner_type = 'student' AND owner_id = ? ORDER BY position ASC, todo_id ASC")) {
    $stmt->bind_param('i', $student_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $todos[] = [
            'todo_id' => (int)$row['todo_id'],
            'title'   => (string)$row['title'],
            'is_done' => (int)$row['is_done'],
        ];
        $todos_total++;
        if ((int)$row['is_done'] === 1) $todos_completed++;
    }
    $stmt->close();
}

/* ---------- Active page flag ---------- */
$active_page = 'home';
?>

<html>
    <head>
        <title>Student Dashboard</title>
        <link rel="stylesheet" href="../Assets/CSS/style.css">
    </head>

    <body>
        <?php
        include("../components/sidebar.php");
        include("../components/stdtop.php");
        ?>

        <div class="layout">
            <div class="container1">
                <div class="dashhead">
                    <div style="font-family: Poppins;">
                        <label class="maintext">Welcome back, <?php echo h(explode(' ', $name)[0]); ?></label>
                        <p>You’re currently enrolled in <?php echo (int)$total_courses; ?> courses.<br>Keep going — learning never stops!</p>
                    </div>
                    <img class="img1" src="../Assets/Images/Stdvector.png" alt="illustration">
                </div>

                <div class="stats">
                    <div class="stat-box">
                        <h3>Total Enrolled Courses</h3>
                        <div class="stat-sides">
                            <label class="maintext" style="color: #333333;"><?php echo (int)$total_courses; ?></label>
                            <img src="../Assets/Images/enrolled.png" width="50" height="50" alt="">
                        </div>
                    </div>
                    <div class="stat-box">
                        <h3>Courses Completed</h3>
                        <div class="stat-sides">
                            <label class="maintext" style="color: #333333;"><?php echo (int)$courses_completed; ?></label>
                            <img src="../Assets/Images/completed.png" width="50" height="50" alt="">
                        </div>
                    </div>
                    <div class="stat-box">
                        <h3>Certificates Earned</h3>
                        <div class="stat-sides">
                            <label class="maintext" style="color: #333333;"><?php echo (int)$certificates_earned; ?></label>
                            <img src="../Assets/Images/certiearned.png" width="50" height="50" alt="">
                        </div>
                    </div>
                </div>

                <div class="content">
                    <div class="courses">
                        <div class="section-header">
                            <h3>My Enrolled Courses</h3>
                            <a href="mycourse.php">View more</a>
                        </div>
                        <div class="course-grid">
                            <?php if (!empty($courses)): ?>
                                <?php foreach ($courses as $c): ?>
                                    <div class="course-card">
                                        <div class="card-gap">
                                            <img src="../Assets/Images/dummy.png" width="200" height="auto" alt="Course">
                                            <label><b><?php echo h($c["title"]); ?></b></label>
                                            <p style="font-size: 12px; margin-top:0px"><?php echo h($c["instructor"]); ?></p>
                                        </div>
                                        <a href="continuecourse.php?course_id=<?php echo (int)$c['course_id']; ?>">
                                            <button style="color: #fff;">Continue Learning</button>
                                        </a>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p style="color:#777; font-size: 14px;">You haven’t enrolled in any courses yet.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="container2">
                <div class="quick-actions">
                    <h3>Quick Actions</h3>
                    <a href="Resources.php"><button style="color: #333333">View Resources</button></a>
                    <a href="certificates.php"><button style="color: #333333">View Certificates</button></a>
                </div>
                <div class="todo" style="margin-top:15px;">
                    <h3>To do list:</h3>
                    <!-- Add new todo -->
                    <form method="POST" style="display:flex; gap:8px; margin: 8px 0 12px;">
                        <input type="hidden" name="todo_action" value="add">
                        <input
                            type="text"
                            name="title"
                            placeholder="Add a new task…"
                            style="flex:1; padding:10px; border-radius:10px; border:1px solid #e6e6e6; outline:none;"
                            maxlength="255"
                        >
                        <button type="submit" style="padding:10px 12px; border-radius:10px; cursor:pointer;">Add</button>
                    </form>

                    <?php if (!empty($todos)): ?>
                        <div id="todoList" style="display:flex; flex-direction:column; gap:8px;">
                            <?php foreach ($todos as $t): ?>
                                <div class="todo-row" style="display:flex; align-items:center; justify-content:space-between; gap:10px;">
                                    <form method="POST" class="todo-toggle" style="display:flex; align-items:center; gap:10px; flex:1;">
                                        <input type="hidden" name="todo_action" value="toggle">
                                        <input type="hidden" name="todo_id" value="<?php echo (int)$t['todo_id']; ?>">
                                        <input type="hidden" name="is_done" value="<?php echo ((int)$t['is_done'] === 1) ? 0 : 1; ?>">
                                        <input class="todo-check" type="checkbox" <?php echo ((int)$t['is_done'] === 1) ? 'checked' : ''; ?> style="transform:scale(1.05);">
                                        <label style="cursor:pointer; user-select:none; <?php echo ((int)$t['is_done'] === 1) ? 'text-decoration:line-through; color:#777;' : ''; ?>">
                                            <?php echo h($t['title']); ?>
                                        </label>
                                    </form>

                                    <form method="POST" style="margin:0;">
                                        <input type="hidden" name="todo_action" value="delete">
                                        <input type="hidden" name="todo_id" value="<?php echo (int)$t['todo_id']; ?>">
                                        <button type="submit" title="Delete" style="background:transparent; border:none; cursor:pointer; font-size:18px; line-height:1;">✕</button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p style="color:#777; font-size: 14px; margin-top:6px;">No tasks yet. Add one above 👆</p>
                    <?php endif; ?>

                    <div class="completed" id="todoCompleted" style="margin-top:10px;">
                        <?php echo (int)$todos_completed; ?> / <?php echo (int)$todos_total; ?> Completed
                    </div>
                </div>
            </div>
        </div>

        <script>
            // Auto-submit toggle on checkbox change + update completed count instantly
            (function(){
                const list = document.getElementById('todoList');
                const completedEl = document.getElementById('todoCompleted');
                if(!list || !completedEl) return;

                function updateCompletedUI(){
                    const checks = list.querySelectorAll('.todo-check');
                    let done = 0;
                    checks.forEach(c => { if(c.checked) done++; });
                    completedEl.textContent = done + ' / ' + checks.length + ' Completed';
                }

                list.addEventListener('change', function(e){
                    const cb = e.target.closest('.todo-check');
                    if(!cb) return;
                    const form = cb.closest('form.todo-toggle');
                    if(!form) return;
                    updateCompletedUI();
                    form.submit();
                });

                updateCompletedUI();
            })();
        </script>
    </body>
</html>
