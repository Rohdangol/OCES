<?php
session_start();
date_default_timezone_set('Asia/Kathmandu');
include("../config/db.php");

// ----------------- AUTH CHECK -----------------
if (empty($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit();
}

$admin_id    = (int) $_SESSION['admin_id'];
$active_page = 'manage_proposals';
$flash       = ['type' => null, 'msg' => null];

// ----------------- FLASH FROM REDIRECT -----------------
if (!empty($_SESSION['flash_type'])) {
    $flash['type'] = $_SESSION['flash_type'];
    $flash['msg']  = $_SESSION['flash_msg'] ?? '';
    unset($_SESSION['flash_type'], $_SESSION['flash_msg']);
}

// ----------------- CSRF -----------------
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$CSRF = $_SESSION['csrf_token'];

// ----------------- HELPERS -----------------
function e($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

/**
 * Insert skills from proposal into course_skills table
 * @param mysqli $conn
 * @param int    $course_id
 * @param string|null $skills_str  "Skill A | Skill B | Skill C"
 */
function insert_skills_for_course(mysqli $conn, int $course_id, ?string $skills_str): void {
    if (!$skills_str) return;

    $parts = preg_split('/\|+/', $skills_str);
    $skills = [];
    foreach ($parts as $p) {
        $p = trim($p);
        if ($p !== '') $skills[] = $p;
    }
    if (empty($skills)) return;

    // delete old skills just in case
    if ($st = $conn->prepare("DELETE FROM course_skills WHERE course_id = ?")) {
        $st->bind_param("i", $course_id);
        $st->execute();
        $st->close();
    }

    if ($ins = $conn->prepare("INSERT INTO course_skills (course_id, skill_text, skill_order) VALUES (?, ?, ?)")) {
        $ord = 0;
        foreach ($skills as $s) {
            $ins->bind_param("isi", $course_id, $s, $ord);
            $ins->execute();
            $ord++;
        }
        $ins->close();
    }
}

// ----------------- APPROVE / REJECT -----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['proposal_action'], $_POST['proposal_id'])) {

    // CSRF check
    if (!isset($_POST['csrf']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf'])) {
        $_SESSION['flash_type'] = 'error';
        $_SESSION['flash_msg']  = 'Invalid request token.';
        header("Location: manageproposals.php");
        exit();
    }

    $action      = trim($_POST['proposal_action']);
    $proposal_id = (int) $_POST['proposal_id'];

    if ($proposal_id <= 0) {
        $_SESSION['flash_type'] = 'error';
        $_SESSION['flash_msg']  = 'Invalid proposal id.';
        header("Location: manageproposals.php");
        exit();
    }

    // ---------- APPROVE ----------
    if ($action === 'approve') {

        // 1) Fetch proposal details first (so we can assign/create properly)
        $p = null;
        if ($ps = $conn->prepare("
            SELECT teacher_id, course_name, description, category, duration, level, skills, syllabus
            FROM course_proposals
            WHERE proposal_id = ?
            LIMIT 1
        ")) {
            $ps->bind_param("i", $proposal_id);
            $ps->execute();
            $rs = $ps->get_result();
            $p = $rs->fetch_assoc();
            $ps->close();
        }

        if (!$p || empty($p['teacher_id']) || empty($p['course_name'])) {
            $_SESSION['flash_type'] = 'error';
            $_SESSION['flash_msg']  = 'Proposal data missing (cannot approve).';
            header("Location: manageproposals.php");
            exit();
        }

        $p_teacher_id  = (int)$p['teacher_id'];
        $p_course_name = trim((string)$p['course_name']);
        $p_description = (string)($p['description'] ?? '');
        $p_category    = (string)($p['category'] ?? '');
        $p_duration    = (string)($p['duration'] ?? '');
        $p_level       = trim((string)($p['level'] ?? ''));
        $p_skills      = $p['skills'] ?? null;
        $p_syllabus    = $p['syllabus'] ?? null;

        if ($p_level === '') $p_level = 'Beginner';

        $conn->begin_transaction();

        try {
            // 2) Mark proposal as Approved (DO NOT DELETE IT)
            if ($stmt = $conn->prepare("UPDATE course_proposals SET status='Approved' WHERE proposal_id=?")) {
                $stmt->bind_param("i", $proposal_id);
                if (!$stmt->execute()) throw new Exception($stmt->error);
                $stmt->close();
            } else {
                throw new Exception($conn->error);
            }

            // 3) If an OPEN course exists with same name (assigned_teacher NULL/0), assign it
            $open_course_id = null;
            if ($chk = $conn->prepare("
                SELECT course_id
                FROM courses
                WHERE TRIM(course_name)=TRIM(?)
                  AND (assigned_teacher IS NULL OR assigned_teacher = 0)
                LIMIT 1
            ")) {
                $chk->bind_param("s", $p_course_name);
                $chk->execute();
                $chk->bind_result($open_course_id);
                $chk->fetch();
                $chk->close();
            }

            if ($open_course_id) {
                // assign existing course to teacher
                if ($up = $conn->prepare("
                    UPDATE courses
                    SET assigned_teacher=?, status='Active'
                    WHERE course_id=?
                ")) {
                    $up->bind_param("ii", $p_teacher_id, $open_course_id);
                    if (!$up->execute()) throw new Exception($up->error);
                    $up->close();
                } else {
                    throw new Exception($conn->error);
                }

                // update skills for this course (optional)
                insert_skills_for_course($conn, (int)$open_course_id, $p_skills);

                // if syllabus exists, insert into resources (optional)
                if (!empty($p_syllabus)) {
                    $fileName = basename($p_syllabus);
                    if ($rs = $conn->prepare("
                        INSERT INTO resources (course_id, file_name, file_type, file_path, uploaded_by)
                        VALUES (?, ?, 'syllabus', ?, ?)
                    ")) {
                        $cid = (int)$open_course_id;
                        $rs->bind_param("issi", $cid, $fileName, $p_syllabus, $admin_id);
                        $rs->execute();
                        $rs->close();
                    }
                }

                $conn->commit();
                $_SESSION['flash_type'] = 'success';
                $_SESSION['flash_msg']  = 'Proposal approved and course assigned to teacher.';

            } else {
                // 4) Otherwise create a new course for the teacher (avoid duplicates for same teacher)
                $existing_course_id = null;
                if ($chk2 = $conn->prepare("
                    SELECT course_id
                    FROM courses
                    WHERE TRIM(course_name)=TRIM(?)
                      AND assigned_teacher=?
                    LIMIT 1
                ")) {
                    $chk2->bind_param("si", $p_course_name, $p_teacher_id);
                    $chk2->execute();
                    $chk2->bind_result($existing_course_id);
                    $chk2->fetch();
                    $chk2->close();
                }

                if ($existing_course_id) {
                    $conn->commit();
                    $_SESSION['flash_type'] = 'success';
                    $_SESSION['flash_msg']  = 'Proposal approved. Matching course already exists for this teacher.';
                } else {
                    if ($create = $conn->prepare("
                        INSERT INTO courses
                            (course_name, description, category, duration, level, status, assigned_teacher, created_by, created_at)
                        VALUES
                            (?, ?, ?, ?, ?, 'Active', ?, ?, NOW())
                    ")) {
                        // FIX: 5 strings + 2 ints = "sssssii"
                        $create->bind_param(
                            "sssssii",
                            $p_course_name,
                            $p_description,
                            $p_category,
                            $p_duration,
                            $p_level,
                            $p_teacher_id,
                            $admin_id
                        );

                        if (!$create->execute()) throw new Exception($create->error);
                        $newCourseId = (int)$create->insert_id;
                        $create->close();

                        insert_skills_for_course($conn, $newCourseId, $p_skills);

                        if (!empty($p_syllabus)) {
                            $fileName = basename($p_syllabus);
                            if ($rs = $conn->prepare("
                                INSERT INTO resources (course_id, file_name, file_type, file_path, uploaded_by)
                                VALUES (?, ?, 'syllabus', ?, ?)
                            ")) {
                                $rs->bind_param("issi", $newCourseId, $fileName, $p_syllabus, $admin_id);
                                $rs->execute();
                                $rs->close();
                            }
                        }

                        $conn->commit();
                        $_SESSION['flash_type'] = 'success';
                        $_SESSION['flash_msg']  = 'Proposal approved and course created successfully.';
                    } else {
                        throw new Exception($conn->error);
                    }
                }
            }

        } catch (Exception $ex) {
            $conn->rollback();
            $_SESSION['flash_type'] = 'error';
            $_SESSION['flash_msg']  = 'Approve failed: '.$ex->getMessage();
        }

        header("Location: manageproposals.php");
        exit();
    }

    // ---------- REJECT ----------
    if ($action === 'reject') {
        if ($stmt = $conn->prepare("UPDATE course_proposals SET status='Rejected' WHERE proposal_id=?")) {
            $stmt->bind_param("i", $proposal_id);
            if ($stmt->execute()) {
                $_SESSION['flash_type'] = 'success';
                $_SESSION['flash_msg']  = 'Proposal rejected.';
            } else {
                $_SESSION['flash_type'] = 'error';
                $_SESSION['flash_msg']  = 'Failed to reject proposal.';
            }
            $stmt->close();
        } else {
            $_SESSION['flash_type'] = 'error';
            $_SESSION['flash_msg']  = 'Database error while rejecting.';
        }

        header("Location: manageproposals.php");
        exit();
    }

    $_SESSION['flash_type'] = 'error';
    $_SESSION['flash_msg']  = 'Unknown action.';
    header("Location: manageproposals.php");
    exit();
}

// ----------------- AJAX: FETCH PROPOSAL DETAILS FOR MODAL -----------------
if (isset($_GET['ajax']) && $_GET['ajax'] === 'proposal' && isset($_GET['id'])) {
    header('Content-Type: application/json; charset=utf-8');
    $pid = (int) $_GET['id'];
    $out = ['ok' => false, 'message' => 'Proposal not found'];

    if ($stmt = $conn->prepare("
        SELECT 
            cp.proposal_id,
            cp.course_name,
            cp.description,
            cp.syllabus,
            cp.status,
            cp.submitted_date,
            cp.teacher_id,
            COALESCE(NULLIF(t.fullname,''), t.username, 'N/A') AS teacher_name,
            t.username AS teacher_username,
            t.email    AS teacher_email,
            t.profile_pic
        FROM course_proposals cp
        LEFT JOIN teachers t ON t.teacher_id = cp.teacher_id
        WHERE cp.proposal_id = ?
        LIMIT 1
    ")) {
        $stmt->bind_param("i", $pid);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($row = $res->fetch_assoc()) {
            $teacher_name = $row['teacher_name'];
            $parts = preg_split('/\s+/', trim($teacher_name));
            $f = strtoupper(substr($parts[0] ?? '', 0, 1));
            $s = strtoupper(substr($parts[1] ?? '', 0, 1));
            $initials = $f . ($s ?: '');

            $proposal = [
                'id'          => (int)$row['proposal_id'],
                'course_name' => $row['course_name'],
                'description' => $row['description'],
                'syllabus'    => $row['syllabus'],
                'status'      => $row['status'],
                'submitted'   => !empty($row['submitted_date']) ? date("M j, Y", strtotime($row['submitted_date'])) : '—',
            ];

            $teacher = [
                'id'         => (int)$row['teacher_id'],
                'name'       => $teacher_name,
                'username'   => $row['teacher_username'],
                'email'      => $row['teacher_email'] ?: 'Not provided',
                'profile_pic'=> $row['profile_pic'] ?: '',
                'initials'   => $initials,
            ];

            $out['ok']        = true;
            $out['message']   = 'ok';
            $out['proposal']  = $proposal;
            $out['teacher']   = $teacher;
        }

        $stmt->close();
    }

    echo json_encode($out);
    exit();
}

// ----------------- LOAD PROPOSALS LIST FOR MAIN TABLE -----------------
$proposals = [];
$sql = "
    SELECT 
        cp.proposal_id,
        cp.course_name,
        cp.status,
        cp.submitted_date,
        COALESCE(NULLIF(t.fullname,''), t.username, 'N/A') AS teacher_name
    FROM course_proposals cp
    LEFT JOIN teachers t ON t.teacher_id = cp.teacher_id
    WHERE cp.status <> 'Approved'
    ORDER BY 
        FIELD(cp.status,'Pending','Approved','Rejected'),
        cp.proposal_id DESC
";

if ($res = $conn->query($sql)) {
    while ($row = $res->fetch_assoc()) {
        $proposals[] = [
            'id'           => (int)$row['proposal_id'],
            'course_name'  => $row['course_name'],
            'status'       => $row['status'],
            'teacher_name' => $row['teacher_name'],
            'submitted'    => !empty($row['submitted_date']) ? date("M j, Y", strtotime($row['submitted_date'])) : '—',
        ];
    }
    $res->free();
}

$total_proposals   = count($proposals);
$pending_count     = 0;
$rejected_count    = 0;
foreach ($proposals as $p) {
    if ($p['status'] === 'Pending')  $pending_count++;
    if ($p['status'] === 'Rejected') $rejected_count++;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Manage Proposals</title>
    <link rel="stylesheet" href="../Assets/CSS/style.css">
</head>
<body>
<?php include("../components/sidebar.php"); ?>
<?php include("../components/admintop.php"); ?>

<?php if ($flash['type']): ?>
    <div class="flash <?php echo e($flash['type']); ?>">
        <?php echo e($flash['msg']); ?>
    </div>
<?php endif; ?>

<div class="layout">
    <div class="container1">
        <div class="dashhead-all">
            <div style="font-family: Poppins;">
                <label class="maintext">Manage Course Proposals</label>
            </div>
        </div>

        <div class="containerbg table-card-wrapper">
            <table class="course-table">
                <thead>
                    <tr>
                        <th>S.N</th>
                        <th>Proposed Course</th>
                        <th>Proposed By</th>
                        <th>Submitted On</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!empty($proposals)): ?>
                    <?php foreach ($proposals as $i => $p): ?>
                        <tr>
                            <td><?php echo $i + 1; ?></td>
                            <td><?php echo e($p['course_name']); ?></td>
                            <td><?php echo e($p['teacher_name']); ?></td>
                            <td><?php echo e($p['submitted']); ?></td>
                            <td>
                                <span class="status-pill 
                                    <?php 
                                        echo ($p['status']==='Pending')  ? 'pending'  : 'rejected'; 
                                    ?>">
                                    <?php echo e($p['status']); ?>
                                </span>
                            </td>
                            <td>
                                <button class="edit-btn-table view-proposal-btn" data-id="<?php echo $p['id']; ?>">
                                    Review
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" style="text-align:center; padding:18px; color:#777;">
                            No proposals found.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="container2">
        <div class="management-stats-grid">
            <div class="summary-stat-box big">
                <div class="stat-number"><?php echo $total_proposals; ?></div>
                <p>Total Proposals</p>
            </div>
            <div class="summary-stat-box big">
                <div class="stat-number"><?php echo $pending_count; ?></div>
                <p>Pending Review</p>
            </div>
        </div>
    </div>
</div>

<!-- Hidden form for actions -->
<form id="proposalActionForm" method="post" style="display:none;">
    <input type="hidden" name="csrf" value="<?php echo e($CSRF); ?>">
    <input type="hidden" name="proposal_action" id="paf-action">
    <input type="hidden" name="proposal_id" id="paf-id">
</form>

<!-- Proposal Detail Modal -->
<div id="proposalModal" class="modal-overlay-teacher" style="display:none;">
    <div class="modal-card-teacher">
        <div class="modal-header-teacher">
            <h3 id="pm-title">Proposal Details</h3>
            <button type="button" class="modal-close-teacher" id="pm-close">&times;</button>
        </div>

        <div class="modal-body-teacher">
            <div class="tm-profile">
                <div id="pm-avatar" class="tm-avatar-initial">T</div>
                <div>
                    <div class="tm-line"><strong>Proposed By:</strong> <span id="pm-teacher-name"></span></div>
                    <div class="tm-line"><strong>Username:</strong> <span id="pm-teacher-username"></span></div>
                    <div class="tm-line"><strong>Email:</strong> <span id="pm-teacher-email"></span></div>
                    <div class="tm-line"><strong>Submitted On:</strong> <span id="pm-submitted"></span></div>
                    <div class="tm-line"><strong>Status:</strong> <span id="pm-status"></span></div>
                </div>
            </div>

            <div class="tm-section">
                <h4>Course Title</h4>
                <p id="pm-course-name"></p>
            </div>

            <div class="tm-section">
                <h4>Description</h4>
                <p id="pm-description" class="tm-desc"></p>
            </div>

            <div class="tm-section">
                
                <div id="pm-syllabus-wrap">
                    <span id="pm-syllabus-none" class="tm-empty"></span>
                    <a id="pm-syllabus-link" href="#" target="_blank" style="display:none;">Open Syllabus</a>
                </div>
            </div>
        </div>

        <div class="tm-actions">
            <button type="button" id="pm-approve">Approve</button>
            <button type="button" class="tm-sus" id="pm-reject">Reject</button>
        </div>
    </div>
</div>

<script>
let currentProposalId = null;

// Open modal & load details
document.querySelectorAll('.view-proposal-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        const id = this.dataset.id;
        if (!id) return;

        fetch('manageproposals.php?ajax=proposal&id=' + encodeURIComponent(id))
            .then(r => r.json())
            .then(data => {
                if (!data.ok) {
                    alert(data.message || 'Could not load proposal details.');
                    return;
                }

                const p = data.proposal;
                const t = data.teacher;
                currentProposalId = p.id;

                document.getElementById('pm-title').textContent       = 'Proposal: ' + (p.course_name || '');
                document.getElementById('pm-course-name').textContent = p.course_name || '';
                document.getElementById('pm-description').textContent = p.description || 'No description provided.';
                document.getElementById('pm-submitted').textContent   = p.submitted || '';
                document.getElementById('pm-status').textContent      = p.status || '';

                document.getElementById('pm-teacher-name').textContent     = t.name  || 'N/A';
                document.getElementById('pm-teacher-username').textContent = t.username || 'N/A';
                document.getElementById('pm-teacher-email').textContent    = t.email || 'Not provided';

                // Avatar
                const av = document.getElementById('pm-avatar');
                if (t.profile_pic) {
                    av.className = 'tm-avatar-img';
                    av.style.backgroundImage = 'url(' + t.profile_pic + ')';
                    av.textContent = '';
                } else {
                    av.className = 'tm-avatar-initial';
                    av.style.backgroundImage = '';
                    av.textContent = (t.initials || 'T');
                }

                // Syllabus
                const sNone = document.getElementById('pm-syllabus-none');
                const sLink = document.getElementById('pm-syllabus-link');
                if (p.syllabus) {
                    sNone.style.display = 'none';
                    sLink.style.display = 'inline-block';
                    sLink.href = '../' + p.syllabus;
                } else {
                    sNone.style.display = 'inline-block';
                    sLink.style.display = 'none';
                    sLink.removeAttribute('href');
                }

                document.getElementById('proposalModal').style.display = 'flex';
            })
            .catch(() => alert('Error loading proposal details.'));
    });
});

// Close modal
const pmOverlay = document.getElementById('proposalModal');
document.getElementById('pm-close').addEventListener('click', () => {
    pmOverlay.style.display = 'none';
});
pmOverlay.addEventListener('click', (e) => {
    if (e.target === pmOverlay) pmOverlay.style.display = 'none';
});

// Hidden form elements
const actionForm = document.getElementById('proposalActionForm');
const pafAction  = document.getElementById('paf-action');
const pafId      = document.getElementById('paf-id');

function submitProposalAction(action) {
    if (!currentProposalId) return;
    pafAction.value = action;
    pafId.value     = currentProposalId;
    actionForm.submit();
}

// Approve
document.getElementById('pm-approve').addEventListener('click', () => {
    if (!confirm('Approve this proposal?')) return;
    submitProposalAction('approve');
});

// Reject
document.getElementById('pm-reject').addEventListener('click', () => {
    if (!confirm('Reject this proposal?')) return;
    submitProposalAction('reject');
});
</script>

</body>
</html>
