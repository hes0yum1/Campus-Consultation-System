
<?php
session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once "../config/database.php";

$error = "";
$success = "";

$full_name = "";
$username = "";
$email = "";
$role = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["full_name"] ?? "");
    $username = trim($_POST["username"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $role = $_POST["role"] ?? "";

    if (
        $full_name === "" ||
        $username === "" ||
        $email === "" ||
        $password === "" ||
        $role === ""
    ) {
        $error = "Please fill in all fields.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";

    } elseif (!in_array($role, ["student", "instructor", "admin"], true)) {
        $error = "Invalid user role selected.";

    } elseif (strlen($password) < 8) {
        $error = "Password must contain at least 8 characters.";

    } else {

        try {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            $sql = "INSERT INTO users
                    (full_name, username, email, password, role, status)
                    VALUES
                    (:full_name, :username, :email, :password, :role, 'active')";

            $stmt = $conn->prepare($sql);

            $stmt->execute([
                ":full_name" => $full_name,
                ":username" => $username,
                ":email" => $email,
                ":password" => $hashed_password,
                ":role" => $role
            ]);

            $success = "User account created successfully!";

            $full_name = "";
            $username = "";
            $email = "";
            $role = "";

        } catch (PDOException $e) {

            if ($e->getCode() === "23000") {
                $error = "Username or email already exists.";
            } else {
                $error = "Unable to create account. Please try again.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Add User | Campus Consultation</title>

    <link rel="stylesheet" href="../../dist/css/adminlte.min.css">


<style>
/* ===== ADD USER PAGE UI POLISH ===== */

body {
    background: #f1f5f9;
}

.app-header {
    border-bottom: 1px solid #e2e8f0;
}

.app-sidebar {
    background: #111827 !important;
}

.sidebar-brand {
    border-bottom: 1px solid rgba(255,255,255,.08);
}

.brand-text {
    color: #fff !important;
    font-weight: 700 !important;
}

.sidebar-menu .nav-link {
    display: flex !important;
    align-items: center !important;
    min-height: 42px;
    padding: 10px 20px !important;
    margin: 3px 10px !important;
    border-radius: 8px !important;
    color: #cbd5e1 !important;
    transition: background .2s ease;
}

.sidebar-menu .nav-link p {
    margin: 0 !important;
    font-size: 14px;
    font-weight: 500;
}

.sidebar-menu .nav-link:hover {
    background: rgba(255,255,255,.08) !important;
    color: #fff !important;
}

.sidebar-menu .nav-link.active {
    background: #2563eb !important;
    color: #fff !important;
}

.app-content-header {
    padding: 24px 0 12px;
}

.app-content-header h3 {
    font-size: 1.6rem;
    font-weight: 800;
    color: #1e293b;
    margin-bottom: 6px;
}

.app-content-header p {
    margin-bottom: 0;
}

.app-content .card {
    max-width: 900px;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    overflow: hidden;
    box-shadow: 0 8px 24px rgba(15,23,42,.06);
}

.card-header {
    padding: 18px 24px;
    background: #fff;
    border-bottom: 1px solid #e2e8f0;
}

.card-title {
    font-size: 1.05rem;
    font-weight: 700;
    color: #1e293b;
}

.card-body {
    padding: 26px;
}

.form-label {
    font-size: .9rem;
    font-weight: 600;
    color: #334155;
    margin-bottom: 8px;
}

.form-control,
.form-select {
    min-height: 43px;
    border-radius: 8px;
    border-color: #cbd5e1;
    padding: 9px 12px;
}

.form-control:focus,
.form-select:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 .15rem rgba(59,130,246,.15);
}

.input-group .btn {
    border-radius: 0 8px 8px 0;
}

.input-group .form-control {
    border-radius: 8px 0 0 8px;
}

.alert {
    border-radius: 9px;
    padding: 13px 16px;
}

.btn {
    border-radius: 8px;
    padding: 9px 17px;
    font-weight: 600;
    transition: all .2s ease;
}

.btn-primary {
    background: #2563eb;
    border-color: #2563eb;
}

.btn-primary:hover {
    background: #1d4ed8;
    border-color: #1d4ed8;
    transform: translateY(-1px);
}

.btn-secondary:hover {
    transform: translateY(-1px);
}

.app-footer {
    padding: 14px 20px;
    font-size: .85rem;
}

/* Responsive */
@media (max-width: 768px) {
    .card-body {
        padding: 18px;
    }

    .card-header {
        padding: 16px 18px;
    }

    .app-content-header h3 {
        font-size: 1.4rem;
    }

    .app-content .card {
        max-width: 100%;
    }

    .mt-4 .btn {
        margin-bottom: 6px;
    }
}
</style>


    <style>
        :root {
            --portal-bg: #f4f7fb;
            --portal-card: #ffffff;
            --portal-text: #1e293b;
            --portal-muted: #64748b;
            --portal-border: #e5eaf1;
            --portal-soft: #eff6ff;
            --portal-shadow: 0 4px 16px rgba(15, 23, 42, .055);
        }

        * {
            box-sizing: border-box;
        }

        body {
            background: var(--portal-bg) !important;
            color: var(--portal-text);
            transition: background .2s ease, color .2s ease;
        }

        .app-wrapper,
        .app-main,
        .app-content,
        .app-content-header {
            background: var(--portal-bg) !important;
        }

        /* HEADER */

        .app-header {
            background: #ffffff !important;
            border-bottom: 1px solid var(--portal-border) !important;
        }

        .navbar-brand,
        .admin-name {
            color: #1e293b !important;
        }

        /* SIDEBAR */

        .app-sidebar {
            background: #111827 !important;
        }

        .sidebar-brand {
            border-bottom: 1px solid rgba(255,255,255,.08);
        }

        .brand-text {
            color: #ffffff !important;
            font-weight: 700 !important;
        }

        .sidebar-menu .nav-link {
            display: flex !important;
            align-items: center !important;
            min-height: 40px !important;
            padding: 10px 20px !important;
            margin: 3px 10px !important;
            color: #cbd5e1 !important;
            border-radius: 8px !important;
            box-sizing: border-box !important;
            transition: background .2s ease;
        }

        .sidebar-menu .nav-link p {
            margin: 0 !important;
            padding: 0 !important;
            font-size: 14px !important;
            font-weight: 500 !important;
            line-height: 20px !important;
        }

        .sidebar-menu .nav-link:hover {
            background: rgba(255,255,255,.08) !important;
            color: #ffffff !important;
        }

        .sidebar-menu .nav-link.active {
            background: #2563eb !important;
            color: #ffffff !important;
        }

        .sidebar-menu .nav-link.active p {
            font-weight: 600 !important;
        }

        /* PAGE HEADER */

        .page-header {
            padding-top: 5px;
            margin-bottom: 22px;
        }

        .page-title {
            color: var(--portal-text);
            font-size: 1.55rem;
            font-weight: 800;
            letter-spacing: -.4px;
            margin-bottom: 5px;
        }

        .page-subtitle {
            color: var(--portal-muted);
            font-size: .9rem;
            line-height: 1.5;
            margin-bottom: 0;
        }

        /* FORM CARD */

        .content-card {
            background: var(--portal-card);
            border: 1px solid var(--portal-border);
            border-radius: 13px;
            overflow: hidden;
            box-shadow: var(--portal-shadow);
        }

        .content-card-header {
            padding: 18px 20px;
            background: var(--portal-soft);
            border-bottom: 1px solid var(--portal-border);
        }

        .content-card-title {
            color: var(--portal-text);
            font-size: 1rem;
            font-weight: 800;
            margin: 0;
        }

        .content-card-body {
            padding: 24px;
        }

        /* FORM ELEMENTS */

        .form-label {
            color: var(--portal-text);
            font-size: .87rem;
            font-weight: 700;
            margin-bottom: 7px;
        }

        .form-control,
        .form-select {
            min-height: 42px;
            background-color: #ffffff !important;
            color: #1e293b !important;
            border: 1px solid var(--portal-border);
            border-radius: 8px !important;
            font-size: .87rem;
        }

        .form-control::placeholder {
            color: #94a3b8;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 .2rem rgba(59,130,246,.15);
        }

        .input-group .form-control {
            border-radius: 8px 0 0 8px !important;
        }

        .input-group .btn {
            border-radius: 0 8px 8px 0 !important;
        }

        .form-text {
            color: var(--portal-muted);
            font-size: .78rem;
        }

        /* BUTTONS */

        .btn {
            border-radius: 7px !important;
            font-weight: 600;
            transition: transform .15s ease, box-shadow .15s ease;
        }

        .btn:hover:not(:disabled) {
            transform: translateY(-1px);
        }

        .btn-primary {
            background: #2563eb;
            border-color: #2563eb;
        }

        .btn-primary:hover {
            background: #1d4ed8;
            border-color: #1d4ed8;
        }

        .alert {
            border-radius: 9px;
            font-size: .87rem;
        }

        /* FOOTER */

        .app-footer {
            background: #ffffff !important;
            color: var(--portal-muted) !important;
            border-top: 1px solid var(--portal-border) !important;
        }

        /* THEME BUTTON */

        .theme-toggle {
            border-radius: 7px;
            font-size: .78rem;
            font-weight: 600;
            padding: 5px 10px;
        }

        /* DARK MODE */

        body.dark-mode {
            --portal-bg: #1f2937;
            --portal-card: #273449;
            --portal-text: #f1f5f9;
            --portal-muted: #cbd5e1;
            --portal-border: #374151;
            --portal-soft: #334155;
            --portal-shadow: 0 4px 16px rgba(0,0,0,.12);
        }

        body.dark-mode .app-header,
        body.dark-mode .app-footer {
            background: #111827 !important;
            border-color: #374151 !important;
        }

        body.dark-mode .navbar-brand,
        body.dark-mode .admin-name {
            color: #f1f5f9 !important;
        }

        body.dark-mode .content-card {
            background: #273449;
            border-color: #374151;
        }

        body.dark-mode .content-card-header {
            background: #334155;
            border-color: #374151;
        }

        body.dark-mode .page-title,
        body.dark-mode .content-card-title,
        body.dark-mode .form-label {
            color: #f1f5f9;
        }

        body.dark-mode .form-control,
        body.dark-mode .form-select,
        body.dark-mode .form-control:focus,
        body.dark-mode .form-select:focus {
            background-color: #1f2937 !important;
            color: #f1f5f9 !important;
            border-color: #475569;
        }

        body.dark-mode .form-control::placeholder {
            color: #9ca3af;
        }

        body.dark-mode .form-text {
            color: #cbd5e1;
        }

        /* RESPONSIVE */

        @media (max-width: 768px) {
            .page-title {
                font-size: 1.3rem;
            }

            .content-card-body {
                padding: 16px;
            }

            .content-card-header {
                padding: 15px;
            }

            .admin-name {
                display: none;
            }

            .form-actions .btn {
                width: 100%;
            }
        }
    
/* Unified portal sidebar: matches Student and Instructor portal styling */
.app-sidebar {
    background: #111827 !important;
}
.sidebar-brand {
    border-bottom: 1px solid rgba(255,255,255,.08) !important;
}
.sidebar-brand .brand-text {
    color: #ffffff !important;
    font-weight: 700 !important;
}
.sidebar-menu .nav-link {
    display: flex !important;
    align-items: center !important;
    min-height: 40px !important;
    padding: 10px 20px !important;
    margin: 3px 10px !important;
    color: #cbd5e1 !important;
    border-radius: 8px !important;
    box-sizing: border-box !important;
    transition: background .2s ease !important;
}
.sidebar-menu .nav-link p {
    margin: 0 !important;
    padding: 0 !important;
    font-size: 14px !important;
    font-weight: 500 !important;
    line-height: 20px !important;
}
.sidebar-menu .nav-link:hover {
    background: rgba(255,255,255,.08) !important;
    color: #ffffff !important;
}
.sidebar-menu .nav-link.active {
    background: #2563eb !important;
    color: #ffffff !important;
}
.sidebar-menu .nav-link.active p {
    font-weight: 600 !important;
}

</style>
</head>

<body class="layout-fixed sidebar-expand-lg">

<div class="app-wrapper">

    <!-- HEADER -->
    <nav class="app-header navbar navbar-expand">
        <div class="container-fluid">

            <span class="navbar-brand fw-bold">
                Campus Consultation System
            </span>

            <div class="ms-auto d-flex align-items-center gap-2">

                <span class="admin-name me-2">
                    <?= htmlspecialchars($_SESSION["full_name"]) ?>
                </span>

                <button
                    type="button"
                    id="themeToggle"
                    class="btn btn-outline-secondary btn-sm theme-toggle"
                    aria-label="Toggle theme">
                    🌙
                </button>

                <a href="../logout.php" class="btn btn-danger btn-sm">
                    Logout
                </a>

            </div>
        </div>
    </nav>

    <!-- SIDEBAR -->
    <aside class="app-sidebar shadow" data-bs-theme="dark">
        <div class="sidebar-brand">
            <span class="brand-text">Admin Portal</span>
        </div>
        <div class="sidebar-wrapper">
            <nav class="mt-2">
                <ul class="nav sidebar-menu flex-column">
                    <li class="nav-item">
                        <a href="dashboard.php" class="nav-link">
                            <p>Dashboard</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="users.php" class="nav-link active">
                            <p>User Management</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="appointments.php" class="nav-link">
                            <p>Appointments</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="queue.php" class="nav-link">
                            <p>Queue Management</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="reports.php" class="nav-link">
                            <p>Reports</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="settings.php" class="nav-link">
                            <p>System Settings</p>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
    </aside>

    <!-- MAIN CONTENT -->
    <main class="app-main">

        <div class="app-content-header">
            <div class="container-fluid">

                <div class="page-header">

                    <h1 class="page-title">
                        Add New User
                    </h1>

                    <p class="page-subtitle">
                        Register a new student, instructor, or administrator account.
                    </p>

                </div>

            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <div class="content-card">

                    <div class="content-card-header">
                        <h2 class="content-card-title">
                            User Information
                        </h2>
                    </div>

                    <div class="content-card-body">

                        <?php if ($error !== ""): ?>
                            <div class="alert alert-danger">
                                <?= htmlspecialchars($error) ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($success !== ""): ?>
                            <div class="alert alert-success">
                                <?= htmlspecialchars($success) ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST">

                            <!-- FULL NAME -->
                            <div class="mb-3">

                                <label class="form-label">
                                    Full Name
                                </label>

                                <input
                                    type="text"
                                    name="full_name"
                                    class="form-control"
                                    value="<?= htmlspecialchars($full_name) ?>"
                                    placeholder="Enter full name"
                                    required
                                >

                            </div>

                            <!-- USERNAME -->
                            <div class="mb-3">

                                <label class="form-label">
                                    Username
                                </label>

                                <input
                                    type="text"
                                    name="username"
                                    class="form-control"
                                    value="<?= htmlspecialchars($username) ?>"
                                    placeholder="Enter username"
                                    required
                                >

                            </div>

                            <!-- EMAIL -->
                            <div class="mb-3">

                                <label class="form-label">
                                    Email Address
                                </label>

                                <input
                                    type="email"
                                    name="email"
                                    class="form-control"
                                    value="<?= htmlspecialchars($email) ?>"
                                    placeholder="Enter email address"
                                    required
                                >

                            </div>

                            <!-- PASSWORD -->
                            <div class="mb-3">

                                <label class="form-label">
                                    Password
                                </label>

                                <div class="input-group">

                                    <input
                                        type="password"
                                        name="password"
                                        id="password"
                                        class="form-control"
                                        placeholder="Minimum 8 characters"
                                        minlength="8"
                                        required
                                    >

                                    <button
                                        type="button"
                                        class="btn btn-outline-secondary"
                                        onclick="togglePassword()"
                                        title="Show or hide password">

                                        <span id="eyeIcon">👁️</span>

                                    </button>

                                </div>

                                <div class="form-text">
                                    Password must contain at least 8 characters.
                                </div>

                            </div>

                            <!-- USER ROLE -->
                            <div class="mb-3">

                                <label class="form-label">
                                    User Role
                                </label>

                                <select name="role" class="form-select" required>

                                    <option value="">
                                        Select user role
                                    </option>

                                    <option
                                        value="student"
                                        <?= $role === "student" ? "selected" : "" ?>>
                                        Student
                                    </option>

                                    <option
                                        value="instructor"
                                        <?= $role === "instructor" ? "selected" : "" ?>>
                                        Instructor
                                    </option>

                                    <option
                                        value="admin"
                                        <?= $role === "admin" ? "selected" : "" ?>>
                                        Administrator
                                    </option>

                                </select>

                            </div>

                            <!-- BUTTONS -->
                            <div class="mt-4 d-flex flex-wrap gap-2 form-actions">

                                <button type="submit" class="btn btn-primary px-4">
                                    Create Account
                                </button>

                                <a href="users.php" class="btn btn-secondary px-4">
                                    Back
                                </a>

                            </div>

                        </form>

                    </div>
                </div>

            </div>
        </div>

    </main>

    <!-- FOOTER -->
    <footer class="app-footer">

        <strong>
            Campus Consultation System
        </strong>

        <span class="float-end">
            © 2026
        </span>

    </footer>

</div>

<!-- SHOW/HIDE PASSWORD -->
<script>
function togglePassword() {

    const passwordInput = document.getElementById("password");
    const eyeIcon = document.getElementById("eyeIcon");

    if (passwordInput.type === "password") {
        passwordInput.type = "text";
        eyeIcon.textContent = "🙈";
    } else {
        passwordInput.type = "password";
        eyeIcon.textContent = "👁️";
    }
}
</script>

<!-- SHARED THEME -->
<script>

    const body = document.body;
    const themeToggle = document.getElementById("themeToggle");

    function applyTheme(theme) {

        if (theme === "dark") {

            body.classList.add("dark-mode");
            body.classList.remove("light-mode");

            themeToggle.innerHTML = "☀️";
            themeToggle.title = "Switch to Light Mode";

        } else {

            body.classList.remove("dark-mode");
            body.classList.add("light-mode");

            themeToggle.innerHTML = "🌙";
            themeToggle.title = "Switch to Dark Mode";

        }
    }

    const savedTheme = localStorage.getItem("campusTheme") || "light";

    applyTheme(savedTheme);

    themeToggle.addEventListener("click", function () {

        const isDarkMode = body.classList.contains("dark-mode");

        const newTheme = isDarkMode ? "light" : "dark";

        localStorage.setItem("campusTheme", newTheme);

        applyTheme(newTheme);

    });

</script>

<script src="../../dist/js/adminlte.min.js"></script>

</body>
</html>
