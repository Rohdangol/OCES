<?php
session_start();
date_default_timezone_set('Asia/Kathmandu');
include("../config/db.php");

// Ensure admin is logged in
if (empty($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit();
}

$admin_id    = (int) $_SESSION['admin_id'];
$active_page = 'manageteachers';
$flash = ['type' => null, 'msg' => null];

/* ========= Flash from redirect (optional) ========= */
if (!empty($_SESSION['flash_type'])) {
    $flash['type'] = $_SESSION['flash_type'];
    $flash['msg']  = $_SESSION['flash_msg'] ?? '';
    unset($_SESSION['flash_type'], $_SESSION['flash_msg']);
}

/* =========================================
   Handle Delete (POST)  [SUSPEND REMOVED]
   ========================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['teacher_action'], $_POST['teacher_id'])) {

    $action = $_POST['teacher_action'];
    $tid    = (int) $_POST['teacher_id'];

    if ($tid > 0 && $action === 'delete') {

        // Optional: unassign courses first (prevents FK issues if any)
        if ($st = $conn->prepare("UPDATE courses SET assigned_teacher = NULL WHERE assigned_teacher = ?")) {
            $st->bind_param("i", $tid);
            $st->execute();
            $st->close();
        }

        if ($stmt = $conn->prepare("DELETE FROM teachers WHERE teacher_id = ? LIMIT 1")) {
            $stmt->bind_param("i", $tid);
            if ($stmt->execute()) {
                $_SESSION['flash_type'] = 'success';
                $_SESSION['flash_msg']  = 'Teacher deleted successfully.';
            } else {
                $_SESSION['flash_type'] = 'error';
                $_SESSION['flash_msg']  = 'Failed to delete teacher: ' . $stmt->error;
            }
            $stmt->close();
        } else {
            $_SESSION['flash_type'] = 'error';
            $_SESSION['flash_msg']  = 'Database error while deleting teacher: ' . $conn->error;
        }
    }

    header("Location: manageteachers.php");
    exit();
}

/* =========================================
   AJAX: Fetch teacher details for modal
   ========================================= */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'teacher' && isset($_GET['id'])) {
    header('Content-Type: application/json; charset=utf-8');
    $tid = (int) $_GET['id'];
    $out = ['ok' => false, 'message' => 'Teacher not found'];

    if ($stmt = $conn->prepare("
        SELECT 
            teacher_id,
            COALESCE(NULLIF(fullname,''), username, 'N/A') AS name,
            username,
            email,
            specialization,
            profile_pic,
            created_at,
            status
        FROM teachers
        WHERE teacher_id = ?
        LIMIT 1
    ")) {
        $stmt->bind_param("i", $tid);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($row = $res->fetch_assoc()) {
            $teacher = [
                'id'             => (int)$row['teacher_id'],
                'name'           => $row['name'],
                'username'       => $row['username'],
                'email'          => $row['email'] ?: 'Not provided',
                'specialization' => $row['specialization'] ?: 'Not specified',
                'profile_pic'    => $row['profile_pic'] ?: '',
                'created_at'     => date("M j, Y", strtotime($row['created_at'])),
                'status'         => $row['status'] ?: 'Active',
            ];

            // Initials
            $parts = preg_split('/\s+/', trim($teacher['name']));
            $f = strtoupper(substr($parts[0] ?? '', 0, 1));
            $s = strtoupper(substr($parts[1] ?? '', 0, 1));
            $teacher['initials'] = $f . ($s ?: '');

            // Current assigned courses
            $current = [];
            if ($st2 = $conn->prepare("
                SELECT course_id, course_name, category, created_at
                FROM courses
                WHERE assigned_teacher = ?
                ORDER BY created_at DESC
            ")) {
                $st2->bind_param("i", $tid);
                $st2->execute();
                $r2 = $st2->get_result();
                while ($c = $r2->fetch_assoc()) {
                    $current[] = [
                        'id'       => (int)$c['course_id'],
                        'name'     => $c['course_name'],
                        'category' => $c['category'],
                        'since'    => date("M j, Y", strtotime($c['created_at'])),
                    ];
                }
                $st2->close();
            }

            // Teaching history (if table exists)
            $history = [];
            $hasHist = $conn->query("SHOW TABLES LIKE 'teaching_assignments'");
            if ($hasHist && $hasHist->num_rows > 0) {
                if ($st3 = $conn->prepare("
                    SELECT 
                        c.course_name,
                        c.category,
                        ta.assigned_date
                    FROM teaching_assignments ta
                    JOIN courses c ON c.course_id = ta.course_id
                    WHERE ta.teacher_id = ?
                    ORDER BY ta.assigned_date DESC
                    LIMIT 50
                ")) {
                    $st3->bind_param("i", $tid);
                    $st3->execute();
                    $r3 = $st3->get_result();
                    while ($h = $r3->fetch_assoc()) {
                        $history[] = [
                            'course'   => $h['course_name'],
                            'category' => $h['category'],
                            'date'     => date("M j, Y", strtotime($h['assigned_date'])),
                        ];
                    }
                    $st3->close();
                }
            }

            $out['ok']              = true;
            $out['message']         = 'ok';
            $out['teacher']         = $teacher;
            $out['current_courses'] = $current;
            $out['history']         = $history;
        }

        $stmt->close();
    }

    echo json_encode($out);
    exit();
}

/* =========================================
   Load teachers list for main table
   ========================================= */
$teachers = [];

$sql = "
    SELECT 
        t.teacher_id,
        COALESCE(NULLIF(t.fullname,''), t.username, 'N/A') AS teacher_name,
        t.created_at,
        COUNT(c.course_id) AS courses_taught,
        t.status
    FROM teachers t
    LEFT JOIN courses c ON c.assigned_teacher = t.teacher_id
    GROUP BY t.teacher_id
    ORDER BY t.created_at DESC, t.teacher_id DESC
";

if ($res = $conn->query($sql)) {
    while ($row = $res->fetch_assoc()) {
        $teachers[] = [
            'teacher_id'     => (int)$row['teacher_id'],
            'teacher_name'   => $row['teacher_name'],
            'date_joined'    => date("M j, Y", strtotime($row['created_at'])),
            'courses_taught' => (int)$row['courses_taught'],
            'status'         => $row['status'] ?: 'Active',
        ];
    }
    $res->free();
}

$total_teachers = count($teachers);

function e($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html>
<head>
    <title>Manage Teachers</title>
    <link rel="stylesheet" href="../Assets/CSS/style.css">
</head>
<body>
<?php
include("../components/sidebar.php");
include("../components/admintop.php");
?>

<?php if ($flash['type']): ?>
    <div class="flash <?php echo e($flash['type']); ?>">
        <?php echo e($flash['msg']); ?>
    </div>
<?php endif; ?>

<div class="layout">
    <!-- LEFT: table -->
    <div class="container1">
        <div class="dashhead-all">
            <div style="font-family: Poppins;">
                <label class="maintext">Manage Teachers</label>
            </div>
        </div>

        <div class="containerbg table-card-wrapper">
            <table class="course-table">
                <thead>
                    <tr>
                        <th>S.N</th>
                        <th>Teacher Name</th>
                        <th>Date Joined</th>
                        <th>No. of Courses Taught</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!empty($teachers)): ?>
                    <?php foreach ($teachers as $i => $t): ?>
                        <tr>
                            <td><?php echo $i + 1; ?></td>
                            <td><?php echo e($t['teacher_name']); ?></td>
                            <td><?php echo e($t['date_joined']); ?></td>
                            <td><?php echo (int)$t['courses_taught']; ?></td>
                            <td>
                                <span class="status-pill <?php echo ($t['status']==='Suspended') ? 'suspended' : 'active'; ?>">
                                    <?php echo e($t['status']); ?>
                                </span>
                            </td>
                            <td>
                                <button
                                    class="edit-btn-table view-teacher-btn"
                                    data-id="<?php echo (int)$t['teacher_id']; ?>">
                                    View
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" style="text-align:center; padding:18px; color:#777;">
                            No teachers found.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- RIGHT: stats -->
    <div class="container2">
        <div class="management-stats-grid">
            <div class="summary-stat-box big">
                <div class="stat-number"><?php echo $total_teachers; ?></div>
                <p>Total number of teachers</p>
            </div>
        </div>
    </div>
</div>

<!-- Hidden form for actions -->
<form id="teacherActionForm" method="post" style="display:none;">
    <input type="hidden" name="teacher_action" id="taf-action">
    <input type="hidden" name="teacher_id" id="taf-id">
</form>

<!-- Teacher Detail Modal -->
<div id="teacherModal" class="modal-overlay-teacher" style="display:none;">
    <div class="modal-card-teacher">
        <div class="modal-header-teacher">
            <h3 id="tm-name">Teacher Details</h3>
            <button type="button" class="modal-close-teacher" id="tm-close">&times;</button>
        </div>

        <div class="modal-body-teacher">
            <div class="tm-profile">
                <div id="tm-avatar" class="tm-avatar-initial">T</div>
                <div>
                    <div class="tm-line"><strong>Status:</strong> <span id="tm-status"></span></div>
                    <div class="tm-line"><strong>Username:</strong> <span id="tm-username"></span></div>
                    <div class="tm-line"><strong>Email:</strong> <span id="tm-email"></span></div>
                    <div class="tm-line"><strong>Specialization:</strong> <span id="tm-spec"></span></div>
                    <div class="tm-line"><strong>Joined:</strong> <span id="tm-joined"></span></div>
                </div>
            </div>

            <div class="tm-section">
                <h4>Courses Currently Assigned</h4>
                <ul id="tm-current" class="tm-list"></ul>
                <div id="tm-current-empty" class="tm-empty">No active course assignments.</div>
            </div>

            <div class="tm-section">
                <h4>Teaching History</h4>
                <ul id="tm-history" class="tm-list"></ul>
                <div id="tm-history-empty" class="tm-empty">No recorded history.</div>
            </div>
        </div>

        <div class="tm-actions">
            <button type="button" class="tm-del" id="tm-delete">Delete</button>
        </div>
    </div>
</div>

<script>
let currentTeacherId = null;

// Open modal & load details
document.querySelectorAll('.view-teacher-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        const id = this.dataset.id;
        if (!id) return;

        fetch('manageteachers.php?ajax=teacher&id=' + encodeURIComponent(id))
            .then(r => r.json())
            .then(data => {
                if (!data.ok) {
                    alert(data.message || 'Could not load teacher details.');
                    return;
                }

                const t = data.teacher;
                currentTeacherId = t.id;

                document.getElementById('tm-name').textContent = t.name;
                document.getElementById('tm-status').textContent = t.status;
                document.getElementById('tm-username').textContent = t.username || 'N/A';
                document.getElementById('tm-email').textContent = t.email || 'Not provided';
                document.getElementById('tm-spec').textContent = t.specialization || 'Not specified';
                document.getElementById('tm-joined').textContent = t.created_at || '';

                const av = document.getElementById('tm-avatar');
                if (t.profile_pic) {
                    av.className = 'tm-avatar-img';
                    av.style.backgroundImage = 'url(' + t.profile_pic + ')';
                    av.textContent = '';
                } else {
                    av.className = 'tm-avatar-initial';
                    av.style.backgroundImage = '';
                    av.textContent = (t.initials || 'T');
                }

                const curList = document.getElementById('tm-current');
                const curEmpty = document.getElementById('tm-current-empty');
                curList.innerHTML = '';
                if (data.current_courses && data.current_courses.length) {
                    curEmpty.style.display = 'none';
                    data.current_courses.forEach(c => {
                        const li = document.createElement('li');
                        li.textContent = c.name
                            + (c.category ? ' · ' + c.category : '')
                            + (c.since ? ' (since ' + c.since + ')' : '');
                        curList.appendChild(li);
                    });
                } else {
                    curEmpty.style.display = 'block';
                }

                const hList = document.getElementById('tm-history');
                const hEmpty = document.getElementById('tm-history-empty');
                hList.innerHTML = '';
                if (data.history && data.history.length) {
                    hEmpty.style.display = 'none';
                    data.history.forEach(h => {
                        const li = document.createElement('li');
                        li.textContent = h.course
                            + (h.category ? ' · ' + h.category : '')
                            + (h.date ? ' (' + h.date + ')' : '');
                        hList.appendChild(li);
                    });
                } else {
                    hEmpty.style.display = 'block';
                }

                document.getElementById('teacherModal').style.display = 'flex';
            })
            .catch(() => alert('Error loading teacher details.'));
    });
});

// Close modal
const tmOverlay = document.getElementById('teacherModal');
document.getElementById('tm-close').addEventListener('click', () => {
    tmOverlay.style.display = 'none';
});
tmOverlay.addEventListener('click', (e) => {
    if (e.target === tmOverlay) tmOverlay.style.display = 'none';
});

// Hidden form
const actionForm = document.getElementById('teacherActionForm');
const tafAction  = document.getElementById('taf-action');
const tafId      = document.getElementById('taf-id');

// Delete
document.getElementById('tm-delete').addEventListener('click', () => {
    if (!currentTeacherId) return;
    if (!confirm('Delete this teacher permanently? This cannot be undone.')) return;

    tafAction.value = 'delete';
    tafId.value = currentTeacherId;
    actionForm.submit();
});
</script>
</body>
</html>
