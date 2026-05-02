<?php
session_start();
date_default_timezone_set('Asia/Kathmandu');
include("../config/db.php");

if (empty($_SESSION['student_id'])) {
    header("Location: ../login.php");
    exit();
}

$student_id  = (int) $_SESSION['student_id'];
$success_msg = $error_msg = "";

/* ---------- Helper ---------- */
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* -------------------- UPDATE LOGIC -------------------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_profile'])) {
    $fullname = trim($_POST['fullname']);
    $username = trim($_POST['username']);
    $phone    = trim($_POST['phone']);
    $email    = trim($_POST['email']);
    $password = trim($_POST['password']);

    if ($password === '') {
        $stmt = $conn->prepare("
            UPDATE students 
            SET fullname = ?, username = ?, phone_no = ?, email = ?
            WHERE student_id = ?
        ");
        $stmt->bind_param("ssssi", $fullname, $username, $phone, $email, $student_id);
    } else {
        // NOTE: for production, hash this
        $stmt = $conn->prepare("
            UPDATE students 
            SET fullname = ?, username = ?, phone_no = ?, email = ?, password = ?
            WHERE student_id = ?
        ");
        $stmt->bind_param("sssssi", $fullname, $username, $phone, $email, $password, $student_id);
    }

    if ($stmt->execute()) {
        $success_msg = "Profile updated successfully!";
    } else {
        $error_msg = "Failed to update profile!";
    }
    $stmt->close();
}

/* -------------------- PROFILE PICTURE UPLOAD -------------------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['upload_pic'])) {
    if (!empty($_FILES['profile_pic']['name'])) {
        $target_dir = "../uploads/";
        if (!file_exists($target_dir)) {
            mkdir($target_dir, 0777, true);
        }

        $filename      = time() . "_" . basename($_FILES["profile_pic"]["name"]);
        $target_file   = $target_dir . $filename;         // e.g. ../uploads/xxxx.png
        $imageFileType = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));
        $allowed       = ["jpg", "jpeg", "png", "gif"];

        if (in_array($imageFileType, $allowed)) {
            if (move_uploaded_file($_FILES["profile_pic"]["tmp_name"], $target_file)) {
                $stmt = $conn->prepare("UPDATE students SET profile_pic=? WHERE student_id=?");
                $stmt->bind_param("si", $target_file, $student_id);
                $stmt->execute();
                $stmt->close();
                $success_msg = "Profile picture updated!";
            } else {
                $error_msg = "Failed to upload file!";
            }
        } else {
            $error_msg = "Only JPG, JPEG, PNG, or GIF allowed!";
        }
    } else {
        $error_msg = "Please choose a file!";
    }
}

/* -------------------- Student info -------------------- */
$student_data = [
    'name'       => 'Student',
    'username'   => '@student',
    'phone'      => '',
    'email'      => '',
    'avatar_url' => '../Assets/Images/profile_illustration.png'
];

if ($stmt = $conn->prepare("SELECT fullname, username, phone_no, email, profile_pic FROM students WHERE student_id = ? LIMIT 1")) {
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $fullname = trim((string)$row['fullname']);
        $uname    = trim((string)$row['username']);

        $student_data['name']       = $fullname !== "" ? $fullname : ($uname !== "" ? $uname : "Student");
        $student_data['username']   = '@' . ($uname !== "" ? $uname : "student");
        $student_data['phone']      = !empty($row['phone_no']) ? $row['phone_no'] : '';
        $student_data['email']      = !empty($row['email'])    ? $row['email']    : '';
        $student_data['avatar_url'] = !empty($row['profile_pic']) ? $row['profile_pic'] : '../Assets/Images/profile_illustration.png';
    }
    $stmt->close();
}

/* -------------------- Stats (use student_course_status) -------------------- */
$total_courses       = 0;
$courses_completed   = 0;
$certificates_earned = 0;

// total enrolled
if ($stmt = $conn->prepare("SELECT COUNT(*) FROM student_course_status WHERE student_id = ?")) {
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $stmt->bind_result($total_courses);
    $stmt->fetch();
    $stmt->close();
}

// completed = finished
if ($stmt = $conn->prepare("SELECT COUNT(*) FROM student_course_status WHERE student_id = ? AND status = 'finished'")) {
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $stmt->bind_result($courses_completed);
    $stmt->fetch();
    $stmt->close();
}

// certificates count
if ($stmt = $conn->prepare("SELECT COUNT(*) FROM certificates WHERE student_id = ?")) {
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $stmt->bind_result($certificates_earned);
    $stmt->fetch();
    $stmt->close();
}

/* -------------------- Certificates -------------------- */
$certificates = [];
$sql = "
    SELECT c.certificate_id, co.course_name AS title,
           COALESCE(NULLIF(t.fullname,''), NULLIF(t.username,''),'N/A') AS instructor
    FROM certificates c
    JOIN courses co ON co.course_id = c.course_id
    LEFT JOIN teachers t ON co.assigned_teacher = t.teacher_id
    WHERE c.student_id = ?
    ORDER BY c.issue_date DESC
    LIMIT 3
";
if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $certificates[] = $row;
    }
    $stmt->close();
}

/* -------------------- Active Page -------------------- */
$active_page = 'profile';
?>
<html>
<head>
    <title>Student Profile</title>
    <link rel="stylesheet" href="../Assets/CSS/style.css">
</head>

<body style="margin-top: 1%;">
    <?php include("../components/sidebar.php"); ?>

    <?php if ($success_msg): ?>
        <p class="msg" style="color:green;text-align:center;"><?php echo h($success_msg); ?></p>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <p class="msg" style="color:red;text-align:center;"><?php echo h($error_msg); ?></p>
    <?php endif; ?>

    <div class="layout">
        <div class="container2">
            <div class="profile-avatar-wrapper">
                <img src="<?php echo h($student_data['avatar_url']); ?>" alt="Student Avatar" class="profile-avatar-img">
            </div>
            <button class="add-photo-btn" id="openPicModal">+</button>
        </div>

        <div class="container1">
            <div class="profile-header-card">
                <div class="profile-info-details">
                    <h1><?php echo h($student_data['name']); ?></h1>
                    <p class="profile-username"><?php echo h($student_data['username']); ?></p>
                    <?php if ($student_data['phone'] !== ''): ?>
                        <p class="profile-phone"><?php echo h($student_data['phone']); ?></p>
                    <?php endif; ?>
                    <?php if ($student_data['email'] !== ''): ?>
                        <p class="profile-phone"><?php echo h($student_data['email']); ?></p>
                    <?php endif; ?>
                </div>

                <div class="profile-actions-buttons">
                    <button class="action-btn edit-btn" id="edit-btn">Edit Profile</button>
                    <button class="action-btn logout-btn" id="logout-btn">Log out</button>
                </div>
            </div>
        </div>
    </div>

    <div class="layout">
        <div class="container1">
            <div class="certificates-section">
                <div class="certificates-header">
                    <h3>My Certificates</h3>
                    <a href="certificates.php" class="view-more">View More</a>
                </div>
                <div class="certificate-list">
                    <?php if (!empty($certificates)): ?>
                        <?php foreach ($certificates as $cert): ?>
                            <div class="certificate-item">
                                <div class="cert-details">
                                    <h4><?php echo h($cert['title']); ?></h4>
                                    <p>By <?php echo h($cert['instructor']); ?></p>
                                </div>
                                <button class="download-cert-btn">Download PDF</button>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p style="font-size: 14px; color: #777;">No certificates found.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="container2">
            <div class="stat-box">
                <h3>Total Enrolled Courses</h3>
                <div class="stat-sides">
                    <label class="maintext" style="color: #333333"><?php echo (int)$total_courses; ?></label>
                    <img src="../Assets/Images/enrolled.png" width="50px">
                </div>
            </div>
            <div class="stat-box">
                <h3>Courses Completed</h3>
                <div class="stat-sides">
                    <label class="maintext" style="color: #333333"><?php echo (int)$courses_completed; ?></label>
                    <img src="../Assets/Images/completed.png" width="50px">
                </div>
            </div>
            <div class="stat-box">
                <h3>Certificates Earned</h3>
                <div class="stat-sides">
                    <label class="maintext" style="color: #333333"><?php echo (int)$certificates_earned; ?></label>
                    <img src="../Assets/Images/certiearned.png" width="50px">
                </div>
            </div>
        </div>
    </div>

    <!-- Modal for profile picture -->
    <div id="profilePicModal" class="modal">
        <div class="modal-content">
            <span class="close" id="closePicModal">&times;</span>
            <h3>Update Profile Picture</h3>
            <form method="POST" enctype="multipart/form-data">
                <input type="file" name="profile_pic" accept="image/*" required><br><br>
                <button type="submit" name="upload_pic" style="color:white;">Upload</button>
            </form>
        </div>
    </div>

    <!-- Modal for editing profile info -->
    <div id="editProfileModal" class="modal">
        <div class="modal-content">
            <span class="close" id="closeEditModal">&times;</span>
            <h3>Edit Profile</h3>
            <form method="POST" action="" class="modal-form">
                <input type="text" name="fullname" placeholder="Full Name"
                       value="<?php echo h($student_data['name']); ?>" required>
                <input type="text" name="username" placeholder="Username"
                       value="<?php echo h(ltrim($student_data['username'], '@')); ?>" required>
                <input type="text" name="phone" placeholder="Phone Number"
                       value="<?php echo h($student_data['phone']); ?>">
                <input type="email" name="email" placeholder="Email"
                       value="<?php echo h($student_data['email']); ?>">
                <input type="password" name="password" placeholder="New Password (leave blank to keep current)">
                <button type="submit" name="update_profile" style="color:white; margin-top:15px;">Save Changes</button>
            </form>
        </div>
    </div>

    <script>
        // ----- Profile picture modal -----
        const picModal   = document.getElementById('profilePicModal');
        const openPicBtn = document.getElementById('openPicModal');
        const closePic   = document.getElementById('closePicModal');

        openPicBtn.onclick = () => { picModal.style.display = 'block'; };
        closePic.onclick   = () => { picModal.style.display = 'none'; };

        // ----- Edit profile modal -----
        const editModal   = document.getElementById('editProfileModal');
        const editBtn     = document.getElementById('edit-btn');
        const closeEdit   = document.getElementById('closeEditModal');

        editBtn.onclick   = () => { editModal.style.display = 'block'; };
        closeEdit.onclick = () => { editModal.style.display = 'none'; };

        // Close modals when clicking outside
        window.onclick = (e) => {
            if (e.target === picModal)  picModal.style.display = 'none';
            if (e.target === editModal) editModal.style.display = 'none';
        };

        // ----- Logout confirm -----
        const logoutBtn = document.getElementById('logout-btn');
        logoutBtn.addEventListener('click', () => {
            if (confirm('Are you sure you want to log out?')) {
                window.location.href = '../logout.php';
            }
        });
    </script>
</body>
</html>
