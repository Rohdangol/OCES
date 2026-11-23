-- OCES (Online Course Enrollment System) - database schema
-- Rebuilt from the application code. Import this in phpMyAdmin (Import tab).

CREATE DATABASE IF NOT EXISTS oces_db CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE oces_db;

SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE admin (
  admin_id    INT AUTO_INCREMENT PRIMARY KEY,
  fullname    VARCHAR(100) NOT NULL DEFAULT '',
  username    VARCHAR(50)  NOT NULL UNIQUE,
  password    VARCHAR(255) NOT NULL,
  email       VARCHAR(100) DEFAULT NULL,
  phone       VARCHAR(20)  DEFAULT NULL,
  profile_pic VARCHAR(255) DEFAULT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE students (
  student_id  INT AUTO_INCREMENT PRIMARY KEY,
  fullname    VARCHAR(100) NOT NULL DEFAULT '',
  username    VARCHAR(50)  NOT NULL UNIQUE,
  password    VARCHAR(255) NOT NULL,
  email       VARCHAR(100) DEFAULT NULL,
  phone_no    VARCHAR(20)  DEFAULT NULL,
  profile_pic VARCHAR(255) DEFAULT NULL,
  status      VARCHAR(20)  NOT NULL DEFAULT 'Active',
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE teachers (
  teacher_id     INT AUTO_INCREMENT PRIMARY KEY,
  fullname       VARCHAR(100) NOT NULL DEFAULT '',
  username       VARCHAR(50)  NOT NULL UNIQUE,
  password       VARCHAR(255) NOT NULL,
  email          VARCHAR(100) DEFAULT NULL,
  specialization VARCHAR(100) DEFAULT NULL,
  profile_pic    VARCHAR(255) DEFAULT NULL,
  status         VARCHAR(20)  NOT NULL DEFAULT 'Active',
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE courses (
  course_id        INT AUTO_INCREMENT PRIMARY KEY,
  course_name      VARCHAR(150) NOT NULL,
  description      TEXT,
  category         VARCHAR(100) DEFAULT NULL,
  duration         VARCHAR(50)  DEFAULT NULL,
  level            VARCHAR(20)  NOT NULL DEFAULT 'Beginner',
  skills           TEXT DEFAULT NULL,
  status           VARCHAR(20)  NOT NULL DEFAULT 'Active',
  created_by       INT DEFAULT NULL,
  assigned_teacher INT DEFAULT NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE course_skills (
  skill_id    INT AUTO_INCREMENT PRIMARY KEY,
  course_id   INT NOT NULL,
  skill_text  VARCHAR(100) NOT NULL,
  skill_order TINYINT UNSIGNED DEFAULT 0,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT cs_course_fk FOREIGN KEY (course_id) REFERENCES courses(course_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE course_proposals (
  proposal_id    INT AUTO_INCREMENT PRIMARY KEY,
  teacher_id     INT NOT NULL,
  course_name    VARCHAR(150) NOT NULL,
  category       VARCHAR(100) DEFAULT NULL,
  duration       VARCHAR(50)  DEFAULT NULL,
  level          VARCHAR(20)  DEFAULT 'Beginner',
  description    TEXT,
  skills         TEXT,
  syllabus       VARCHAR(255) DEFAULT NULL,
  status         VARCHAR(20)  NOT NULL DEFAULT 'Pending',
  submitted_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (teacher_id)
) ENGINE=InnoDB;

CREATE TABLE student_course_status (
  id        INT AUTO_INCREMENT PRIMARY KEY,
  course_id INT NOT NULL,
  student_id INT NOT NULL,
  status    VARCHAR(20) NOT NULL DEFAULT 'ongoing',
  join_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (course_id), KEY (student_id)
) ENGINE=InnoDB;

CREATE TABLE enrollments (
  enrollment_id   INT AUTO_INCREMENT PRIMARY KEY,
  student_id      INT NOT NULL,
  course_id       INT NOT NULL,
  status          VARCHAR(20) NOT NULL DEFAULT 'Active',
  enrollment_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (student_id), KEY (course_id)
) ENGINE=InnoDB;

CREATE TABLE teaching_assignments (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  teacher_id    INT NOT NULL,
  course_id     INT NOT NULL,
  assigned_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE resources (
  resource_id INT AUTO_INCREMENT PRIMARY KEY,
  course_id   INT NOT NULL,
  file_name   VARCHAR(255) NOT NULL,
  file_type   VARCHAR(50)  DEFAULT NULL,
  file_path   VARCHAR(255) NOT NULL,
  uploaded_by INT DEFAULT NULL,
  upload_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (course_id)
) ENGINE=InnoDB;

CREATE TABLE assignment (
  assignment_id INT AUTO_INCREMENT PRIMARY KEY,
  course_id     INT NOT NULL,
  teacher_id    INT NOT NULL,
  title         VARCHAR(200) NOT NULL,
  description   TEXT,
  total_mark    INT NOT NULL DEFAULT 0,
  file_path     VARCHAR(255) DEFAULT NULL,
  due_date      DATETIME DEFAULT NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (course_id), KEY (teacher_id)
) ENGINE=InnoDB;

CREATE TABLE assignment_submission (
  submission_id  INT AUTO_INCREMENT PRIMARY KEY,
  assignment_id  INT NOT NULL,
  student_id     INT NOT NULL,
  submitted_file VARCHAR(255) DEFAULT NULL,
  submitted_at   DATETIME DEFAULT NULL,
  marks_obtained DECIMAL(6,2) DEFAULT NULL,
  remarks        TEXT DEFAULT NULL,
  status         VARCHAR(20) NOT NULL DEFAULT 'pending',
  KEY (assignment_id), KEY (student_id)
) ENGINE=InnoDB;

CREATE TABLE certificates (
  certificate_id INT AUTO_INCREMENT PRIMARY KEY,
  student_id     INT NOT NULL,
  course_id      INT NOT NULL,
  issue_date     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  issued_date    TIMESTAMP GENERATED ALWAYS AS (issue_date) STORED,
  certificate_code VARCHAR(50) DEFAULT NULL,
  KEY (student_id), KEY (course_id)
) ENGINE=InnoDB;

CREATE TABLE teacher_certificates (
  certificate_id   INT AUTO_INCREMENT PRIMARY KEY,
  teacher_id       INT NOT NULL,
  course_id        INT DEFAULT NULL,
  cert_title       VARCHAR(200) DEFAULT NULL,
  issued_by        VARCHAR(150) DEFAULT NULL,
  certificate_file VARCHAR(255) DEFAULT NULL,
  issued_date      DATE DEFAULT NULL,
  KEY (teacher_id)
) ENGINE=InnoDB;

CREATE TABLE todos (
  todo_id    INT AUTO_INCREMENT PRIMARY KEY,
  owner_type VARCHAR(20) NOT NULL,
  owner_id   INT NOT NULL,
  title      VARCHAR(255) NOT NULL,
  is_done    TINYINT(1) NOT NULL DEFAULT 0,
  position   INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (owner_type, owner_id)
) ENGINE=InnoDB;

CREATE TABLE course_chapters (
  chapter_id  INT AUTO_INCREMENT PRIMARY KEY,
  course_id   INT NOT NULL,
  title       VARCHAR(200) NOT NULL,
  description TEXT,
  points      INT NOT NULL DEFAULT 0,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (course_id)
) ENGINE=InnoDB;

CREATE TABLE chapter_resources (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  chapter_id INT NOT NULL,
  type       VARCHAR(50) DEFAULT NULL,
  title      VARCHAR(200) DEFAULT NULL,
  file_path  VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (chapter_id)
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- Default admin login (passwords are plain text in this app). Change after first login.
INSERT INTO admin (fullname, username, password, email)
VALUES ('System Admin', 'admin', 'admin123', 'admin@example.com');
