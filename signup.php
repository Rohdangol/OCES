<?php
include("config/db.php");

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $fullname = mysqli_real_escape_string($conn, $_POST['fname']);
    $username = $_POST['uname'];
    $password = $_POST['pass'];
    $confirm  = $_POST['confirm'];
    $role     = $_POST['role'];

    // ✅ Full Name validation (letters + spaces only)
    if (!preg_match('/^[A-Za-z ]{3,40}$/', $fullname)) {
        echo "<script>alert('Full Name must contain letters only.');</script>";
        exit();
    }

    // ✅ Username validation
    // 4-20 chars, letters/numbers/symbols allowed
    // Must contain at least ONE letter
    if (!preg_match('/^(?=.*[A-Za-z])[A-Za-z0-9@._-]{4,20}$/', $username)) {
        echo "<script>alert('Username must be 4-20 characters and include at least one letter.');</script>";
        exit();
    }

    // ✅ Password validation
    // 6-30 chars
    // Must contain at least one letter AND one number
    if (!preg_match('/^(?=.*[A-Za-z])(?=.*[0-9])[A-Za-z0-9@._!#$%^&*()-]{6,30}$/', $password)) {
        echo "<script>alert('Password must be 6-30 characters and include at least one letter and one number.');</script>";
        exit();
    }

    // ✅ Password match
    if ($password !== $confirm) {
        echo "<script>alert('Passwords do not match!');</script>";
        exit();
    }

    $table = ($role === "student") ? "students" : "teachers";

    // Escape username before query
    $username = mysqli_real_escape_string($conn, $username);

    $checkUser = "SELECT 1 FROM `$table` WHERE `username`='$username' LIMIT 1";
    $checkResult = mysqli_query($conn, $checkUser);

    if (!$checkResult) {
        die("Query Error: " . mysqli_error($conn));
    }

    if (mysqli_num_rows($checkResult) > 0) {
        echo "<script>alert('Username already exists!');</script>";
        exit();
    }



    $sql = "INSERT INTO `$table` (`fullname`, `username`, `password`)
            VALUES ('$fullname', '$username', '$password')";

    if (mysqli_query($conn, $sql)) {
        echo "<script>
                alert('Registration successful!');
                window.location='login.php';
              </script>";
        exit();
    } else {
        echo "<script>alert('Error: " . mysqli_error($conn) . "');</script>";
    }
}
?>


<!DOCTYPE html>
<html>
<head>
    <title>Sign up</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>

<body class="bg">
<div style="margin-top: 9%;">
    <div class="logimg">
        <img src="assets/Images/studentleft.png" class="studentleft">

        <form class="auth-form" method="POST">

            <label class="headtext">Sign up!</label>

            <label class="field">
                Full Name:
                <input type="text" name="fname"
                       placeholder="Enter your full name:"
                       required minlength="3" maxlength="40"
                       pattern="[A-Za-z ]{3,40}"
                       title="Full name must contain letters only.">
            </label>

            <input type="text" name="uname"
       placeholder="Enter your username:"
       required minlength="4" maxlength="20"
       pattern="(?=.*[A-Za-z])[A-Za-z0-9@._-]{4,20}"
       title="4-20 characters. Must include at least one letter.">

<input type="password" name="pass"
       placeholder="Enter your password:"
       required minlength="6" maxlength="30"
       pattern="(?=.*[A-Za-z])(?=.*[0-9])[A-Za-z0-9@._!#$%^&*()-]{6,30}"
       title="6-30 characters. Must include at least one letter and one number.">

<input type="password" name="confirm"
       placeholder="Confirm your password:"
       required minlength="6" maxlength="30"
       pattern="(?=.*[A-Za-z])(?=.*[0-9])[A-Za-z0-9@._!#$%^&*()-]{6,30}">


            <label class="field">
                <a href="login.php" style="color: white; text-align:center">
                    Already have an account? Login
                </a>
            </label>

            <div class="toggle-buttons" style="margin:10px 0;">
                <input type="radio" id="student" name="role" value="student" checked>
                <label for="student">Student</label>

                <input type="radio" id="teacher" name="role" value="teacher">
                <label for="teacher">Teacher</label>
            </div>

            <button type="submit" class="button1" style="color: white;">
                Sign up
            </button>

        </form>

        <img src="assets/Images/studentright.png" class="studentright">
    </div>
</div>

<footer>
    <div class="footer">
        © 2025 Online Course Enrollment System | All Rights Reserved
    </div>
</footer>

</body>
</html>
