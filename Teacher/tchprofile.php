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
$success_msg = $error_msg = "";

/* -------------------- UPDATE LOGIC -------------------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_profile'])) {
    $fullname       = trim($_POST['fullname']);
    $username       = trim($_POST['username']);
    $email          = trim($_POST['email']);
    $specialization = trim($_POST['specialization']);
    $password       = trim($_POST['password']);

    if ($password === '') {
        $stmt = $conn->prepare("
            UPDATE teachers 
            SET fullname = ?, username = ?, email = ?, specialization = ?
            WHERE teacher_id = ?
        ");
        $stmt->bind_param("ssssi", $fullname, $username, $email, $specialization, $teacher_id);
    } else {
        $stmt = $conn->prepare("
            UPDATE teachers 
            SET fullname = ?, username = ?, email = ?, specialization = ?, password = ?
            WHERE teacher_id = ?
        ");
        $stmt->bind_param("sssssi", $fullname, $username, $email, $specialization, $password, $teacher_id);
    }

    if ($stmt && $stmt->execute()) {
        $success_msg = "Profile updated successfully!";
    } else {
        $error_msg = "Failed to update profile!";
    }
    if ($stmt) $stmt->close();
}

/* -------------------- PROFILE PICTURE UPLOAD -------------------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['upload_pic'])) {
    if (!empty($_FILES['profile_pic']['name'])) {
        $target_dir = "../uploads/";
        if (!file_exists($target_dir)) {
            mkdir($target_dir, 0777, true);
        }

        $filename      = time() . "_" . basename($_FILES["profile_pic"]["name"]);
        $target_file   = $target_dir . $filename;
        $imageFileType = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));
        $allowed       = ["jpg", "jpeg", "png", "gif"];

        if (in_array($imageFileType, $allowed)) {
            if (move_uploaded_file($_FILES["profile_pic"]["tmp_name"], $target_file)) {
                $stmt = $conn->prepare("UPDATE teachers SET profile_pic=? WHERE teacher_id=?");
                $stmt->bind_param("si", $target_file, $teacher_id);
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

/* -------------------- Teacher info -------------------- */
$teacher_data = [
    'name'           => 'Teacher',
    'username'       => '@teacher',
    'email'          => 'Not Provided',
    'specialization' => 'Not Provided',
    'avatar_url'     => '../Assets/Images/profile_illustration.png'
];

if ($stmt = $conn->prepare("SELECT fullname, username, email, specialization, profile_pic FROM teachers WHERE teacher_id = ?")) {
    $stmt->bind_param("i", $teacher_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $fullname                    = trim($row['fullname']);
        $uname                       = trim($row['username']);
        $teacher_data['name']        = $fullname !== "" ? $fullname : ($uname !== "" ? $uname : "Teacher");
        $teacher_data['username']    = '@' . ($uname !== "" ? $uname : "teacher");
        $teacher_data['email']       = !empty($row['email']) ? $row['email'] : 'Not Provided';
        $teacher_data['specialization'] = !empty($row['specialization']) ? $row['specialization'] : 'Not Provided';
        $teacher_data['avatar_url']  = !empty($row['profile_pic']) ? $row['profile_pic'] : '../Assets/Images/profile_illustration.png';
    }
    $stmt->close();
}

/* -------------------- Stats -------------------- */
// Courses assigned
$assigned_courses = 0;
if ($stmt = $conn->prepare("SELECT COUNT(*) FROM courses WHERE assigned_teacher = ?")) {
    $stmt->bind_param("i", $teacher_id);
    $stmt->execute();
    $stmt->bind_result($assigned_courses);
    $stmt->fetch();
    $stmt->close();
}

// Pending proposals
$proposals_pending = 0;
if ($stmt = $conn->prepare("SELECT COUNT(*) FROM course_proposals WHERE teacher_id = ? AND status = 'Pending'")) {
    $stmt->bind_param("i", $teacher_id);
    $stmt->execute();
    $stmt->bind_result($proposals_pending);
    $stmt->fetch();
    $stmt->close();
}

// Total proposals
$proposals_total = 0;
if ($stmt = $conn->prepare("SELECT COUNT(*) FROM course_proposals WHERE teacher_id = ?")) {
    $stmt->bind_param("i", $teacher_id);
    $stmt->execute();
    $stmt->bind_result($proposals_total);
    $stmt->fetch();
    $stmt->close();
}

/* -------------------- Teacher Certificates -------------------- */
$certificates = [];
$sqlCert = "
    SELECT 
        tc.certificate_id,
        COALESCE(NULLIF(c.course_name,''), tc.cert_title) AS title,
        tc.issued_by,
        tc.certificate_file,
        tc.issued_date
    FROM teacher_certificates tc
    LEFT JOIN courses c ON c.course_id = tc.course_id
    WHERE tc.teacher_id = ?
    ORDER BY tc.issued_date DESC
    LIMIT 10
";
if ($stmt = $conn->prepare($sqlCert)) {
    $stmt->bind_param("i", $teacher_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $certificates[] = $row;
    }
    $stmt->close();
}
$sqlCount = "SELECT COUNT(*) AS total FROM teacher_certificates WHERE teacher_id = ?";
if ($stmt = $conn->prepare($sqlCount)) {
    $stmt->bind_param("i", $teacher_id);
    $stmt->execute();
    $stmt->bind_result($total_certificates);
    $stmt->fetch();
    $stmt->close();
}

?>
<html>
<head>
    <title>Teacher Profile</title>
    <link rel="stylesheet" href="../Assets/CSS/style.css">
</head>

<body style="margin-top: 1%;">
    <?php include("../components/sidebar.php"); ?>

    <?php if ($success_msg): ?>
        <p class="msg" style="color:green;text-align:center;"><?php echo $success_msg; ?></p>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <p class="msg" style="color:red;text-align:center;"><?php echo $error_msg; ?></p>
    <?php endif; ?>

    <div class="layout">
        <div class="container2">
            <div class="profile-avatar-wrapper">
                <img src="<?php echo $teacher_data['avatar_url']; ?>" alt="Teacher Avatar" class="profile-avatar-img">
            </div>
            <!-- Same ID pattern as student page -->
            <button class="add-photo-btn" id="openPicModal">+</button>
        </div>

        <div class="container1">
            <div class="profile-header-card">
                <div class="profile-info-details">
                    <h1><?php echo htmlspecialchars($teacher_data['name']); ?></h1>
                    <p class="profile-username"><?php echo htmlspecialchars($teacher_data['username']); ?></p>
                    <p class="profile-phone"><?php echo htmlspecialchars($teacher_data['email']); ?></p>
                    <p class="profile-phone"><?php echo htmlspecialchars($teacher_data['specialization']); ?></p>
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
                    <a href="Certificates.php" class="view-more">View More</a>
                </div>
                <div class="certificate-list">
                    <?php if (!empty($certificates)): ?>
                        <?php foreach ($certificates as $cert): ?>
                            <div class="certificate-item">
                                <div class="cert-details">
                                    <h4><?php echo htmlspecialchars($cert['title']); ?></h4>
                                    <p>
                                        Issued by <?php echo htmlspecialchars($cert['issued_by']); ?> ·
                                        <?php echo date("M j, Y", strtotime($cert['issued_date'])); ?>
                                    </p>
                                </div>

                                <?php if (!empty($cert['certificate_file'])): ?>
                                    <a href="<?php echo htmlspecialchars($cert['certificate_file']); ?>"
                                       download
                                       class="download-cert-btn"
                                       style="display:inline-block;text-decoration:none;">
                                        Download
                                    </a>
                                <?php else: ?>
                                    <button class="download-cert-btn" disabled title="No file attached">
                                        Download
                                    </button>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p style="font-size:14px;color:#777;">No certificates found.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="container2">
            <div class="stat-box">
                <h3>Courses Assigned</h3>
                <div class="stat-sides">
                    <label class="maintext" style="color:black;"><?php echo $assigned_courses; ?></label>
                    <img src="../Assets/Images/enrolled.png" width="50px">
                </div>
            </div>
            <div class="stat-box">
                <h3>Pending Proposals</h3>
                <div class="stat-sides">
                    <label class="maintext" style="color:black;"><?php echo $proposals_pending; ?></label>
                    <img src="../Assets/Images/completed.png" width="50px">
                </div>
            </div>

        </div>
    </div>

    <!-- Modal for profile picture (same structure as student page) -->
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

    <!-- Modal for editing profile info (copied style from student page) -->
    <div id="editProfileModal" class="modal">
        <div class="modal-content">
            <span class="close" id="closeEditModal">&times;</span>
            <h3>Edit Profile</h3>
            <form method="POST" action="" class="modal-form">
                <input type="text" name="fullname" placeholder="Full Name"
                       value="<?php echo htmlspecialchars($teacher_data['name']); ?>" required>
                <input type="text" name="username" placeholder="Username"
                       value="<?php echo htmlspecialchars(ltrim($teacher_data['username'], '@')); ?>" required>
                <input type="email" name="email" placeholder="Email"
                       value="<?php echo htmlspecialchars($teacher_data['email'] === 'Not Provided' ? '' : $teacher_data['email']); ?>">
                <input type="text" name="specialization" placeholder="Specialization"
                       value="<?php echo htmlspecialchars($teacher_data['specialization'] === 'Not Provided' ? '' : $teacher_data['specialization']); ?>">
                <input type="password" name="password" placeholder="New Password (leave blank to keep current)">
                <button type="submit" name="update_profile" style="color:white; margin-top:15px;">Save Changes</button>
            </form>
        </div>
    </div>

    <script>
        // ----- Profile picture modal (same behavior as student page) -----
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
