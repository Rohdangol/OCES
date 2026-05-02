<?php
date_default_timezone_set('Asia/Kathmandu');
include("../config/db.php");

// Redirect if not logged in
if (empty($_SESSION['student_id'])) {
    header("Location: ../login.php");
    exit();
}

$student_id = (int) $_SESSION['student_id'];

// Fetch student details
$name = "Student";
$username = "student";
$profile_pic = "";

if ($stmt = $conn->prepare("SELECT fullname, username, profile_pic FROM students WHERE student_id = ?")) {
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $fullname = trim($row['fullname']);
        $uname = trim($row['username']);
        $profile_pic = !empty($row['profile_pic']) ? $row['profile_pic'] : "";
        $name = $fullname !== "" ? $fullname : ($uname !== "" ? $uname : "Student");
        $username = $uname !== "" ? $uname : "student";
    }
    $stmt->close();
}

$time = date("g:ia");
$date = date("F jS, Y");
$avatar = strtoupper(substr($name, 0, 1));
?>

<div class="top-bar">
  <div class="time"><strong><?php echo $time; ?></strong> &nbsp; <?php echo $date; ?></div>
  <a href="stdprofile.php">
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
    // Select your existing elements (time is inside <strong>)
    const timeEl = document.querySelector('.top-bar .time strong');
    const dateEl = document.querySelector('.top-bar .time');

    // Helper for ordinal day (1st, 2nd, 3rd, 4th...)
    function ordinal(n){
      const s=["th","st","nd","rd"], v=n%100;
      return n + (s[(v-20)%10] || s[v] || s[0]);
    }

    function updateClock(){
      const now = new Date();

      // Force Asia/Kathmandu time on the client (even if user is elsewhere)
      const timeStr = new Intl.DateTimeFormat('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
        timeZone: 'Asia/Kathmandu'
      }).format(now).toLowerCase();

      // Build date string like "November 5th, 2025"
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

      // Update DOM
      if (timeEl) timeEl.textContent = timeStr;

      // Replace everything after the closing </strong> with the fresh date
      // Structure is: <div class="time"><strong>TIME</strong> &nbsp; DATE</div>
      if (dateEl) {
        const strong = dateEl.querySelector('strong');
        // Clear existing text nodes after <strong> and re-append "  DATE"
        if (strong) {
          // Remove all siblings after <strong>
          let n = strong.nextSibling;
          while (n) {
            const next = n.nextSibling;
            dateEl.removeChild(n);
            n = next;
          }
          // Add space + date
          dateEl.appendChild(document.createTextNode(' \u00A0 ' + dateStr));
        }
      }
    }

    updateClock();                 // initial
    setInterval(updateClock, 1000); // tick every second
  })();
</script>