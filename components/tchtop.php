<?php
date_default_timezone_set('Asia/Kathmandu');
include("../config/db.php");

// Redirect if not logged in as teacher
if (empty($_SESSION['teacher_id'])) {
    header("Location: ../login.php");
    exit();
}

$teacher_id = (int) $_SESSION['teacher_id'];

// Fetch teacher details
$name = "Teacher";
$username = "teacher";
$profile_pic = "";

if ($stmt = $conn->prepare("SELECT fullname, username, profile_pic FROM teachers WHERE teacher_id = ?")) {
    $stmt->bind_param("i", $teacher_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $fullname = trim($row['fullname']);
        $uname = trim($row['username']);
        $profile_pic = !empty($row['profile_pic']) ? $row['profile_pic'] : "";
        $name = $fullname !== "" ? $fullname : ($uname !== "" ? $uname : "Teacher");
        $username = $uname !== "" ? $uname : "teacher";
    }
    $stmt->close();
}

$time = date("g:ia");
$date = date("F jS, Y");
$avatar = strtoupper(substr($name, 0, 1));
?>

<div class="top-bar">
  <div class="time"><strong><?php echo $time; ?></strong> &nbsp; <?php echo $date; ?></div>
  <a href="tchprofile.php">
    <button class="profilebtn">
      <?php if (!empty($profile_pic)): ?>
        <div class="avatar">
          <img src="<?php echo $profile_pic; ?>" alt="Profile Picture" style="width:40px;height:40px;border-radius:50%;object-fit:cover;">
        </div>
      <?php else: ?>
        <div class="avatar" style="width:40px;height:40px;border-radius:50%;background:#5E60CE;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:bold;">
          <?php echo $avatar; ?>
        </div>
      <?php endif; ?>

      <div style="text-align:left;">
        <strong><?php echo $name; ?></strong><br>
        <small>@<?php echo $username; ?></small>
      </div>
    </button>
  </a>
</div>

<script>
  (function () {
    const timeEl = document.querySelector('.top-bar .time strong');
    const dateEl = document.querySelector('.top-bar .time');

    function ordinal(n){
      const s=["th","st","nd","rd"], v=n%100;
      return n + (s[(v-20)%10] || s[v] || s[0]);
    }

    function updateClock(){
      const now = new Date();

      const timeStr = new Intl.DateTimeFormat('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
        timeZone: 'Asia/Kathmandu'
      }).format(now).toLowerCase();

      const dateParts = new Intl.DateTimeFormat('en-US', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        timeZone: 'Asia/Kathmandu'
      }).formatToParts(now);

      const month = dateParts.find(p=>p.type==='month').value;
      const day   = parseInt(dateParts.find(p=>p.type==='day').value, 10);
      const year  = dateParts.find(p=>p.type==='year').value;
      const dateStr = `${month} ${ordinal(day)}, ${year}`;

      if (timeEl) timeEl.textContent = timeStr;

      if (dateEl) {
        const strong = dateEl.querySelector('strong');
        if (strong) {
          let n = strong.nextSibling;
          while (n) {
            const next = n.nextSibling;
            dateEl.removeChild(n);
            n = next;
          }
          dateEl.appendChild(document.createTextNode(' \u00A0 ' + dateStr));
        }
      }
    }

    updateClock();
    setInterval(updateClock, 1000);
  })();
</script>
