<?php
session_start();
include("../config/db.php");

if (empty($_SESSION['teacher_id'])) {
    header("Location: ../login.php");
    exit();
}

$assignment_id = (int)$_POST['assignment_id'];
$course_id     = (int)$_POST['course_id'];
$title         = trim($_POST['title']);
$description   = trim($_POST['description']);
$total_mark    = (int)$_POST['total_mark'];

if ($assignment_id <= 0) { die("Invalid assignment."); }

$stmt = $conn->prepare("
    UPDATE assignment
    SET title = ?, description = ?, total_mark = ?
    WHERE assignment_id = ?
");
$stmt->bind_param("ssii", $title, $description, $total_mark, $assignment_id);
$stmt->execute();
$stmt->close();

header("Location: managecourse.php?course_id=" . $course_id);
exit();
