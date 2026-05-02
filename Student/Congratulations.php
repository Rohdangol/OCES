<html>
    <head>
        <title>Course Completed!</title>
        <link rel="stylesheet" href="../Assets/CSS/style.css">
    </head>

    <body>
        <?php
        include("../components/sidebar.php");
        include("../components/stdtop.php");
        ?>
        <div class="fullcontainer">
                
                <img src="../Assets/Images/congrats.png" alt="Award Illustration" class="award-icon">
                

            <div class="completion-content">
                    <h1 class="completion-title">Congratulations!</h1>
                    <p class="completion-message">You've successfully completed the course.</p>
                    <p class="completion-submessage">Each step brings you closer to mastering your learning journey.</p>
                    
                    <p class="rate-course-text">Rate the course:</p>
                    <div class="star-rating">
                        <span class="star-icon">★</span>
                        <span class="star-icon">★</span>
                        <span class="star-icon">★</span>
                        <span class="star-icon empty">★</span>
                        <span class="star-icon empty">★</span>
                    </div>
                    
                    <a href="<?php echo $completion_data['download_link']; ?>" class="download-pdf-button">Download PDF</a>
                
            
        </div>

    </body>
</html>