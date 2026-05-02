<?php

// Course and Task Data
$task_data = [
    'title' => 'Figma Basics',
    'instructor' => 'Ram Dangol',
    'date' => 'April 26th, 2025',
    'total_points' => 100,
    'description' => 'Dear Students, You are asked to read the provided notes & compete the following tasks:',
    'notes' => [
        'Basics Notes 1.1',
        'Basics Notes 1.2',
        'Basics Notes 1.3',
    ],
    'assignments' => [
        'Assignments'
    ],
    'progress_current' => 800,
    'progress_total' => 1000,
];

// Calculate percentage for progress bar
$progress_percent = ($task_data['progress_current'] / $task_data['progress_total']) * 100;

// Determine progress segment widths (e.g., 60% Approved, 20% Pending)
// For this example, let's assume Approved is 60% and Pending is 20% of the total 100% bar.
$approved_percent = 60; 
$pending_percent = $progress_percent - $approved_percent; // 80 - 60 = 20
$uncomplete_percent = 100 - $progress_percent; // 100 - 80 = 20

$active_page = 'taskpage';
?>

<html >
    <head>
        <title>Uploaded Courses</title>
        <link rel="stylesheet" href="../Assets/CSS/style.css">
    </head>
    <body>
        <?php
        include("../components/sidebar.php");
        include("../components/stdtop.php");
        ?>
        <div class="layout">
            <div class="container1">
                <div class="task-header">
                    <div class="task-icon-bg">
                        <img src="../Assets/Images/enrolled.png" alt="Task Icon" class="task-main-icon">
                    </div>
                    <div class="task-info">
                        <h1><?php echo $task_data['title']; ?></h1>
                        <p>By <?php echo $task_data['instructor']; ?> • <?php echo $task_data['date']; ?></p>
                    </div>
                    <div class="task-points">
                        <span class="heart-icon"><img src="../Assets/Images/hearticon.png"></span>
                        <p><?php echo $task_data['total_points']; ?> points</p>
                    </div>
                </div>
                <div class="task-desc">
                    <p class="task-description"><?php echo $task_data['description']; ?></p>
                    <div class="task-buttons-grid">
                        <?php foreach ($task_data['notes'] as $note): ?>
                            <button class="task-note-button"><?php echo $note; ?></button>
                        <?php endforeach; ?>
                        <?php foreach ($task_data['assignments'] as $assignment): ?>
                            <button class="task-assignment-button"><?php echo $assignment; ?></button>
                        <?php endforeach; ?>
                    </div>

                </div>

            </div>
            <div class="container2">
                <div class="sidebar-panel your-work-panel">
                    <h3>Your work</h3>
                    <form class="upl-form" action="upload.php" method="POST" enctype="multipart/form-data">
                        <input type="file" id="fileUpload" name="uploadedFile" hidden onchange="showFileName(this)">
                        <button type="button" class="action-button primary-btn" onclick="document.getElementById('fileUpload').click();">
                          + Add
                        </button>
                        <p id="fileName" class="file-name"></p>

                        <button type="submit" class="action-button secondary-btn">Mark as Complete</button>
                    </form>
                </div>
                
                <div class="sidebar-panel comments-panel">
                    <div class="sidebar-panel-header">
                        <img src="..//Assets/Images/comment.png"><h3>Comments</h3>
                    </div>
                    <div class="comment-section">
                        <div class="sides">
                            <input type="text" placeholder="Private Comment">
                            <img src="../Assets/Images/sent.png" class="sent">
                        </div>
                        <p>Add private comment to the teacher</p>
                    </div>
                    <div class="comment-section">
                        <div class="sides">
                        <input type="text" placeholder="Class Comment">
                        <img src="../Assets/Images/sent.png" class="sent">
                        </div>
                        <p>Add a class comment</p>
                    </div>
                </div>

                <div class="sidebar-panel progress-panel">
                    <h3>Your Progress</h3>
                    <div class="progress-bar-container">
                        <div class="progress-segment approved" style="width: <?php echo $approved_percent; ?>%;"></div>
                        <div class="progress-segment pending" style="width: <?php echo $pending_percent; ?>%;"></div>
                        <div class="progress-segment uncomplete" style="width: <?php echo $uncomplete_percent; ?>%;"></div>
                    </div>
                    <div class="progress-legend">
                        <div class="legend-item"><span class="dot approved-dot"></span> Approved</div>
                        <div class="legend-item"><span class="dot pending-dot"></span> Pending</div>
                        <div class="legend-item"><span class="dot uncomplete-dot"></span> Uncomplete</div>
                    </div>
                    <p class="progress-points">Your Points: <span><?php echo $task_data['progress_current']; ?>/<?php echo $task_data['progress_total']; ?></span></p>
                </div>

            </div>
        </div>
        </div>
    </body>
</html>