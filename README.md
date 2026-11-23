# OCES — Online Course Enrollment System

OCES is a local PHP/MySQL web app with three roles: **Admin**, **Teacher**, and **Student**. It uses HTML, CSS, JavaScript, PHP, `mysqli`, and a MySQL/MariaDB database.

## Quick setup (XAMPP on Windows)

1. Install a current **XAMPP for Windows** (PHP **8.0 or newer**).
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Copy this project folder into `htdocs` using the exact name:

   ```text
   C:\xampp\htdocs\OCES
   ```

   The final folder must be `C:\xampp\htdocs\OCES`, not `htdocs\OCES\OCES`.
4. Open phpMyAdmin:

   ```text
   http://localhost/phpmyadmin
   ```

5. Go to **Import**, choose:

   ```text
   C:\xampp\htdocs\OCES\database\oces_db.sql
   ```

   then click **Import**. This creates the `oces_db` database and all tables. Import it only once on a clean database; a second import can fail or duplicate the default admin.
6. Check `C:\xampp\htdocs\OCES\config\db.php`. The XAMPP defaults are:

   ```php
   $host = "localhost";
   $user = "root";
   $pass = "";
   $dbname = "oces_db";
   ```

   If you set a MySQL root password, change `$pass` to match it.
7. Open the app:

   ```text
   http://localhost/OCES/
   ```

   You can also open the entry point directly:

   ```text
   http://localhost/OCES/index.php
   ```

## Entry point and main URLs

| Page | URL | Purpose |
|---|---|---|
| Landing page / entry point | `http://localhost/OCES/index.php` | Login and Sign up buttons |
| Login | `http://localhost/OCES/login.php` | Role-based login |
| Sign up | `http://localhost/OCES/signup.php` | Student/teacher registration |
| Logout | `http://localhost/OCES/logout.php` | Clears the PHP session |

`index.php` is the normal entry point. Opening `http://localhost/OCES/` serves `index.php` automatically.

## Login

The default admin is created by the SQL file:

```text
Username: admin
Password: admin123
```

Change this password before using the app anywhere other than your own local machine.

Login behavior from `login.php`:

1. The form POSTs `uname` and `pass`.
2. The app looks up the username in this order: **students → teachers → admin**.
3. It compares the entered password with the stored password.
4. On success it sets session values and redirects:
   - Student → `Student/studentdashboard.php`
   - Teacher → `Teacher/teacherdashboard.php`
   - Admin → `Admin/admindashboard.php`
5. On failure it shows `Invalid username or password!`.

Usernames are unique **within each table**, so the same username can exist in more than one role. The student table is checked first.

> This project is a local demo: passwords are stored and compared as plain text, not hashed.

## Sign up

Open `http://localhost/OCES/signup.php`.

- Only **Student** and **Teacher** signup is available. There is no admin signup.
- Full name: 3–40 letters/spaces.
- Username: 4–20 characters, at least one letter; `@`, `.`, `_`, and `-` are allowed.
- Password: 6–30 characters, at least one letter and one number.
- Confirm password must match exactly.
- Duplicate usernames are checked in the selected role table only.
- The app inserts `fullname`, `username`, and `password` into either `students` or `teachers`.
- The database fills in the ID, `status = 'Active'`, and `created_at`.
- After registration you are redirected to the login page; you are not logged in automatically.

New students start with blank email, phone, and profile picture. A student must fill those in from the profile page before enrolling in a course.

## PHP and XAMPP requirements

Use a current XAMPP install. The app code itself needs:

- **PHP 8.0+** — the code uses PHP 8 functions such as `str_starts_with()`.
- **Apache** with PHP enabled.
- **MySQL/MariaDB** and PHP **`mysqli`**.
- **mysqlnd** — included in normal XAMPP builds; needed by `mysqli_stmt::get_result()`.
- **PHP sessions** — enabled by default; used for login and role state.
- **`mbstring`** — used by course title rendering.
- **`file_uploads = On`** — required for profile pictures, syllabi, resources, assignments, and submissions.

In XAMPP these are usually already enabled. If needed, open `apache\php\php.ini`, make sure these lines are uncommented, then restart Apache:

```ini
extension=mysqli
extension=mbstring
file_uploads=On
```

For large uploads, also adjust:

```ini
upload_max_filesize=64M
post_max_size=64M
```

`post_max_size` should be at least as large as `upload_max_filesize`.

### About GD, ZIP, and dompdf

- **GD and ZIP are not required for normal OCES operation.**
- `lib/dompdf/` is bundled in the project but **is not used by the current app pages**. No Composer install is needed.
- Certificate PDF download is done in the browser using `html2canvas` and `jsPDF` loaded from a CDN in `Student/download_certificate.php`. It needs JavaScript enabled and internet access to the CDN, or those scripts must be stored locally.
- If you later switch certificate generation to dompdf, its bundled manifest requires `ext-dom` and `ext-mbstring`; GD and ZIP are listed only as optional/dev extras.

## Upload folder permissions

These directories must be writable by Apache:

```text
C:\xampp\htdocs\OCES\uploads\
C:\xampp\htdocs\OCES\uploads\assignments\
C:\xampp\htdocs\OCES\uploads\resources\
C:\xampp\htdocs\OCES\uploads\submissions\
C:\xampp\htdocs\OCES\uploads\syllabus\
```

The PHP code tries to create them automatically with `mkdir()`, but that only works if PHP has permission. Under the default `C:\xampp\htdocs` install this is normally fine. If uploads fail, check that the folders are not read-only and that your Windows user can write to them.

## Main features by role

### Admin

- Dashboard with student/teacher/course counts, system updates, and a personal to-do list.
- Manage courses: add, edit, delete, assign a teacher, set level/status, upload a syllabus, and manage skills.
- Manage teachers: view profiles, assigned courses, teaching history, and delete teachers.
- Manage students: view profiles, enrolled courses, certificates, enrollment counts, and delete students.
- Review course proposals: open syllabi, approve or reject, and create/assign the approved course.
- Edit admin profile: name, email, phone, password, and profile picture.

### Teacher

- Dashboard with assigned-course/pending-proposal/enrolled-student counts, recent enrollments, and a personal to-do list.
- Browse unassigned courses, apply to teach them, and propose new courses with description, skills, and syllabus upload.
- View assigned courses with search and Active/Completed filters.
- Manage a course workspace: assignments, student submissions, grading with marks and remarks, course materials, skills, and enrolled students.
- Automatic student certificate issue when graded marks reach **80%** of the course total.
- Create assignments with optional file uploads.
- Upload course resources/documents.
- View students enrolled in the teacher's courses.
- View certificates issued for the teacher's courses and the teacher's own profile certificates.
- Edit teacher profile: name, username, email, specialization, password, and profile picture.

### Student

- Dashboard with enrolled/completed/certificate counts, recent courses, and a personal to-do list.
- Browse and search active courses, see "Most Picked" courses, and view course details.
- Enroll in courses after email, phone, and profile picture are set; duplicate enrollments are prevented.
- View enrolled courses with search and Active/Completed filters.
- Continue a course: view assignments, resources, instructor, progress, and marks.
- Upload assignment files and mark assignments complete.
- View resources grouped by enrolled course.
- View earned certificates and download a generated PDF certificate.
- Edit student profile: name, username, phone, email, password, and profile picture.

## Folder overview

| Folder | Contents |
|---|---|
| `Admin/`, `Teacher/`, `Student/` | Role-specific pages |
| `Assets/` | CSS and images |
| `components/` | Shared sidebar and top bars |
| `config/` | Database connection |
| `database/` | `oces_db.sql` schema and default admin |
| `uploads/` | User-uploaded files |
| `Includes/` | Empty legacy folder |
| `lib/dompdf/` | Bundled PDF library, currently unused by app pages |

## Known limitations

- Passwords are plain text; this is not production-grade security.
- Certificate PDF download depends on CDN scripts.
- Some UI controls are placeholders: the teacher assignment edit/delete endpoints have no normal UI button, student resource download buttons point to a missing `download_resource.php`, and `uploadedcourse.php` / `Congratulations.php` are static demo pages.
- The assignment due-date field is shown but is not saved by the current PHP code.
- Chapter data is stored and queried, but the student course page does not render a chapter UI.
