<?php
session_start();
include("../config/db.php");

if (empty($_SESSION['teacher_id'])) {
    header("Location: ../login.php");
    exit();
}

$assignment_id = (int)$_POST['assignment_id'];
$course_id     = (int)$_POST['course_id'];

if ($assignment_id <= 0) { die("Invalid assignment."); }

// Delete assignment
$stmt = $conn->prepare("DELETE FROM assignment WHERE assignment_id = ?");
$stmt->bind_param("i", $assignment_id);
$stmt->execute();
$stmt->close();

// Also delete student submissions belonging to this assignment
$conn->query("DELETE FROM assignment_submission WHERE assignment_id = $assignment_id");

header("Location: managecourse.php?course_id=" . $course_id);
exit();
