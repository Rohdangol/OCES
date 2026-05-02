<?php
// Make sure session_start() is called in the parent page BEFORE including this file.

if (!isset($active_page)) {
    $active_page = 'home';
}

// Prefer explicit role from login, else infer from IDs as fallback.
$role = $_SESSION['role'] ?? null;
if (!$role) {
    if (!empty($_SESSION['teacher_id'])) {
        $role = 'teacher';
    } elseif (!empty($_SESSION['student_id'])) {
        $role = 'student';
    } elseif (!empty($_SESSION['admin_id'])) {
        $role = 'admin';
    } else {
        $role = 'student'; // safe fallback
    }
}

// Case-sensitive servers: keep path consistent
$ASSETS = '../Assets/Images';
?>
<div class="sidebar">
    <div class="brand"><img src="<?php echo $ASSETS; ?>/logo.png" alt="Logo"></div>

    <?php if ($role === 'teacher'): ?>
        <!-- ===== TEACHER SIDEBAR ===== -->
        <a href="teacherdashboard.php"
           class="<?php echo ($active_page === 'home') ? 'active' : ''; ?>">
            <img src="<?php echo $ASSETS; ?>/home.png" alt="">
            <span>Home</span>
        </a>

        <a href="mycourse.php"
           class="<?php echo ($active_page === 'mycourse') ? 'active' : ''; ?>">
            <img src="<?php echo $ASSETS; ?>/MyCourses.png" alt="">
            <span>Assigned Courses</span>
        </a>

        <a href="browse.php"
           class="<?php echo ($active_page === 'browse') ? 'active' : ''; ?>">
            <img src="<?php echo $ASSETS; ?>/browse.png" alt="">
            <span>Course Proposals</span>
        </a>

        <a href="#" onclick="confirmLogout(event)">
            <img src="<?php echo $ASSETS; ?>/logout.png" alt="">
            <span>Logout</span>
        </a>

    <?php elseif ($role === 'admin'): ?>
        <!-- ===== ADMIN SIDEBAR ===== -->
        <a href="admindashboard.php"
           class="<?php echo ($active_page === 'home') ? 'active' : ''; ?>">
            <img src="<?php echo $ASSETS; ?>/home.png" alt="">
            <span>Dashboard</span>
        </a>

        <a href="managecourses.php"
           class="<?php echo ($active_page === 'managecourses') ? 'active' : ''; ?>">
            <img src="<?php echo $ASSETS; ?>/MyCourses.png" alt="">
            <span>Courses</span>
        </a>

        <a href="manageteachers.php"
           class="<?php echo ($active_page === 'manageteachers') ? 'active' : ''; ?>">
            <img src="<?php echo $ASSETS; ?>/Teachers.png" alt="">
            <span>Teachers</span>
        </a>

        <a href="managestudents.php"
           class="<?php echo ($active_page === 'managestudents') ? 'active' : ''; ?>">
            <img src="<?php echo $ASSETS; ?>/Students.png" alt="">
            <span>Students</span>
        </a>

        <a href="manageproposals.php"
           class="<?php echo ($active_page === 'manageproposals') ? 'active' : ''; ?>">
            <img src="<?php echo $ASSETS; ?>/proposal.png" alt="">
            <span>Proposals</span>
        </a>

        <a href="#" onclick="confirmLogout(event)">
            <img src="<?php echo $ASSETS; ?>/logout.png" alt="">
            <span>Logout</span>
        </a>

    <?php else: ?>
        <!-- ===== STUDENT SIDEBAR ===== -->
        <a href="studentdashboard.php"
           class="<?php echo ($active_page === 'home') ? 'active' : ''; ?>">
            <img src="<?php echo $ASSETS; ?>/home.png" alt="">
            <span>Home</span>
        </a>

        <a href="mycourse.php"
           class="<?php echo ($active_page === 'mycourse') ? 'active' : ''; ?>">
            <img src="<?php echo $ASSETS; ?>/MyCourses.png" alt="">
            <span>My Course</span>
        </a>

        <a href="browse.php"
           class="<?php echo ($active_page === 'browse') ? 'active' : ''; ?>">
            <img src="<?php echo $ASSETS; ?>/browse.png" alt="">
            <span>Browse</span>
        </a>

        <a href="#" onclick="confirmLogout(event)">
            <img src="<?php echo $ASSETS; ?>/logout.png" alt="">
            <span>Logout</span>
        </a>
    <?php endif; ?>
</div>

<script>
function confirmLogout(event) {
    event.preventDefault();
    if (confirm("Are you sure you want to log out?")) {
        window.location.href = "../logout.php";
    }
}
</script>
