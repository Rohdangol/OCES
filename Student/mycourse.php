<?php
session_start();
include("../config/db.php");

if (empty($_SESSION['student_id'])) {
    header("Location: ../login.php");
    exit();
}

$student_id  = (int) $_SESSION['student_id'];
$active_page = 'mycourse';

// ---- Filters from GET ----
$q      = trim($_GET['q'] ?? '');
$status = strtolower(trim($_GET['status'] ?? 'all'));

if (!in_array($status, ['all', 'active', 'completed'], true)) {
    $status = 'all';
}

// small helper
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/*
 * MAIN QUERY
 * student_course_status = source of truth
 * teachers = LEFT JOIN to avoid hiding courses when assigned_teacher is NULL
 */
$sql = "
SELECT 
    c.course_name AS title,
    c.course_id AS course_id,
    scs.join_date,
    t.fullname AS instructor,
    scs.status AS scs_status
FROM student_course_status scs
JOIN courses c 
    ON c.course_id = scs.course_id
LEFT JOIN teachers t
    ON t.teacher_id = c.assigned_teacher
WHERE scs.student_id = ?
";

$params = [$student_id];
$types  = "i";

/* Status filter */
if ($status === 'active') {
    $sql .= " AND scs.status = ?";
    $params[] = 'ongoing';
    $types   .= "s";
} elseif ($status === 'completed') {
    $sql .= " AND scs.status = ?";
    $params[] = 'finished';
    $types   .= "s";
}

/* Search filter */
if ($q !== '') {
    $sql .= " AND (c.course_name LIKE ? OR t.fullname LIKE ?)";
    $like = "%{$q}%";
    $params[] = $like;
    $params[] = $like;
    $types   .= "ss";
}

/* Order newest first */
$sql .= " ORDER BY scs.join_date DESC";

$courses = [];

if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    $colors = ['#5E60CE', '#A0C4FF', '#FFC107'];

    while ($row = $result->fetch_assoc()) {
        $color     = $colors[array_rand($colors)];
        $icon_text = strtoupper(substr($row['title'], 0, 2));

        $displayStatus = ($row['scs_status'] === 'finished') ? 'completed' : 'active';
        $instructorName = $row['instructor'] ?? 'Not Assigned';

        $courses[] = [
            'id'         => (int)$row['course_id'],
            'title'      => $row['title'],
            'instructor' => $instructorName,
            'status'     => $displayStatus,
            'join_date'  => !empty($row['join_date']) ? date('M j, Y', strtotime($row['join_date'])) : 'N/A',
            'color'      => $color,
            'icon_text'  => $icon_text,
        ];
    }
    $stmt->close();
}

/* Stats */
$total_enrolled = 0;
$completed_courses = 0;

$sqlTotal = "SELECT COUNT(*) AS total FROM student_course_status WHERE student_id = ?";
if ($stmt = $conn->prepare($sqlTotal)) {
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $stmt->bind_result($total_enrolled);
    $stmt->fetch();
    $stmt->close();
}

$sqlCompleted = "SELECT COUNT(*) AS total FROM student_course_status WHERE student_id = ? AND status = 'finished'";
if ($stmt = $conn->prepare($sqlCompleted)) {
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $stmt->bind_result($completed_courses);
    $stmt->fetch();
    $stmt->close();
}

$active_courses = $total_enrolled - $completed_courses;
?>
<!DOCTYPE html>
<html>
<head>
    <title>My Courses</title>
    <link rel="stylesheet" href="../Assets/CSS/style.css">
</head>

<body>
    <?php include("../components/sidebar.php"); ?>
    <?php include("../components/stdtop.php"); ?>

    <div class="layout">
        <div class="container1">
            <div class="dashhead-all">
                <div style="font-family: Poppins;">
                    <label class="maintext">My Courses</label>
                </div>
            </div>

            <div class="filter-buttons">
                <button class="filter-btn <?php echo ($status==='all')?'active':''; ?>" data-status="all">Show all</button>
                <button class="filter-btn <?php echo ($status==='active')?'active':''; ?>" data-status="active">Active</button>
                <button class="filter-btn <?php echo ($status==='completed')?'active':''; ?>" data-status="completed">Completed</button>
            </div>

            <div class="course-list">
                <?php if (!empty($courses)): ?>
                    <?php foreach ($courses as $course): ?>
                        <div class="course-item">
                            <div class="course-icon" style="background-color: <?php echo $course['color']; ?>;">
                                <span class="icon-text"><?php echo e($course['icon_text']); ?></span>
                            </div>

                            <div class="course-details">
                                <h4><?php echo e($course['title']); ?></h4>
                                <p>Instructor: <?php echo e($course['instructor']); ?></p>
                                <p>Status: <b><?php echo e($course['status']); ?></b></p>
                                <p>Joined: <?php echo e($course['join_date']); ?></p>
                            </div>

                            <?php if ($course['status'] !== "completed") : ?>
                                <a href="continuecourse.php?course_id=<?php echo $course['id']; ?>">
                                    <button style="color:#fff;">Continue Learning</button>
                                </a>
                            <?php else: ?>
                                <a href="certificates.php?course_id=<?php echo $course['id']; ?>">
                                    <button style="color:#fff;">Show Certificate</button>
                                </a>
                            <?php endif; ?>

                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p>No courses found.</p>
                <?php endif; ?>
            </div>
        </div>

        <div class="container2">
            <div class="search-box">
                <span class="search-icon">
                    <img src="../Assets/Images/search.png" width="20" height="auto">
                </span>
                <input type="text" id="searchInput" placeholder="Search Enrolled Courses"
                       value="<?php echo e($q); ?>">
            </div>

            <div class="summary-stats-grid">
                <div class="summary-stat-box">
                    <div class="stat-number"><?php echo (int)$total_enrolled; ?></div>
                    <p>Total Enrolled</p>
                </div>
                <div class="summary-stat-box">
                    <div class="stat-number"><?php echo (int)$active_courses; ?></div>
                    <p>Ongoing</p>
                </div>
                <div class="summary-stat-box">
                    <div class="stat-number"><?php echo (int)$completed_courses; ?></div>
                    <p>Completed</p>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function () {
        const currentStatus = "<?php echo e($status); ?>";
        const searchBox = document.getElementById('searchInput');

        // Status filter buttons
        document.querySelectorAll('.filter-buttons .filter-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const newStatus = btn.dataset.status;
                const q = searchBox.value.trim();
                const url = new URL(window.location.href);

                url.searchParams.set('status', newStatus);
                if (q) url.searchParams.set('q', q); else url.searchParams.delete('q');

                window.location.href = url.toString();
            });
        });

        // Search (debounced + Enter)
        let typingTimer;
        searchBox.addEventListener('input', () => {
            clearTimeout(typingTimer);
            typingTimer = setTimeout(() => {
                const q = searchBox.value.trim();
                const url = new URL(window.location.href);

                if (q) url.searchParams.set('q', q); else url.searchParams.delete('q');
                url.searchParams.set('status', currentStatus);

                window.location.href = url.toString();
            }, 500);
        });

        searchBox.addEventListener('keydown', e => {
            if (e.key === 'Enter') {
                e.preventDefault();
                const q = searchBox.value.trim();
                const url = new URL(window.location.href);

                if (q) url.searchParams.set('q', q); else url.searchParams.delete('q');
                url.searchParams.set('status', currentStatus);

                window.location.href = url.toString();
            }
        });
    })();
    </script>
</body>
</html>
