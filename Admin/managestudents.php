<?php
session_start();
date_default_timezone_set('Asia/Kathmandu');
include("../config/db.php");

// Ensure admin login
if (empty($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit();
}

$admin_id    = (int) $_SESSION['admin_id'];
$active_page = 'managestudents';
$flash = ['type' => null, 'msg' => null];

/* -------- Flash from redirect -------- */
if (!empty($_SESSION['flash_type'])) {
    $flash['type'] = $_SESSION['flash_type'];
    $flash['msg']  = $_SESSION['flash_msg'] ?? '';
    unset($_SESSION['flash_type'], $_SESSION['flash_msg']);
}

/* =========================================
   Handle Delete (POST)  [SUSPEND REMOVED]
   ========================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['student_action'], $_POST['student_id'])) {

    $action = $_POST['student_action'];
    $sid    = (int) $_POST['student_id'];

    if ($sid > 0 && $action === 'delete') {

        // Optional: delete enrollments first (if FK exists)
        // If you don't have enrollments FK, still safe to run
        if ($st = $conn->prepare("DELETE FROM enrollments WHERE student_id=?")) {
            $st->bind_param("i", $sid);
            $st->execute();
            $st->close();
        }

        if ($stmt = $conn->prepare("DELETE FROM students WHERE student_id = ? LIMIT 1")) {
            $stmt->bind_param("i", $sid);
            if ($stmt->execute()) {
                $_SESSION['flash_type'] = 'success';
                $_SESSION['flash_msg']  = 'Student deleted successfully.';
            } else {
                $_SESSION['flash_type'] = 'error';
                $_SESSION['flash_msg']  = 'Failed to delete student: ' . $stmt->error;
            }
            $stmt->close();
        } else {
            $_SESSION['flash_type'] = 'error';
            $_SESSION['flash_msg']  = 'Database error while deleting student: ' . $conn->error;
        }
    }

    header("Location: managestudents.php");
    exit();
}

/* =========================================
   AJAX: Fetch student details for modal
   ========================================= */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'student' && isset($_GET['id'])) {
    header('Content-Type: application/json; charset=utf-8');
    $sid = (int) $_GET['id'];
    $out = ['ok' => false, 'message' => 'Student not found'];

    if ($stmt = $conn->prepare("
        SELECT 
            student_id,
            COALESCE(NULLIF(fullname,''), username, 'N/A') AS name,
            username,
            email,
            phone_no,
            profile_pic,
            created_at,
            status
        FROM students
        WHERE student_id = ?
        LIMIT 1
    ")) {
        $stmt->bind_param("i", $sid);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($row = $res->fetch_assoc()) {
            $student = [
                'id'         => (int)$row['student_id'],
                'name'       => $row['name'],
                'username'   => $row['username'],
                'email'      => $row['email'] ?: 'Not provided',
                'phone'      => $row['phone_no'] ?: 'Not provided',
                'profile_pic'=> $row['profile_pic'] ?: '',
                'created_at' => date("M j, Y", strtotime($row['created_at'])),
                'status'     => $row['status'] ?: 'Active',
            ];

            // Initials
            $parts = preg_split('/\s+/', trim($student['name']));
            $f = strtoupper(substr($parts[0] ?? '', 0, 1));
            $s = strtoupper(substr($parts[1] ?? '', 0, 1));
            $student['initials'] = $f . ($s ?: '');

            // Enrolled courses
            $enrolled = [];
            if ($st2 = $conn->prepare("
                SELECT 
                    c.course_id,
                    c.course_name,
                    c.category,
                    e.status,
                    e.enrollment_date
                FROM enrollments e
                JOIN courses c ON c.course_id = e.course_id
                WHERE e.student_id = ?
                ORDER BY e.enrollment_date DESC
            ")) {
                $st2->bind_param("i", $sid);
                $st2->execute();
                $r2 = $st2->get_result();
                while ($c = $r2->fetch_assoc()) {
                    $enrolled[] = [
                        'id'       => (int)$c['course_id'],
                        'name'     => $c['course_name'],
                        'category' => $c['category'],
                        'status'   => $c['status'],
                        'since'    => date("M j, Y", strtotime($c['enrollment_date'])),
                    ];
                }
                $st2->close();
            }

            // Certificates (if table exists)
            $certs = [];
            $hasCert = $conn->query("SHOW TABLES LIKE 'certificates'");
            if ($hasCert && $hasCert->num_rows > 0) {
                if ($st3 = $conn->prepare("
                    SELECT 
                        co.course_name,
                        c.issue_date
                    FROM certificates c
                    JOIN courses co ON co.course_id = c.course_id
                    WHERE c.student_id = ?
                    ORDER BY c.issue_date DESC
                    LIMIT 50
                ")) {
                    $st3->bind_param("i", $sid);
                    $st3->execute();
                    $r3 = $st3->get_result();
                    while ($h = $r3->fetch_assoc()) {
                        $certs[] = [
                            'course' => $h['course_name'],
                            'date'   => date("M j, Y", strtotime($h['issue_date'])),
                        ];
                    }
                    $st3->close();
                }
            }

            $out['ok']       = true;
            $out['message']  = 'ok';
            $out['student']  = $student;
            $out['enrolled'] = $enrolled;
            $out['certs']    = $certs;
        }

        $stmt->close();
    }

    echo json_encode($out);
    exit();
}

/* =========================================
   Load students list for main table
   ========================================= */
$students = [];

$sql = "
    SELECT 
        s.student_id,
        COALESCE(NULLIF(s.fullname,''), s.username, 'N/A') AS student_name,
        s.username,
        s.email,
        s.created_at,
        s.status,
        COUNT(DISTINCT e.course_id) AS enrolled_courses
    FROM students s
    LEFT JOIN enrollments e ON e.student_id = s.student_id
    GROUP BY s.student_id
    ORDER BY s.created_at DESC, s.student_id DESC
";

if ($res = $conn->query($sql)) {
    while ($row = $res->fetch_assoc()) {
        $students[] = [
            'student_id'       => (int)$row['student_id'],
            'student_name'     => $row['student_name'],
            'username'         => $row['username'],
            'email'            => $row['email'] ?: 'Not provided',
            'date_joined'      => date("M j, Y", strtotime($row['created_at'])),
            'enrolled_courses' => (int)$row['enrolled_courses'],
            'status'           => $row['status'] ?: 'Active',
        ];
    }
    $res->free();
}

$total_students = count($students);

function e($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html>
<head>
    <title>Manage Students</title>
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
                <label class="maintext">Manage Students</label>
            </div>
        </div>

        <div class="containerbg table-card-wrapper">
            <table class="course-table">
                <thead>
                    <tr>
                        <th>S.N</th>
                        <th>Student Name</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Enrolled Courses</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!empty($students)): ?>
                    <?php foreach ($students as $i => $s): ?>
                        <tr>
                            <td><?php echo $i + 1; ?></td>
                            <td><?php echo e($s['student_name']); ?></td>
                            <td><?php echo e($s['username']); ?></td>
                            <td><?php echo e($s['email']); ?></td>
                            <td><?php echo (int)$s['enrolled_courses']; ?></td>
                            <td>
                                <span class="status-pill <?php echo ($s['status']==='Suspended') ? 'suspended' : 'active'; ?>">
                                    <?php echo e($s['status']); ?>
                                </span>
                            </td>
                            <td>
                                <button
                                    class="edit-btn-table view-student-btn"
                                    data-id="<?php echo (int)$s['student_id']; ?>">
                                    View
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" style="text-align:center; padding:18px; color:#777;">
                            No students found.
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
                <div class="stat-number"><?php echo $total_students; ?></div>
                <p>Total Students</p>
            </div>
        </div>
    </div>
</div>

<!-- Hidden form for actions -->
<form id="studentActionForm" method="post" style="display:none;">
    <input type="hidden" name="student_action" id="saf-action">
    <input type="hidden" name="student_id" id="saf-id">
</form>

<!-- Student Detail Modal -->
<div id="studentModal" class="modal-overlay-teacher" style="display:none;">
    <div class="modal-card-teacher">
        <div class="modal-header-teacher">
            <h3 id="sm-name">Student Details</h3>
            <button type="button" class="modal-close-teacher" id="sm-close">&times;</button>
        </div>

        <div class="modal-body-teacher">
            <div class="tm-profile">
                <div id="sm-avatar" class="tm-avatar-initial">S</div>
                <div>
                    <div class="tm-line"><strong>Status:</strong> <span id="sm-status"></span></div>
                    <div class="tm-line"><strong>Username:</strong> <span id="sm-username"></span></div>
                    <div class="tm-line"><strong>Email:</strong> <span id="sm-email"></span></div>
                    <div class="tm-line"><strong>Phone:</strong> <span id="sm-phone"></span></div>
                    <div class="tm-line"><strong>Joined:</strong> <span id="sm-joined"></span></div>
                </div>
            </div>

            <div class="tm-section">
                <h4>Enrolled Courses</h4>
                <ul id="sm-enrolled" class="tm-list"></ul>
                <div id="sm-enrolled-empty" class="tm-empty">No enrolled courses found.</div>
            </div>

            <div class="tm-section">
                <h4>Certificates</h4>
                <ul id="sm-certs" class="tm-list"></ul>
                <div id="sm-certs-empty" class="tm-empty">No certificates issued.</div>
            </div>
        </div>

        <div class="tm-actions">
            <button type="button" class="tm-del" id="sm-delete">Delete</button>
        </div>
    </div>
</div>

<script>
let currentStudentId = null;

// Open modal & load details
document.querySelectorAll('.view-student-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        const id = this.dataset.id;
        if (!id) return;

        fetch('managestudents.php?ajax=student&id=' + encodeURIComponent(id))
            .then(r => r.json())
            .then(data => {
                if (!data.ok) {
                    alert(data.message || 'Could not load student details.');
                    return;
                }

                const s = data.student;
                currentStudentId = s.id;

                document.getElementById('sm-name').textContent     = s.name;
                document.getElementById('sm-status').textContent   = s.status;
                document.getElementById('sm-username').textContent = s.username || 'N/A';
                document.getElementById('sm-email').textContent    = s.email || 'Not provided';
                document.getElementById('sm-phone').textContent    = s.phone || 'Not provided';
                document.getElementById('sm-joined').textContent   = s.created_at || '';

                const av = document.getElementById('sm-avatar');
                if (s.profile_pic) {
                    av.className = 'tm-avatar-img';
                    av.style.backgroundImage = 'url(' + s.profile_pic + ')';
                    av.textContent = '';
                } else {
                    av.className = 'tm-avatar-initial';
                    av.style.backgroundImage = '';
                    av.textContent = (s.initials || 'S');
                }

                // Enrolled courses
                const eList  = document.getElementById('sm-enrolled');
                const eEmpty = document.getElementById('sm-enrolled-empty');
                eList.innerHTML = '';
                if (data.enrolled && data.enrolled.length) {
                    eEmpty.style.display = 'none';
                    data.enrolled.forEach(c => {
                        const li = document.createElement('li');
                        li.textContent = c.name
                            + (c.category ? ' · ' + c.category : '')
                            + (c.status ? ' [' + c.status + ']' : '')
                            + (c.since ? ' (since ' + c.since + ')' : '');
                        eList.appendChild(li);
                    });
                } else {
                    eEmpty.style.display = 'block';
                }

                // Certificates
                const cList  = document.getElementById('sm-certs');
                const cEmpty = document.getElementById('sm-certs-empty');
                cList.innerHTML = '';
                if (data.certs && data.certs.length) {
                    cEmpty.style.display = 'none';
                    data.certs.forEach(ct => {
                        const li = document.createElement('li');
                        li.textContent = ct.course + (ct.date ? ' (' + ct.date + ')' : '');
                        cList.appendChild(li);
                    });
                } else {
                    cEmpty.style.display = 'block';
                }

                document.getElementById('studentModal').style.display = 'flex';
            })
            .catch(() => alert('Error loading student details.'));
    });
});

// Close modal
const smOverlay = document.getElementById('studentModal');
document.getElementById('sm-close').addEventListener('click', () => {
    smOverlay.style.display = 'none';
});
smOverlay.addEventListener('click', (e) => {
    if (e.target === smOverlay) smOverlay.style.display = 'none';
});

// Hidden form
const sActionForm = document.getElementById('studentActionForm');
const safAction   = document.getElementById('saf-action');
const safId       = document.getElementById('saf-id');

// Delete
document.getElementById('sm-delete').addEventListener('click', () => {
    if (!currentStudentId) return;
    if (!confirm('Delete this student permanently? This cannot be undone.')) return;

    safAction.value = 'delete';
    safId.value = currentStudentId;
    sActionForm.submit();
});
</script>
</body>
</html>
