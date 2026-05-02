<?php
session_start();
date_default_timezone_set('Asia/Kathmandu');
include("../config/db.php");

// Ensure admin login
if (empty($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit();
}

$admin_id = $_SESSION['admin_id'];
$success_msg = $error_msg = "";

/* -------------------- UPDATE Admin Info -------------------- */
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_profile'])) {
    $fullname = trim($_POST['fullname']);
    $email    = trim($_POST['email']);
    $phone    = trim($_POST['phone']);
    $password = trim($_POST['password']);

    if ($password === "") {
        $stmt = $conn->prepare("UPDATE admin SET fullname=?, email=?, phone=? WHERE admin_id=?");
        $stmt->bind_param("sssi", $fullname, $email, $phone, $admin_id);
    } else {
        // hash password later if needed
        $stmt = $conn->prepare("UPDATE admin SET fullname=?, email=?, phone=?, password=? WHERE admin_id=?");
        $stmt->bind_param("ssssi", $fullname, $email, $phone, $password, $admin_id);
    }

    if ($stmt->execute()) { 
        $success_msg = "Profile updated successfully!";
    } else {
        $error_msg = "Failed to update profile!";
    }
    $stmt->close();
}

/* -------------------- Profile Picture Upload -------------------- */
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['upload_pic'])) {
    if (!empty($_FILES['profile_pic']['name'])) {
        
        $target_dir = "../uploads/";
        if (!file_exists($target_dir)) {
            mkdir($target_dir, 0777, true);
        }

        $filename     = time() . "_" . basename($_FILES["profile_pic"]["name"]);
        $target_file  = $target_dir . $filename;
        $filetype     = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));
        $allowed      = ["jpg", "jpeg", "png", "gif"];

        if (in_array($filetype, $allowed)) {
            if (move_uploaded_file($_FILES["profile_pic"]["tmp_name"], $target_file)) {
                $stmt = $conn->prepare("UPDATE admin SET profile_pic=? WHERE admin_id=?");
                $stmt->bind_param("si", $target_file, $admin_id);
                $stmt->execute();
                $stmt->close();
                $success_msg = "Profile picture updated!";
            } else {
                $error_msg = "Failed to upload file!";
            }
        } else {
            $error_msg = "Only JPG, JPEG, PNG, or GIF allowed!";
        }
    } 
}

/* -------------------- Fetch Admin Data -------------------- */
$admin = [
    'fullname' => 'Admin',
    'username' => 'admin',
    'email'    => '',
    'phone'    => '',
    'avatar'   => '../Assets/Images/profile_illustration.png'
];

$sql = "SELECT fullname, username, email, phone, profile_pic FROM admin WHERE admin_id=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$res = $stmt->get_result();

if ($row = $res->fetch_assoc()) {
    $admin['fullname'] = !empty($row['fullname']) ? $row['fullname'] : 'Admin';
    $admin['username'] = !empty($row['username']) ? $row['username'] : 'admin';
    $admin['email']    = !empty($row['email']) ? $row['email'] : '';
    $admin['phone']    = !empty($row['phone']) ? $row['phone'] : '';
    $admin['avatar']   = !empty($row['profile_pic']) ? $row['profile_pic'] : '../Assets/Images/profile_illustration.png';
}
$stmt->close();
?>

<html>
<head>
    <title>Admin Profile</title>
    <link rel="stylesheet" href="../Assets/CSS/style.css">
</head>

<body style="margin-top:1%;">
    <?php include("../components/sidebar.php"); ?>

    <?php if ($success_msg): ?>
        <p class="msg" style="color:green;text-align:center;"><?php echo $success_msg; ?></p>
    <?php endif; ?>

    <?php if ($error_msg): ?>
        <p class="msg" style="color:red;text-align:center;"><?php echo $error_msg; ?></p>
    <?php endif; ?>

    
    <div class="ap-page">
        <div class="ap-card">
            <div class="ap-avatar-area">
                <div class="ap-avatar-ring">
                    <img src="<?php echo htmlspecialchars($admin['avatar']); ?>" alt="Admin avatar" class="ap-avatar-img">
                </div>
                <button class="ap-add-photo-btn" id="openPicModal" type="button" title="Change photo">+</button>
            </div>

            <h2 class="ap-name"><?php echo htmlspecialchars($admin['fullname']); ?></h2>
            <div class="ap-username">@<?php echo htmlspecialchars($admin['username']); ?></div>

            <?php if (!empty($admin['phone'])): ?>
                <div class="ap-phone"><?php echo htmlspecialchars($admin['phone']); ?></div>
            <?php endif; ?>

            <?php if (!empty($admin['email'])): ?>
                <div class="ap-email"><?php echo htmlspecialchars($admin['email']); ?></div>
            <?php endif; ?>

            <div class="ap-actions">
                <button class="ap-btn ap-edit" id="edit-btn" type="button">Edit Profile</button>
 
                <button class="ap-btn ap-logout" type="button" onclick="confirmLogout()">Log out</button>
            </div>
        </div>
    </div>


    <!-- Profile Picture Modal -->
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

    <!-- Edit Profile Modal -->
    <div id="editProfileModal" class="modal">
        <div class="modal-content">
            <span class="close" id="closeEditModal">&times;</span>
            <h3>Edit Profile</h3>
            <form method="POST" action="" class="modal-form">
                <input type="text" name="fullname" placeholder="Full Name" 
                    value="<?php echo $admin['fullname']; ?>" required>

                <input type="email" name="email" placeholder="Email" 
                    value="<?php echo $admin['email'] == 'Not Provided' ? '' : $admin['email']; ?>">

                <input type="text" name="phone" placeholder="Phone Number" 
                    value="<?php echo $admin['phone'] == 'Not Provided' ? '' : $admin['phone']; ?>">

                <input type="password" name="password" 
                    placeholder="New Password (leave blank for no change)">

                <button type="submit" name="update_profile" style="color:white; margin-top:15px;">Save Changes</button>
            </form>
        </div>
    </div>

  

    <script>
        // Pic Modal
        const picModal = document.getElementById('profilePicModal');
        const openPic = document.getElementById('openPicModal');
        const closePic = document.getElementById('closePicModal');

        openPic.onclick = () => { picModal.style.display = 'block'; }
        closePic.onclick = () => { picModal.style.display = 'none'; }

        // Edit Modal
        const editModal = document.getElementById('editProfileModal');
        const editBtn = document.getElementById('edit-btn');
        const closeEdit = document.getElementById('closeEditModal');

        editBtn.onclick = () => { editModal.style.display = 'block'; }
        closeEdit.onclick = () => { editModal.style.display = 'none'; }

        // Click outside to close
        window.onclick = (e) => {
            if (e.target === picModal) picModal.style.display = 'none';
            if (e.target === editModal) editModal.style.display = 'none';
        }

        function confirmLogout() {
  const ok = confirm("Are you sure you want to log out?");
  if (ok) {
    window.location.href = "../logout.php";
  }
}
    </script>
</body>
</html>
