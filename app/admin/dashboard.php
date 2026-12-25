
<?php
session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once "../config/database.php";

$adminName = htmlspecialchars(
    $_SESSION["full_name"] ?? "Administrator",
    ENT_QUOTES,
    "UTF-8"
);

// Dashboard statistics - original queries preserved
$totalStudents = $conn->query("
    SELECT COUNT(*) FROM users WHERE role = 'student'
")->fetchColumn();

$totalInstructors = $conn->query("
    SELECT COUNT(*) FROM users WHERE role = 'instructor'
")->fetchColumn();

$totalAppointments = $conn->query("
    SELECT COUNT(*) FROM appointments
")->fetchColumn();

$pendingRequests = $conn->query("
    SELECT COUNT(*) FROM appointments WHERE status = 'pending'
")->fetchColumn();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Admin Dashboard | Campus Consultation</title>

    <link rel="stylesheet" href="../../dist/css/adminlte.min.css">

    <style>
        :root {
            --portal-bg: #f4f7fb;
            --portal-card: #ffffff;
            --portal-text: #1e293b;
            --portal-muted: #64748b;
            --portal-border: #e5eaf1;
            --portal-shadow: 0 4px 16px rgba(15, 23, 42, .055);
            --portal-blue: #2563eb;
        }

        * {
            box-sizing: border-box;
        }

        body {
            background: var(--portal-bg) !important;
            color: var(--portal-text);
            font-family: Arial, sans-serif;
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
            background: var(--portal-card) !important;
            border-bottom: 1px solid var(--portal-border) !important;
            min-height: 58px;
        }

        .navbar-brand {
            color: var(--portal-text) !important;
            font-size: 1rem;
            font-weight: 800 !important;
            letter-spacing: -.2px;
        }

        .admin-name {
            color: var(--portal-text) !important;
            font-size: .86rem;
            font-weight: 600;
        }

        

        /* MAIN CONTENT */
        .app-content-header {
            padding-top: 24px;
            padding-bottom: 10px;
        }

        .dashboard-header {
            margin-bottom: 10px;
        }

        .dashboard-title {
            color: var(--portal-text);
            font-size: 1.55rem;
            font-weight: 800;
            margin-bottom: 5px;
            letter-spacing: -.5px;
        }

        .dashboard-subtitle {
            color: var(--portal-muted);
            font-size: .9rem;
            margin-bottom: 0;
            line-height: 1.5;
        }

        /* STAT CARDS */
        .stat-card {
            position: relative;
            background: var(--portal-card);
            color: var(--portal-text);
            border: 1px solid var(--portal-border);
            border-radius: 13px;
            min-height: 132px;
            overflow: hidden;
            box-shadow: var(--portal-shadow);
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 22px rgba(15, 23, 42, .09);
        }

        .stat-card .card-body {
            padding: 19px;
        }

        .stat-label {
            color: var(--portal-muted);
            font-size: .75rem;
            font-weight: 700;
            letter-spacing: .5px;
            margin-bottom: 11px;
        }

        .stat-number {
            color: var(--portal-text);
            font-size: 1.9rem;
            font-weight: 800;
            line-height: 1;
            margin-bottom: 9px;
        }

        .stat-description {
            color: var(--portal-muted);
            font-size: .74rem;
            margin: 0;
        }

        .stat-icon {
            width: 46px;
            height: 46px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.35rem;
            flex-shrink: 0;
        }

        .icon-blue {
            background: #e8efff;
            color: #2563eb;
        }

        .icon-green {
            background: #dcfce7;
            color: #16a34a;
        }

        .icon-orange {
            background: #fff1d6;
            color: #d97706;
        }

        .icon-red {
            background: #fee2e2;
            color: #dc2626;
        }

        /* WELCOME CARD */
        .welcome-card {
            position: relative;
            background: var(--portal-card);
            color: var(--portal-text);
            border: 1px solid var(--portal-border);
            border-radius: 13px;
            overflow: hidden;
            margin-bottom: 25px;
            box-shadow: var(--portal-shadow);
        }

        .welcome-card .card-body {
            padding: 23px;
        }

        .welcome-card::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: #2563eb;
        }

        .welcome-title {
            color: var(--portal-text);
            font-size: 1.12rem;
            font-weight: 800;
            margin-bottom: 8px;
        }

        .welcome-text {
            color: var(--portal-muted);
            font-size: .87rem;
            line-height: 1.7;
            margin-bottom: 0;
            max-width: 850px;
        }

        /* QUICK ACTIONS */
        .section-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 14px;
        }

        .section-title {
            color: var(--portal-text);
            font-size: 1.05rem;
            font-weight: 800;
            margin: 0;
        }

        .section-subtitle {
            color: var(--portal-muted);
            font-size: .76rem;
            margin: 4px 0 0;
        }

        .action-card {
            display: flex;
            flex-direction: column;
            background: var(--portal-card);
            color: var(--portal-text) !important;
            border: 1px solid var(--portal-border);
            border-radius: 12px;
            padding: 18px;
            text-decoration: none !important;
            height: 100%;
            min-height: 185px;
            box-shadow: var(--portal-shadow);
            transition: transform .2s ease, border-color .2s ease,
                        box-shadow .2s ease;
        }

        .action-card:hover {
            transform: translateY(-3px);
            border-color: #93c5fd;
            box-shadow: 0 8px 22px rgba(15, 23, 42, .08);
        }

        .action-icon {
            width: 43px;
            height: 43px;
            border-radius: 11px;
            background: #eff6ff;
            color: #2563eb;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.35rem;
            margin-bottom: 14px;
        }

        .action-title {
            color: var(--portal-text);
            font-weight: 800;
            font-size: .88rem;
            margin-bottom: 7px;
        }

        .action-description {
            color: var(--portal-muted);
            font-size: .76rem;
            line-height: 1.6;
            margin-bottom: 12px;
        }

        .action-arrow {
            color: #2563eb;
            font-size: .76rem;
            font-weight: 700;
            margin-top: auto;
        }

        /* FOOTER */
        .app-footer {
            background: var(--portal-card) !important;
            color: var(--portal-muted) !important;
            border-top: 1px solid var(--portal-border) !important;
            font-size: .8rem;
        }

        /* THEME BUTTON */
        .theme-toggle {
            border-radius: 8px;
            font-size: .82rem;
            font-weight: 600;
            padding: 6px 11px;
        }

        /* DARK MODE */
        body.dark-mode {
            --portal-bg: #111827;
            --portal-card: #1f2937;
            --portal-text: #f1f5f9;
            --portal-muted: #aab8ca;
            --portal-border: #374151;
            --portal-shadow: 0 4px 16px rgba(0,0,0,.13);
        }

        body.dark-mode .app-header,
        body.dark-mode .app-footer {
            background: #1f2937 !important;
            border-color: #374151 !important;
        }

        body.dark-mode .navbar-brand,
        body.dark-mode .admin-name {
            color: #f1f5f9 !important;
        }

        body.dark-mode .icon-blue {
            background: rgba(59,130,246,.17);
            color: #60a5fa;
        }

        body.dark-mode .icon-green {
            background: rgba(34,197,94,.16);
            color: #4ade80;
        }

        body.dark-mode .icon-orange {
            background: rgba(245,158,11,.16);
            color: #fbbf24;
        }

        body.dark-mode .icon-red {
            background: rgba(239,68,68,.16);
            color: #f87171;
        }

        body.dark-mode .action-icon {
            background: #334155;
            color: #93c5fd;
        }

        body.dark-mode .action-arrow {
            color: #93c5fd;
        }

        /* RESPONSIVE */
        @media (max-width: 768px) {
            .app-content-header {
                padding-top: 18px;
            }

            .dashboard-title {
                font-size: 1.3rem;
            }

            .stat-card {
                min-height: 115px;
            }

            .stat-card .card-body {
                padding: 15px;
            }

            .stat-number {
                font-size: 1.65rem;
            }

            .welcome-card .card-body {
                padding: 18px;
            }

            .action-card {
                min-height: 165px;
            }

            .admin-name {
                display: none;
            }

            .navbar-brand {
                font-size: .85rem;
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

            <span class="navbar-brand">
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
                        <a href="dashboard.php" class="nav-link active">
                            <p>Dashboard</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="users.php" class="nav-link">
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

                <div class="dashboard-header">

                    <h1 class="dashboard-title">
                        Admin Dashboard
                    </h1>

                    <p class="dashboard-subtitle">
                        Welcome back, <?= $adminName ?>!
                        Here's an overview of your system.
                    </p>

                </div>

            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <!-- STATISTICS -->
                <div class="row mb-2">

                    <div class="col-lg-3 col-md-6 col-12 mb-3">
                        <div class="stat-card">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <div class="stat-label">TOTAL STUDENTS</div>
                                        <div class="stat-number">
                                            <?= (int)$totalStudents ?>
                                        </div>
                                        <p class="stat-description">
                                            Registered student accounts
                                        </p>
                                    </div>
                                    <div class="stat-icon icon-blue">👨‍🎓</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-3 col-md-6 col-12 mb-3">
                        <div class="stat-card">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <div class="stat-label">TOTAL INSTRUCTORS</div>
                                        <div class="stat-number">
                                            <?= (int)$totalInstructors ?>
                                        </div>
                                        <p class="stat-description">
                                            Registered instructor accounts
                                        </p>
                                    </div>
                                    <div class="stat-icon icon-green">👨‍🏫</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-3 col-md-6 col-12 mb-3">
                        <div class="stat-card">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <div class="stat-label">TOTAL APPOINTMENTS</div>
                                        <div class="stat-number">
                                            <?= (int)$totalAppointments ?>
                                        </div>
                                        <p class="stat-description">
                                            All consultation requests
                                        </p>
                                    </div>
                                    <div class="stat-icon icon-orange">📅</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-3 col-md-6 col-12 mb-3">
                        <div class="stat-card">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <div class="stat-label">PENDING REQUESTS</div>
                                        <div class="stat-number">
                                            <?= (int)$pendingRequests ?>
                                        </div>
                                        <p class="stat-description">
                                            Awaiting instructor response
                                        </p>
                                    </div>
                                    <div class="stat-icon icon-red">⏳</div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- WELCOME CARD -->
                <div class="welcome-card">
                    <div class="card-body">

                        <h2 class="welcome-title">
                            Welcome to Your Admin Portal 👋
                        </h2>

                        <p class="welcome-text">
                            Welcome to the Campus Academic Consultation
                            Scheduling and Queue Management System.
                            Use the administrator tools to monitor users,
                            appointments, and consultation queues.
                        </p>

                    </div>
                </div>

                <!-- QUICK ACTIONS -->
                <div class="section-heading">
                    <div>
                        <h2 class="section-title">Quick Actions</h2>
                        <p class="section-subtitle">
                            Access the main administration features.
                        </p>
                    </div>
                </div>

                <div class="row">

                    <div class="col-lg-3 col-md-6 col-12 mb-3">
                        <a href="users.php" class="action-card">
                            <div class="action-icon">👥</div>
                            <div class="action-title">User Management</div>
                            <p class="action-description">
                                Manage student, instructor, and administrator accounts.
                            </p>
                            <div class="action-arrow">Manage users →</div>
                        </a>
                    </div>

                    <div class="col-lg-3 col-md-6 col-12 mb-3">
                        <a href="appointments.php" class="action-card">
                            <div class="action-icon">📅</div>
                            <div class="action-title">Appointments</div>
                            <p class="action-description">
                                Monitor consultation appointment requests and schedules.
                            </p>
                            <div class="action-arrow">View appointments →</div>
                        </a>
                    </div>

                    <div class="col-lg-3 col-md-6 col-12 mb-3">
                        <a href="queue.php" class="action-card">
                            <div class="action-icon">📋</div>
                            <div class="action-title">Queue Management</div>
                            <p class="action-description">
                                Monitor consultation queues and queue status.
                            </p>
                            <div class="action-arrow">Manage queue →</div>
                        </a>
                    </div>

                    <div class="col-lg-3 col-md-6 col-12 mb-3">
                        <a href="reports.php" class="action-card">
                            <div class="action-icon">📊</div>
                            <div class="action-title">Reports</div>
                            <p class="action-description">
                                View system reports and consultation information.
                            </p>
                            <div class="action-arrow">View reports →</div>
                        </a>
                    </div>

                    <div class="col-lg-3 col-md-6 col-12 mb-3">
                        <a href="settings.php" class="action-card">
                            <div class="action-icon">⚙️</div>
                            <div class="action-title">System Settings</div>
                            <p class="action-description">
                                Configure consultation hours, student booking
                                limits, cancellation rules, and instructor approval.
                            </p>
                            <div class="action-arrow">Configure settings →</div>
                        </a>
                    </div>

                </div>

            </div>
        </div>

    </main>

    <!-- FOOTER -->
    <footer class="app-footer">
        <strong>Campus Consultation System</strong>

        <span class="float-end">
            © 2026
        </span>
    </footer>

</div>

<!-- THEME TOGGLE -->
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

    // Original theme storage key preserved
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
