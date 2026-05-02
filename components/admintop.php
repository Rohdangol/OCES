<?php
if (session_status() === PHP_SESSION_NONE) session_start();
date_default_timezone_set('Asia/Kathmandu');
require_once __DIR__ . "/../config/db.php";

if (empty($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit();
}

$admin_id = (int)$_SESSION['admin_id'];

// Fetch admin details
$name = "Admin";
$username = "admin";
$profile_pic = "";

if ($stmt = $conn->prepare("SELECT fullname, username, profile_pic FROM admin WHERE admin_id = ?")) {
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $full = trim($row['fullname'] ?? '');
        $uname = trim($row['username'] ?? '');
        $pic = trim($row['profile_pic'] ?? '');

        $name = $full !== "" ? $full : ($uname !== "" ? $uname : "Admin");
        $username = $uname !== "" ? $uname : "admin";
        $profile_pic = $pic;
    }
    $stmt->close();
}

$time = date("g:ia");
$date = date("F jS, Y");
$avatar = strtoupper(substr($name, 0, 1));

/**
 * IMPORTANT FIX:
 * If your project is at http://localhost/OCES/
 * then image paths should be like: ../uploads/xxx.jpg (relative from /Admin pages)
 */
$profile_src = "";
if ($profile_pic !== "") {
    $p = trim($profile_pic);

    // most common values in DB: "../uploads/a.jpg" OR "uploads/a.jpg"
    if (str_starts_with($p, "../")) {
        $profile_src = $p;
    } elseif (str_starts_with($p, "/")) {
        // If your DB stores "/OCES/uploads/a.jpg" keep it
        $profile_src = $p;
    } else {
        // "uploads/a.jpg" -> "../uploads/a.jpg"
        $profile_src = "../" . ltrim($p, "/");
    }
}
?>

<div class="top-bar">
  <div class="time">
    <strong><?php echo htmlspecialchars($time); ?></strong>&nbsp;<?php echo htmlspecialchars($date); ?>
  </div>

  <a href="adminprofile.php" style="text-decoration:none;">
    <button class="profilebtn" type="button" style="display:flex;align-items:center;gap:10px;">
      <?php if ($profile_src !== ""): ?>
        <img
          src="<?php echo htmlspecialchars($profile_src); ?>"
          alt="Admin profile"
          style="width:40px;height:40px;border-radius:50%;object-fit:cover;display:block;"
          onerror="this.style.display='none'; const a=this.nextElementSibling; if(a){a.style.display='flex';}"
        />
      <?php endif; ?>

      <div
        class="avatar"
        style="width:40px;height:40px;border-radius:50%;background:#5E60CE;color:#fff;
               display:<?php echo $profile_src !== "" ? "none" : "flex"; ?>;
               align-items:center;justify-content:center;font-weight:bold;">
        <?php echo htmlspecialchars($avatar); ?>
      </div>

      <div style="text-align:left;">
        <strong><?php echo htmlspecialchars($name); ?></strong><br>
        <small>@<?php echo htmlspecialchars($username); ?></small>
      </div>
    </button>
  </a>
</div>
