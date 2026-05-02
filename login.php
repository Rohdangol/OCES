<?php
session_start();
include("config/db.php");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST['uname'] ?? '');
    $password = trim($_POST['pass'] ?? '');

    // Helper: attempt login against a table
    function login_attempt(mysqli $conn, string $table, string $username, string $password) {
        $id_col = [
            'students' => 'student_id',
            'teachers' => 'teacher_id',
            'admin'    => 'admin_id'
        ][$table];

        $stmt = $conn->prepare("SELECT $id_col AS id, username, password FROM $table WHERE username = ?");
        if (!$stmt) return [false, null];

        $stmt->bind_param("s", $username);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!$row) return [false, null];

        // Plaintext check (matches your current DB). If you move to hashes:
        // if (password_verify($password, $row['password'])) { ... }
        if ($password === $row['password']) {
            return [true, $row['id']];
        }
        return [false, null];
    }

    // 1) Try Student
    [$ok, $id] = login_attempt($conn, 'students', $username, $password);
    if ($ok) {
        $_SESSION['username']   = $username;
        $_SESSION['role']       = 'student';
        $_SESSION['student_id'] = (int)$id;   // <-- ID set before header
        header("Location: student/studentdashboard.php");
        exit();
    }

    // 2) Try Teacher
    [$ok, $id] = login_attempt($conn, 'teachers', $username, $password);
    if ($ok) {
        $_SESSION['username']   = $username;
        $_SESSION['role']       = 'teacher';
        $_SESSION['teacher_id'] = (int)$id;   // <-- ID set before header
        header("Location: teacher/teacherdashboard.php");
        exit();
    }

    // 3) Try Admin
    [$ok, $id] = login_attempt($conn, 'admin', $username, $password);
    if ($ok) {
        $_SESSION['username'] = $username;
        $_SESSION['role']     = 'admin';
        $_SESSION['admin_id'] = (int)$id;     // <-- ID set before header
        header("Location: admin/admindashboard.php");
        exit();
    }

    // If none matched
    echo "<script>alert('Invalid username or password!');</script>";
}
?>


<html>
    <head>
        <title>Login</title>
        <link rel="stylesheet" href="assets/css/style.css">
        <meta name="viewport" content="width=device-width, initial-scale=1">
    </head>

    <body class="bg">
        <div style="margin-top: 9%;">
            <div class="logimg">
            <img src="assets/Images/studentleft.png" class="studentleft">
            <form class="auth-form2" method="POST">
                    <label class="headtext">Welcome Back!</label>
                    <label class="field">
                        Username:
                        <input type="text" id="uname" name="uname" placeholder="Enter your username:" required>
                    </label>
                    
                    <label class="field">
                        Password:
                        <input type="password" id="pass" name="pass" placeholder="Enter your password:" required>
                    </label>
                    <br>
                    
                    <label class="field" style="margin: 0 30%;">
                        <button class="button1" type= "submit" style="color: white;">Login</button>
                    </label>

                    <label class="field">
                        <a href="signup.php" style="color: white; text-align:center">Don't have an account? Sign up</a>
                    </label>
                    
            </form>
            <img src="assets/Images/studentright.png" class="studentright">

            </div>

    <footer>
        <div class="footer">© 2025 Online Course Enrollment System | All Rights Reserved</div>
    </footer>
    </body>
</html>