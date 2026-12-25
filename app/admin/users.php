<?php
session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once "../config/database.php";

$adminName = htmlspecialchars($_SESSION["full_name"] ?? "Administrator", ENT_QUOTES, "UTF-8");
$error = "";
$success = "";

$search = trim($_GET["search"] ?? "");
$editUser = null;
$resetUser = null;

// CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION["csrf_token"];

// ACTIVATE / DEACTIVATE USER
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "toggle_status") {

    $userId = filter_var($_POST["user_id"] ?? "", FILTER_VALIDATE_INT);
    $newStatus = $_POST["new_status"] ?? "";
    $submittedToken = $_POST["csrf_token"] ?? "";

    if (!hash_equals($csrfToken, $submittedToken)) {
        $error = "Invalid request token. Please refresh the page and try again.";

    } elseif (!$userId || !in_array($newStatus, ["active", "inactive"], true)) {
        $error = "Invalid account status request.";

    } elseif ((int)$userId === (int)$_SESSION["user_id"] && $newStatus === "inactive") {
        $error = "You cannot deactivate your own administrator account.";

    } else {

        $targetStmt = $conn->prepare(
            "SELECT id, full_name, status FROM users WHERE id = ? LIMIT 1"
        );
        $targetStmt->execute([$userId]);
        $targetUser = $targetStmt->fetch(PDO::FETCH_ASSOC);

        if (!$targetUser) {
            $error = "The selected user account does not exist.";

        } elseif ($targetUser["status"] === $newStatus) {
            $success = "The account is already " . $newStatus . ".";

        } else {

            $statusStmt = $conn->prepare(
                "UPDATE users SET status = ? WHERE id = ?"
            );
            $statusStmt->execute([$newStatus, $userId]);

            $safeName = htmlspecialchars(
                $targetUser["full_name"],
                ENT_QUOTES,
                "UTF-8"
            );

            $success = $newStatus === "inactive"
                ? "User account for {$safeName} has been deactivated."
                : "User account for {$safeName} has been reactivated.";
        }
    }
}

// RESET USER PASSWORD
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "reset_password") {

    $userId = filter_var($_POST["user_id"] ?? "", FILTER_VALIDATE_INT);
    $newPassword = $_POST["new_password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";
    $submittedToken = $_POST["csrf_token"] ?? "";

    if (!hash_equals($csrfToken, $submittedToken)) {
        $error = "Invalid request token. Please refresh the page and try again.";

    } elseif (!$userId) {
        $error = "Invalid user account selected.";

    } elseif ((int)$userId === (int)$_SESSION["user_id"]) {
        $error = "For safety, use your own account password-change process.";

    } elseif (strlen($newPassword) < 8) {
        $error = "Password must contain at least 8 characters.";

    } elseif (strlen($newPassword) > 72) {
        $error = "Password must not exceed 72 characters.";

    } elseif ($newPassword !== $confirmPassword) {
        $error = "The password confirmation does not match.";

    } else {

        $targetStmt = $conn->prepare(
            "SELECT id, full_name FROM users WHERE id = ? LIMIT 1"
        );
        $targetStmt->execute([$userId]);
        $targetUser = $targetStmt->fetch(PDO::FETCH_ASSOC);

        if (!$targetUser) {
            $error = "The selected user account does not exist.";

        } else {

            $hashedPassword = password_hash(
                $newPassword,
                PASSWORD_DEFAULT
            );

            $resetStmt = $conn->prepare(
                "UPDATE users SET password = ? WHERE id = ?"
            );

            $resetStmt->execute([
                $hashedPassword,
                $userId
            ]);

            $safeName = htmlspecialchars(
                $targetUser["full_name"],
                ENT_QUOTES,
                "UTF-8"
            );

            $success = "Password reset successfully for {$safeName}. Give the new password to the account owner through a private channel.";
        }
    }
}

// UPDATE USER DETAILS
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "update_user") {

    $userId = filter_var($_POST["user_id"] ?? "", FILTER_VALIDATE_INT);
    $fullName = trim($_POST["full_name"] ?? "");
    $username = trim($_POST["username"] ?? "");
    $email = trim($_POST["email"] ?? "");

    if (!$userId || $fullName === "" || $username === "") {
        $error = "User ID, full name, and username are required.";

    } elseif (
        mb_strlen($fullName) > 100 ||
        mb_strlen($username) > 50 ||
        mb_strlen($email) > 100
    ) {
        $error = "One or more fields exceed the allowed character limit.";

    } elseif ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";

    } else {

        $targetStmt = $conn->prepare(
            "SELECT id FROM users WHERE id = ? LIMIT 1"
        );
        $targetStmt->execute([$userId]);

        if (!$targetStmt->fetchColumn()) {
            $error = "The selected user does not exist.";

        } else {

            $duplicateUsername = $conn->prepare(
                "SELECT COUNT(*) FROM users WHERE username = ? AND id <> ?"
            );
            $duplicateUsername->execute([$username, $userId]);

            $duplicateEmail = null;

            if ($email !== "") {
                $duplicateEmail = $conn->prepare(
                    "SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?"
                );
                $duplicateEmail->execute([$email, $userId]);
            }

            if ((int)$duplicateUsername->fetchColumn() > 0) {
                $error = "That username is already being used by another account.";

            } elseif (
                $email !== "" &&
                (int)$duplicateEmail->fetchColumn() > 0
            ) {
                $error = "That email address is already being used by another account.";

            } else {

                $updateStmt = $conn->prepare(
                    "UPDATE users SET full_name = ?, username = ?, email = ? WHERE id = ?"
                );

                $updateStmt->execute([
                    $fullName,
                    $username,
                    $email !== "" ? $email : null,
                    $userId
                ]);

                if ((int)$_SESSION["user_id"] === $userId) {
                    $_SESSION["full_name"] = $fullName;
                    $adminName = htmlspecialchars(
                        $fullName,
                        ENT_QUOTES,
                        "UTF-8"
                    );
                }

                $success = "User details updated successfully.";
            }
        }
    }
}

// LOAD USER FOR EDITING
if (isset($_GET["edit"]) && ctype_digit((string)$_GET["edit"])) {

    $editId = (int)$_GET["edit"];

    $editStmt = $conn->prepare(
        "SELECT id, full_name, username, email FROM users WHERE id = ? LIMIT 1"
    );

    $editStmt->execute([$editId]);
    $editUser = $editStmt->fetch(PDO::FETCH_ASSOC);

    if (!$editUser) {
        $error = "The selected user could not be found.";
    }
}

// LOAD USER FOR PASSWORD RESET
if (isset($_GET["reset"]) && ctype_digit((string)$_GET["reset"])) {

    $resetId = (int)$_GET["reset"];

    $resetUserStmt = $conn->prepare(
        "SELECT id, full_name, username, role FROM users WHERE id = ? LIMIT 1"
    );

    $resetUserStmt->execute([$resetId]);
    $resetUser = $resetUserStmt->fetch(PDO::FETCH_ASSOC);

    if (!$resetUser) {
        $error = "The selected user could not be found.";

    } elseif ((int)$resetUser["id"] === (int)$_SESSION["user_id"]) {
        $resetUser = null;
        $error = "You cannot reset your own administrator password from this page.";
    }
}

// FETCH REGISTERED USERS
$sql = "SELECT id, full_name, username, email, role, status, created_at FROM users";

$params = [];

if ($search !== "") {

    $sql .= " WHERE full_name LIKE :search
              OR username LIKE :search
              OR email LIKE :search";

    $params[":search"] = "%" . $search . "%";
}

$sql .= " ORDER BY id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

$users = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>User Management | Campus Consultation</title>

    <link rel="stylesheet" href="../../dist/css/adminlte.min.css">

    <style>

        :root {
            --portal-bg: #f4f7fb;
            --portal-card: #ffffff;
            --portal-text: #1e293b;
            --portal-muted: #64748b;
            --portal-border: #e5eaf1;
            --portal-soft: #eff6ff;
            --portal-shadow: 0 3px 12px rgba(15, 23, 42, .06);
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
            margin-bottom: 18px;
        }

        .page-title {
            color: var(--portal-text);
            font-size: 1.5rem;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .page-subtitle {
            color: var(--portal-muted);
            font-size: .9rem;
            margin-bottom: 0;
        }

        /* CONTENT CARD */

        .content-card {
            background: var(--portal-card);
            border: 1px solid var(--portal-border);
            border-radius: 11px;
            overflow: hidden;
            box-shadow: var(--portal-shadow);
        }

        .content-card-header {
            padding: 16px 20px;
            border-bottom: 1px solid var(--portal-border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .content-card-title {
            color: var(--portal-text);
            font-size: 1rem;
            font-weight: 800;
            margin: 0;
        }

        .content-card-body {
            padding: 20px;
        }

        /* SEARCH */

        .form-control {
            background: #ffffff !important;
            color: #1e293b !important;
            border: 1px solid var(--portal-border);
            border-radius: 7px;
        }

        .form-control:focus {
            background: #ffffff !important;
            color: #1e293b !important;
            border-color: #3b82f6;
            box-shadow: 0 0 0 .2rem rgba(59,130,246,.15);
        }

        .form-control::placeholder {
            color: #64748b;
        }

        /* TABLE */

        .table-responsive {
            border: 1px solid var(--portal-border);
            border-radius: 8px;
        }

        .table {
            --bs-table-bg: #ffffff;
            --bs-table-color: #1e293b;
            --bs-table-border-color: #e5eaf1;
            --bs-table-hover-bg: #f8fafc;
            --bs-table-hover-color: #1e293b;

            background-color: #ffffff !important;
            color: #1e293b !important;
            margin-bottom: 0;
            min-width: 850px;
        }

        .table thead th {
            background-color: #eff6ff !important;
            color: #1e293b !important;
            border-color: #e5eaf1 !important;
            font-size: .78rem;
            font-weight: 700;
            white-space: nowrap;
            padding: 13px 12px;
        }

        .table tbody tr,
        .table tbody td {
            background-color: #ffffff !important;
            color: #1e293b !important;
            border-color: #e5eaf1 !important;
        }

        .table tbody tr:hover,
        .table tbody tr:hover td {
            background-color: #f8fafc !important;
            color: #1e293b !important;
        }

        .table td {
            font-size: .82rem;
            padding: 12px;
            vertical-align: middle;
        }

        .table .badge {
            padding: 6px 9px;
            font-size: .72rem;
            font-weight: 600;
            border-radius: 6px;
        }

        /* CARD FOOTER */

        .content-card-footer {
            padding: 13px 20px;
            background: #f8fafc;
            border-top: 1px solid var(--portal-border);
            color: var(--portal-muted);
            font-size: .82rem;
        }

        /* THEME BUTTON */

        .theme-toggle {
            border-radius: 7px;
            font-size: .78rem;
            font-weight: 600;
            padding: 5px 10px;
        }

        /* FOOTER */

        .app-footer {
            background: #ffffff !important;
            color: var(--portal-muted) !important;
            border-top: 1px solid var(--portal-border) !important;
        }

        /* DARK MODE */

        body.dark-mode {
            --portal-bg: #1f2937;
            --portal-card: #273449;
            --portal-text: #f1f5f9;
            --portal-muted: #cbd5e1;
            --portal-border: #374151;
            --portal-soft: #334155;
            --portal-shadow: 0 3px 12px rgba(0,0,0,.12);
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

        body.dark-mode .page-title,
        body.dark-mode .content-card-title {
            color: #f1f5f9;
        }

        body.dark-mode .content-card {
            background: #273449;
            border-color: #374151;
        }

        body.dark-mode .form-control,
        body.dark-mode .form-control:focus {
            background: #1f2937 !important;
            color: #f1f5f9 !important;
            border-color: #374151;
        }

        body.dark-mode .form-control::placeholder {
            color: #9ca3af;
        }

        body.dark-mode .table {
            --bs-table-bg: #273449;
            --bs-table-color: #f1f5f9;
            --bs-table-border-color: #374151;
            --bs-table-hover-bg: #334155;
            --bs-table-hover-color: #ffffff;

            background-color: #273449 !important;
            color: #f1f5f9 !important;
        }

        body.dark-mode .table thead th {
            background-color: #334155 !important;
            color: #f1f5f9 !important;
            border-color: #374151 !important;
        }

        body.dark-mode .table tbody tr,
        body.dark-mode .table tbody td {
            background-color: #273449 !important;
            color: #f1f5f9 !important;
            border-color: #374151 !important;
        }

        body.dark-mode .table tbody tr:hover,
        body.dark-mode .table tbody tr:hover td {
            background-color: #334155 !important;
            color: #ffffff !important;
        }

        body.dark-mode .content-card-footer {
            background: #1f2937;
            border-color: #374151;
        }

        /* RESPONSIVE */

        @media (max-width: 768px) {

            .page-title {
                font-size: 1.3rem;
            }

            .content-card-body {
                padding: 14px;
            }

            .content-card-header {
                padding: 14px;
            }

            .admin-name {
                display: none;
            }
        }

        /* ===== ADMIN USER MANAGEMENT UI POLISH ===== */

        .page-header {
            padding-top: 5px;
            margin-bottom: 22px;
        }

        .page-title {
            font-size: 1.55rem !important;
            font-weight: 800 !important;
            letter-spacing: -.4px;
        }

        .page-subtitle {
            font-size: .9rem;
            line-height: 1.5;
        }

        .content-card {
            border-radius: 13px !important;
            box-shadow: 0 4px 16px rgba(15,23,42,.055) !important;
        }

        .content-card-header {
            padding: 18px 20px !important;
            gap: 12px;
        }

        .content-card-title {
            font-size: 1rem !important;
            font-weight: 800 !important;
        }

        .content-card-body {
            padding: 20px !important;
        }

        .content-card-footer {
            padding: 14px 20px !important;
        }

        .form-control {
            min-height: 40px;
            border-radius: 8px !important;
            font-size: .85rem;
        }

        .btn {
            border-radius: 7px !important;
            font-weight: 600;
            transition: transform .15s ease, box-shadow .15s ease;
        }

        .btn:hover:not(:disabled) {
            transform: translateY(-1px);
        }

        .table-responsive {
            border-radius: 10px !important;
            overflow-x: auto;
        }

        .table {
            min-width: 900px;
        }

        .table thead th {
            padding: 14px 12px !important;
            font-size: .77rem !important;
            letter-spacing: .2px;
        }

        .table tbody td {
            padding: 13px 12px !important;
            font-size: .82rem;
            vertical-align: middle;
        }

        .table tbody tr {
            transition: background .15s ease;
        }

        .table .badge {
            padding: 6px 10px !important;
            border-radius: 6px;
            font-size: .72rem;
            font-weight: 700;
        }

        .table td .btn {
            white-space: nowrap;
            font-size: .73rem;
            padding: 5px 9px;
        }

        .alert {
            border-radius: 9px;
            font-size: .85rem;
        }

        .content-card .content-card {
            box-shadow: none !important;
            border-radius: 10px !important;
        }

        .content-card .content-card-header {
            background: var(--portal-soft);
        }

        .content-card .form-label {
            color: var(--portal-text);
            font-size: .84rem;
        }

        body.dark-mode .content-card .content-card-header {
            background: #334155;
        }

        body.dark-mode .table .badge {
            color: #ffffff;
        }

        @media (max-width: 768px) {

            .page-title {
                font-size: 1.3rem !important;
            }

            .content-card-body {
                padding: 14px !important;
            }

            .content-card-header {
                padding: 14px !important;
            }

            .content-card-footer {
                padding: 12px 14px !important;
            }

            .content-card-header .btn {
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

                <span class="admin-name">
                    <?= $adminName ?>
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
                        User Management
                    </h1>

                    <p class="page-subtitle">
                        Manage student, instructor, and administrator accounts.
                    </p>

                </div>

            </div>

        </div>

        <div class="app-content">

            <div class="container-fluid">

                <div class="content-card">

                    <!-- CARD HEADER -->

                    <div class="content-card-header">

                        <h2 class="content-card-title">
                            Registered Users
                        </h2>

                        <a href="add_user.php" class="btn btn-primary btn-sm">
                            + Add New User
                        </a>

                    </div>

                    <!-- CARD BODY -->

                    <div class="content-card-body">

                        <?php if ($error !== ""): ?>

                            <div class="alert alert-danger">
                                <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
                            </div>

                        <?php endif; ?>

                        <?php if ($success !== ""): ?>

                            <div class="alert alert-success">
                                <?= htmlspecialchars($success, ENT_QUOTES, "UTF-8") ?>
                            </div>

                        <?php endif; ?>

                        <!-- EDIT USER FORM -->

                        <?php if ($editUser): ?>

                            <div class="content-card mb-4">

                                <div class="content-card-header">

                                    <h3 class="content-card-title">
                                        Edit User Details
                                    </h3>

                                </div>

                                <div class="content-card-body">

                                    <form
                                        method="POST"
                                        action="users.php<?= $search !== "" ? '?search=' . urlencode($search) : '' ?>">

                                        <input type="hidden" name="action" value="update_user">

                                        <input
                                            type="hidden"
                                            name="user_id"
                                            value="<?= (int)$editUser['id'] ?>">

                                        <div class="mb-3">

                                            <label class="form-label fw-semibold">
                                                Full Name
                                            </label>

                                            <input
                                                type="text"
                                                name="full_name"
                                                class="form-control"
                                                maxlength="100"
                                                value="<?= htmlspecialchars($editUser['full_name'], ENT_QUOTES, 'UTF-8') ?>"
                                                required>

                                        </div>

                                        <div class="mb-3">

                                            <label class="form-label fw-semibold">
                                                Username
                                            </label>

                                            <input
                                                type="text"
                                                name="username"
                                                class="form-control"
                                                maxlength="50"
                                                value="<?= htmlspecialchars($editUser['username'], ENT_QUOTES, 'UTF-8') ?>"
                                                required>

                                        </div>

                                        <div class="mb-3">

                                            <label class="form-label fw-semibold">
                                                Email Address
                                            </label>

                                            <input
                                                type="email"
                                                name="email"
                                                class="form-control"
                                                maxlength="100"
                                                value="<?= htmlspecialchars($editUser['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

                                            <small class="text-muted">
                                                Email address is optional.
                                            </small>

                                        </div>

                                        <button type="submit" class="btn btn-primary">
                                            Update User
                                        </button>

                                        <a
                                            href="users.php<?= $search !== "" ? '?search=' . urlencode($search) : '' ?>"
                                            class="btn btn-secondary">

                                            Cancel

                                        </a>

                                    </form>

                                </div>

                            </div>

                        <?php endif; ?>

                        <!-- RESET PASSWORD FORM -->

                        <?php if ($resetUser): ?>

                            <div class="content-card mb-4">

                                <div class="content-card-header">

                                    <h3 class="content-card-title">
                                        Reset User Password
                                    </h3>

                                </div>

                                <div class="content-card-body">

                                    <p class="mb-3">

                                        Set a new password for

                                        <strong>
                                            <?= htmlspecialchars($resetUser["full_name"], ENT_QUOTES, "UTF-8") ?>
                                        </strong>

                                        (<?= htmlspecialchars($resetUser["username"], ENT_QUOTES, "UTF-8") ?>).

                                    </p>

                                    <form
                                        method="POST"
                                        action="users.php<?= $search !== "" ? '?search=' . urlencode($search) : '' ?>">

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="reset_password">

                                        <input
                                            type="hidden"
                                            name="user_id"
                                            value="<?= (int)$resetUser["id"] ?>">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, "UTF-8") ?>">

                                        <div class="mb-3">

                                            <label class="form-label fw-semibold">
                                                New Password
                                            </label>

                                            <input
                                                type="password"
                                                name="new_password"
                                                class="form-control"
                                                minlength="8"
                                                maxlength="72"
                                                autocomplete="new-password"
                                                required>

                                            <small class="text-muted">
                                                At least 8 characters.
                                            </small>

                                        </div>

                                        <div class="mb-3">

                                            <label class="form-label fw-semibold">
                                                Confirm New Password
                                            </label>

                                            <input
                                                type="password"
                                                name="confirm_password"
                                                class="form-control"
                                                minlength="8"
                                                maxlength="72"
                                                autocomplete="new-password"
                                                required>

                                        </div>

                                        <button
                                            type="submit"
                                            class="btn btn-warning"
                                            onclick="return confirm('Reset this user password? Their current password will stop working.');">

                                            Save New Password

                                        </button>

                                        <a
                                            href="users.php<?= $search !== "" ? '?search=' . urlencode($search) : '' ?>"
                                            class="btn btn-secondary">

                                            Cancel

                                        </a>

                                    </form>

                                </div>

                            </div>

                        <?php endif; ?>

                        <!-- SEARCH FORM -->

                        <form method="GET" class="row g-2 mb-3">

                            <div class="col-md-8">

                                <input
                                    type="text"
                                    name="search"
                                    class="form-control"
                                    placeholder="Search full name, username, or email..."
                                    value="<?= htmlspecialchars($search) ?>">

                            </div>

                            <div class="col-md-auto">

                                <button type="submit" class="btn btn-primary">
                                    Search
                                </button>

                                <a href="users.php" class="btn btn-secondary">
                                    Reset
                                </a>

                            </div>

                        </form>

                        <!-- USERS TABLE -->

                        <div class="table-responsive">

                            <table class="table table-bordered">

                                <thead>

                                    <tr>
                                        <th>ID</th>
                                        <th>Full Name</th>
                                        <th>Username</th>
                                        <th>Email</th>
                                        <th>Role</th>
                                        <th>Status</th>
                                        <th>Date Created</th>
                                        <th>Action</th>
                                    </tr>

                                </thead>

                                <tbody>

                                    <?php if (count($users) > 0): ?>

                                        <?php foreach ($users as $user): ?>

                                            <tr>

                                                <td>
                                                    <?= (int)$user["id"] ?>
                                                </td>

                                                <td>
                                                    <?= htmlspecialchars($user["full_name"]) ?>
                                                </td>

                                                <td>
                                                    <?= htmlspecialchars($user["username"]) ?>
                                                </td>

                                                <td>
                                                    <?= htmlspecialchars($user["email"] ?? "N/A") ?>
                                                </td>

                                                <td>

                                                    <span class="badge text-bg-primary">
                                                        <?= htmlspecialchars(ucfirst($user["role"])) ?>
                                                    </span>

                                                </td>

                                                <td>

                                                    <?php if ($user["status"] === "active"): ?>

                                                        <span class="badge text-bg-success">
                                                            Active
                                                        </span>

                                                    <?php else: ?>

                                                        <span class="badge text-bg-danger">
                                                            Inactive
                                                        </span>

                                                    <?php endif; ?>

                                                </td>

                                                <td>
                                                    <?= htmlspecialchars($user["created_at"]) ?>
                                                </td>

                                                <td>

                                                    <div class="d-flex flex-wrap gap-1">

                                                        <!-- EDIT BUTTON -->

                                                        <a
                                                            href="users.php?edit=<?= (int)$user["id"] ?><?= $search !== "" ? '&search=' . urlencode($search) : '' ?>"
                                                            class="btn btn-outline-primary btn-sm">

                                                            Edit

                                                        </a>

                                                        <!-- RESET PASSWORD BUTTON -->

                                                        <?php if ((int)$user["id"] !== (int)$_SESSION["user_id"]): ?>

                                                            <a
                                                                href="users.php?reset=<?= (int)$user["id"] ?><?= $search !== "" ? '&search=' . urlencode($search) : '' ?>"
                                                                class="btn btn-outline-warning btn-sm"
                                                                onclick="return confirm('Open password reset for this account?');">

                                                                Reset Password

                                                            </a>

                                                        <?php endif; ?>

                                                        <!-- ACTIVATE / DEACTIVATE BUTTON -->

                                                        <form
                                                            method="POST"
                                                            class="d-inline"
                                                            onsubmit="return confirm('<?= $user["status"] === "active" ? "Deactivate" : "Reactivate" ?> this user account?');">

                                                            <input
                                                                type="hidden"
                                                                name="action"
                                                                value="toggle_status">

                                                            <input
                                                                type="hidden"
                                                                name="user_id"
                                                                value="<?= (int)$user["id"] ?>">

                                                            <input
                                                                type="hidden"
                                                                name="csrf_token"
                                                                value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                                                            <input
                                                                type="hidden"
                                                                name="new_status"
                                                                value="<?= $user["status"] === "active" ? "inactive" : "active" ?>">

                                                            <?php if ($user["status"] === "active"): ?>

                                                                <button
                                                                    type="submit"
                                                                    class="btn btn-outline-danger btn-sm"
                                                                    <?= (int)$user["id"] === (int)$_SESSION["user_id"] ? "disabled title='You cannot deactivate your own account.'" : "" ?>>

                                                                    Deactivate

                                                                </button>

                                                            <?php else: ?>

                                                                <button
                                                                    type="submit"
                                                                    class="btn btn-outline-success btn-sm">

                                                                    Reactivate

                                                                </button>

                                                            <?php endif; ?>

                                                        </form>

                                                    </div>

                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    <?php else: ?>

                                        <tr>

                                            <td colspan="8" class="text-center py-4">
                                                No users found.
                                            </td>

                                        </tr>

                                    <?php endif; ?>

                                </tbody>

                            </table>

                        </div>

                    </div>

                    <!-- CARD FOOTER -->

                    <div class="content-card-footer">

                        <?php if ($search !== ""): ?>

                            Search Results:

                            <strong>
                                <?= count($users) ?>
                            </strong>

                            user(s) found.

                        <?php else: ?>

                            Total Registered Users:

                            <strong>
                                <?= count($users) ?>
                            </strong>

                        <?php endif; ?>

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

    // Light mode is the default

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