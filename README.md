# Campus Academic Consultation Scheduling and Queue Management System

Team Bangan · BSIT 3C

A PHP and MySQL web application for managing instructor consultation availability, student appointment requests, consultation-day queues, attendance, outcome notes, and administrative reports.

## Requirements

- Windows, macOS, or Linux
- XAMPP (Apache, PHP, and MySQL/MariaDB) or an equivalent PHP/MySQL stack
- PHP 8.x recommended
- A modern web browser

## Installation (XAMPP)

1. Install and start **Apache** and **MySQL** from the XAMPP Control Panel.
2. Copy the `campus_consultation2` folder into XAMPP's `htdocs` directory.
3. Open phpMyAdmin at `http://localhost/phpmyadmin`.
4. Create a database named `campus_consultation_db` (collation `utf8mb4_general_ci` is suitable).
5. Select the database and import `database/campus_consultation_db.sql`.
6. Open `app/config/database.php` and verify the local connection values. The default XAMPP configuration in this repository uses host `localhost`, database `campus_consultation_db`, username `root`, and an empty password. Change these values if your local MySQL setup differs.
7. Visit `http://localhost/campus_consultation2/app/login.php`.

## Demo accounts

All accounts in the included SQL file are synthetic demo accounts. The password for each is:

`Demo@12345`

| Role | Username |
|---|---|
| Administrator | `admin_demo` |
| Student | `student_demo` |
| Instructor | `instructor_demo` |

Additional synthetic accounts are included for sample records. Change demo passwords and configure appropriate credentials before any real deployment.

## Database notes

The included SQL file is a sanitized sample database. Names, usernames, email addresses, and consultation purposes have been replaced with synthetic demo data while preserving the sample relationships and IDs needed to demonstrate the system. Do not import production or real student data into a public repository.

## Security and configuration

- Never commit real passwords, API keys, email/SMS credentials, private keys, or real student/instructor records.
- The included database credentials are for local development only.
- Use unique credentials, environment-based secrets, HTTPS, and appropriate database permissions for deployment.
- Review PHP error handling and server configuration before production use.

## Project structure

- `app/admin/` — administrator pages
- `app/instructor/` — instructor pages
- `app/student/` — student pages
- `app/config/` — database configuration
- `database/` — sanitized sample database dump and migration SQL
- `dist/` — frontend assets and AdminLTE resources

## Team

Team Bangan · BSIT 3C
