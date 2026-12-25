
<?php
session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "instructor") {
    header("Location: ../login.php");
    exit;
}

require_once "../config/database.php";

$instructorId = $_SESSION["user_id"];
$instructorName = htmlspecialchars($_SESSION["full_name"]);

// Total appointments assigned to this instructor
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM appointments
    WHERE instructor_id = ?
");
$stmt->execute([$instructorId]);
$totalAppointments = $stmt->fetchColumn();

// Pending appointment requests
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM appointments
    WHERE instructor_id = ?
      AND status = 'pending'
");
$stmt->execute([$instructorId]);
$pendingRequests = $stmt->fetchColumn();

// Completed consultations
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM consultation_queue q
    INNER JOIN appointments ap
        ON q.appointment_id = ap.id
    WHERE ap.instructor_id = ?
      AND q.status = 'completed'
");
$stmt->execute([$instructorId]);
$completedConsultations = $stmt->fetchColumn();

// Today's queue
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM consultation_queue q
    INNER JOIN appointments ap
        ON q.appointment_id = ap.id
    INNER JOIN availability a
        ON ap.availability_id = a.id
    WHERE ap.instructor_id = ?
      AND a.available_date = CURDATE()
");
$stmt->execute([$instructorId]);
$todayQueue = $stmt->fetchColumn();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Instructor Dashboard | Campus Consultation</title>

    <link rel="stylesheet" href="../../dist/css/adminlte.min.css">

    <style>
        :root {
            color-scheme: light;
            --page-bg: #f4f7fb;
            --card-bg: #ffffff;
            --card-inner: #f8fafc;
            --border-color: #e2e8f0;
            --text-main: #1e293b;
            --text-muted: #64748b;
            --blue: #2563eb;
            --sidebar-bg: #111827;
            --header-bg: #ffffff;
        }

        body {
            background: var(--page-bg) !important;
            color: var(--text-main) !important;
            transition: background .25s, color .25s;
        }

        .app-wrapper,
        .app-main {
            background: var(--page-bg) !important;
        }

        .app-header {
            background: var(--header-bg) !important;
            border-bottom: 1px solid var(--border-color);
        }

        .navbar-brand {
            color: var(--text-main) !important;
            font-weight: 700;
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

        .app-content-header h3 {
            font-weight: 800;
            color: var(--text-main) !important;
        }

        .dashboard-description {
            color: var(--text-muted) !important;
        }

        .dashboard-stat {
            background: var(--card-bg) !important;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            min-height: 130px;
            padding: 20px;
            box-shadow: 0 3px 10px rgba(15, 23, 42, .04);
            transition: transform .2s, box-shadow .2s;
        }

        .dashboard-stat:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 18px rgba(15, 23, 42, .09);
        }

        .stat-label {
            font-size: 12px;
            font-weight: 700;
            letter-spacing: .5px;
            text-transform: uppercase;
            color: var(--text-muted) !important;
        }

        .stat-number {
            font-size: 30px;
            font-weight: 800;
            margin: 8px 0;
            color: var(--text-main) !important;
        }

        .stat-description {
            font-size: 12px;
            color: var(--text-muted) !important;
        }

        .stat-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 44px;
            height: 44px;
            border-radius: 10px;
            font-size: 18px;
            font-weight: 800;
        }

        .icon-blue {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .icon-yellow {
            background: #fef3c7;
            color: #b45309;
        }

        .icon-green {
            background: #d1fae5;
            color: #047857;
        }

        .icon-purple {
            background: #ede9fe;
            color: #6d28d9;
        }

        .dashboard-card {
            background: var(--card-bg) !important;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            overflow: hidden;
        }

        .dashboard-card-header {
            padding: 16px 20px;
            border-bottom: 1px solid var(--border-color);
        }

        .dashboard-card-header h5 {
            margin: 0;
            font-weight: 700;
            color: var(--text-main) !important;
        }

        .dashboard-card-body {
            padding: 20px;
        }

        .welcome-panel {
            background: var(--card-inner) !important;
            border: 1px solid var(--border-color);
            border-radius: 10px;
            padding: 20px;
        }

        .welcome-panel h5 {
            font-weight: 700;
            color: var(--text-main) !important;
            margin-bottom: 10px;
        }

        .welcome-panel p {
            color: var(--text-muted) !important;
            margin-bottom: 0;
            line-height: 1.7;
        }

        .quick-action-card {
            background: var(--card-bg) !important;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 18px;
            height: 100%;
            transition: .2s;
        }

        .quick-action-card:hover {
            transform: translateY(-3px);
            border-color: #93c5fd;
            box-shadow: 0 6px 15px rgba(15, 23, 42, .06);
        }

        .quick-action-card h6 {
            font-weight: 700;
            color: var(--text-main) !important;
            margin-top: 12px;
        }

        .quick-action-card p {
            color: var(--text-muted) !important;
            font-size: 13px;
            line-height: 1.6;
        }

        .quick-action-link {
            font-weight: 700;
            color: #2563eb !important;
            text-decoration: none;
        }

        .quick-action-link:hover {
            color: #1d4ed8 !important;
            text-decoration: underline;
        }

        .section-heading {
            color: var(--text-main) !important;
            font-weight: 800;
        }

        .app-footer {
            background: var(--header-bg) !important;
            border-top: 1px solid var(--border-color);
            color: var(--text-muted) !important;
        }

        .theme-toggle {
            border: 1px solid var(--border-color);
            background: var(--card-bg);
            color: var(--text-main);
            border-radius: 8px;
            width: 40px;
            height: 36px;
            cursor: pointer;
            font-size: 17px;
        }

        .theme-toggle:hover {
            background: var(--card-inner);
        }

        /* DARK MODE */
        body.dark-mode {
            color-scheme: dark;
            --page-bg: #111827;
            --card-bg: #1e293b;
            --card-inner: #172033;
            --border-color: #334155;
            --text-main: #f1f5f9;
            --text-muted: #a0aec0;
            --header-bg: #1e293b;
        }

        body.dark-mode .app-header,
        body.dark-mode .app-footer {
            background: #1e293b !important;
        }

        body.dark-mode .app-sidebar {
            background: #0f172a !important;
        }

        body.dark-mode .dashboard-stat,
        body.dark-mode .dashboard-card,
        body.dark-mode .quick-action-card {
            background: #1e293b !important;
            border-color: #334155 !important;
        }

        body.dark-mode .welcome-panel {
            background: #172033 !important;
            border-color: #334155 !important;
        }

        body.dark-mode .icon-blue {
            background: rgba(59,130,246,.18);
            color: #93c5fd;
        }

        body.dark-mode .icon-yellow {
            background: rgba(245,158,11,.18);
            color: #fcd34d;
        }

        body.dark-mode .icon-green {
            background: rgba(16,185,129,.18);
            color: #6ee7b7;
        }

        body.dark-mode .icon-purple {
            background: rgba(139,92,246,.18);
            color: #c4b5fd;
        }

        body.dark-mode .quick-action-link {
            color: #93c5fd !important;
        }

        body.dark-mode .quick-action-link:hover {
            color: #bfdbfe !important;
        }

        body.dark-mode .quick-action-card:hover {
            border-color: #475569 !important;
        }

        body.dark-mode .theme-toggle {
            background: #1e293b;
            border-color: #475569;
            color: #f8fafc;
        }

        @media (min-width: 992px) {
            .app-content .row > [class*="col-lg-3"] {
                display: flex;
            }
        }

        @media (max-width: 768px) {
            .dashboard-stat {
                margin-bottom: 15px;
            }

            .app-content-header {
                padding-bottom: 0;
            }

            .quick-action-card {
                margin-bottom: 15px;
            }

            .navbar-brand {
                font-size: 15px;
            }
        }

        /* ==========================================
           DASHBOARD UI POLISH
           UI-only enhancements; existing PHP logic
           and navigation remain unchanged.
        ========================================== */

        .app-content-header {
            padding: 24px 0 10px;
        }

        .app-content-header h3 {
            font-size: 1.55rem;
            letter-spacing: -.4px;
            margin-bottom: 6px;
        }

        .dashboard-description {
            font-size: .92rem;
            line-height: 1.6;
            margin-bottom: 0;
        }

        .dashboard-stat {
            position: relative;
            min-height: 142px;
            height: 100%;
            width: 100%;
            padding: 21px;
            display: flex;
            align-items: center;
        }

        .dashboard-stat > .d-flex {
            width: 100%;
            min-width: 0;
            gap: 12px;
        }

        .dashboard-stat > .d-flex > div:first-child {
            min-width: 0;
            flex: 1 1 auto;
        }

        .dashboard-stat .stat-label {
            font-size: 11px;
            letter-spacing: .35px;
            line-height: 1.35;
        }

        @media (min-width: 992px) {
            .dashboard-stat .stat-label {
                white-space: nowrap;
            }
        }

        .dashboard-stat::before {
            content: "";
            position: absolute;
            inset: 0 auto 0 0;
            width: 4px;
            border-radius: 12px 0 0 12px;
            background: var(--blue);
        }

        .row > div:nth-child(2) .dashboard-stat::before {
            background: #d97706;
        }

        .row > div:nth-child(3) .dashboard-stat::before {
            background: #059669;
        }

        .row > div:nth-child(4) .dashboard-stat::before {
            background: #7c3aed;
        }

        .stat-number {
            font-size: clamp(27px, 3vw, 34px);
            letter-spacing: -1px;
            font-variant-numeric: tabular-nums;
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 13px;
            font-size: 17px;
            box-shadow: inset 0 0 0 1px rgba(15,23,42,.04);
        }

        .dashboard-card {
            box-shadow: 0 3px 12px rgba(15,23,42,.045);
        }

        .dashboard-card-header {
            padding: 17px 21px;
            background: var(--card-bg);
        }

        .dashboard-card-body {
            padding: 21px;
        }

        .welcome-panel {
            position: relative;
            padding: 23px 24px;
            border-radius: 12px;
        }

        .welcome-panel h5 {
            font-size: 1.05rem;
        }

        .welcome-panel p {
            max-width: 850px;
            font-size: .9rem;
        }

        .section-heading {
            font-size: 1.08rem;
            margin-top: 26px;
        }

        .quick-action-card {
            position: relative;
            padding: 21px;
            box-shadow: 0 3px 10px rgba(15,23,42,.035);
        }

        .quick-action-card h6 {
            font-size: .98rem;
            margin-top: 15px;
            margin-bottom: 7px;
        }

        .quick-action-card p {
            min-height: 42px;
            margin-bottom: 14px;
        }

        .quick-action-link {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: .85rem;
        }

        .theme-toggle {
            transition: background .2s, border-color .2s, transform .2s;
        }

        .theme-toggle:hover {
            transform: translateY(-1px);
        }

        body.dark-mode .dashboard-stat,
        body.dark-mode .dashboard-card,
        body.dark-mode .quick-action-card {
            box-shadow: 0 4px 14px rgba(0,0,0,.12);
        }

        body.dark-mode .dashboard-stat::before {
            opacity: .9;
        }

        @media (max-width: 768px) {
            .app-content-header {
                padding-top: 18px;
            }

            .dashboard-stat {
                min-height: 118px;
                padding: 17px;
            }

            .stat-number {
                font-size: 27px;
            }

            .dashboard-card-header,
            .dashboard-card-body {
                padding: 16px;
            }

            .welcome-panel {
                padding: 18px;
            }

            .quick-action-card p {
                min-height: 0;
            }
        }

    </style>
</head>

<body class="layout-fixed sidebar-expand-lg">

<div class="app-wrapper">

    <!-- Header -->
    <nav class="app-header navbar navbar-expand">
        <div class="container-fluid">

            <span class="navbar-brand">
                Campus Consultation System
            </span>

            <div class="ms-auto d-flex align-items-center gap-2">

                <span class="me-1">
                    <?= $instructorName ?>
                </span>

                <button
                    type="button"
                    class="theme-toggle"
                    id="themeToggle"
                    title="Toggle dark/light mode"
                    aria-label="Toggle dark/light mode"
                >
                    🌙
                </button>

                <a href="../logout.php" class="btn btn-danger btn-sm">
                    Logout
                </a>

            </div>
        </div>
    </nav>

    <!-- Sidebar -->
    <aside class="app-sidebar shadow" data-bs-theme="dark">

        <div class="sidebar-brand">
            <span class="brand-text">
                Instructor Portal
            </span>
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
                        <a href="availability.php" class="nav-link">
                            <p>Manage Availability</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="appointments.php" class="nav-link">
                            <p>Appointment Requests</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="queue.php" class="nav-link">
                            <p>Queue Management</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="history.php" class="nav-link">
                            <p>Consultation History</p>
                        </a>
                    </li>

                </ul>

            </nav>
        </div>

    </aside>

    <!-- Main Content -->
    <main class="app-main">

        <!-- Page Header -->
        <div class="app-content-header">
            <div class="container-fluid">

                <h3>Instructor Dashboard</h3>

                <p class="dashboard-description">
                    Welcome back, <?= $instructorName ?>!
                    Here's an overview of your consultation activities.
                </p>

            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <!-- Statistics -->
                <div class="row">

                    <!-- Total Appointments -->
                    <div class="col-lg-3 col-md-6 col-12 mb-3">
                        <div class="dashboard-stat">

                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <div class="stat-label">
                                        Total Appointments
                                    </div>

                                    <div class="stat-number">
                                        <?= $totalAppointments ?>
                                    </div>

                                    <div class="stat-description">
                                        All assigned appointments
                                    </div>
                                </div>

                                <div class="stat-icon icon-blue">
                                    A
                                </div>
                            </div>

                        </div>
                    </div>

                    <!-- Pending Requests -->
                    <div class="col-lg-3 col-md-6 col-12 mb-3">
                        <div class="dashboard-stat">

                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <div class="stat-label">
                                        Pending Requests
                                    </div>

                                    <div class="stat-number">
                                        <?= $pendingRequests ?>
                                    </div>

                                    <div class="stat-description">
                                        Awaiting your response
                                    </div>
                                </div>

                                <div class="stat-icon icon-yellow">
                                    P
                                </div>
                            </div>

                        </div>
                    </div>

                    <!-- Completed Consultations -->
                    <div class="col-lg-3 col-md-6 col-12 mb-3">
                        <div class="dashboard-stat">

                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <div class="stat-label">
                                        Completed Consultations
                                    </div>

                                    <div class="stat-number">
                                        <?= $completedConsultations ?>
                                    </div>

                                    <div class="stat-description">
                                        Successfully completed sessions
                                    </div>
                                </div>

                                <div class="stat-icon icon-green">
                                    C
                                </div>
                            </div>

                        </div>
                    </div>

                    <!-- Today's Queue -->
                    <div class="col-lg-3 col-md-6 col-12 mb-3">
                        <div class="dashboard-stat">

                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <div class="stat-label">
                                        Today's Queue
                                    </div>

                                    <div class="stat-number">
                                        <?= $todayQueue ?>
                                    </div>

                                    <div class="stat-description">
                                        Scheduled for today
                                    </div>
                                </div>

                                <div class="stat-icon icon-purple">
                                    Q
                                </div>
                            </div>

                        </div>
                    </div>

                </div>

                <!-- Overview -->
                <div class="dashboard-card mb-4">

                    <div class="dashboard-card-header">
                        <h5>Instructor Overview</h5>
                    </div>

                    <div class="dashboard-card-body">

                        <div class="welcome-panel">

                            <h5>
                                Welcome to Your Instructor Portal
                            </h5>

                            <p>
                                You can use this portal to manage your consultation schedules,
                                review student appointment requests, monitor your consultation
                                queue, and keep track of completed sessions.
                            </p>

                        </div>

                    </div>

                </div>

                <!-- Quick Actions -->
                <h4 class="section-heading mb-3">
                    Quick Actions
                </h4>

                <div class="row">

                    <!-- Availability -->
                    <div class="col-lg-4 col-md-6 col-12 mb-3">
                        <div class="quick-action-card">

                            <div class="stat-icon icon-blue">
                                S
                            </div>

                            <h6>Manage Availability</h6>

                            <p>
                                Create and manage your consultation schedules
                                and available time slots.
                            </p>

                            <a href="availability.php" class="quick-action-link">
                                Manage schedules →
                            </a>

                        </div>
                    </div>

                    <!-- Appointment Requests -->
                    <div class="col-lg-4 col-md-6 col-12 mb-3">
                        <div class="quick-action-card">

                            <div class="stat-icon icon-yellow">
                                A
                            </div>

                            <h6>Appointment Requests</h6>

                            <p>
                                Review incoming consultation requests
                                and manage appointment decisions.
                            </p>

                            <a href="appointments.php" class="quick-action-link">
                                View requests →
                            </a>

                        </div>
                    </div>

                    <!-- Queue -->
                    <div class="col-lg-4 col-md-6 col-12 mb-3">
                        <div class="quick-action-card">

                            <div class="stat-icon icon-green">
                                Q
                            </div>

                            <h6>Queue Management</h6>

                            <p>
                                Monitor students in the queue and update
                                their consultation progress.
                            </p>

                            <a href="queue.php" class="quick-action-link">
                                Manage queue →
                            </a>

                        </div>
                    </div>

                </div>

            </div>
        </div>

    </main>

    <!-- Footer -->
    <footer class="app-footer">
        <strong>Campus Consultation System</strong>
        <span class="float-end">© 2026</span>
    </footer>

</div>

<script src="../../dist/js/adminlte.min.js"></script>

<script>
    const themeToggle = document.getElementById("themeToggle");

    // Light Mode is the default theme
    const savedTheme = localStorage.getItem("campusTheme");

    if (savedTheme === "dark") {
        document.body.classList.add("dark-mode");
        themeToggle.textContent = "☀️";
    } else {
        document.body.classList.remove("dark-mode");
        themeToggle.textContent = "🌙";
        localStorage.setItem("campusTheme", "light");
    }

    // Toggle theme
    themeToggle.addEventListener("click", function () {
        document.body.classList.toggle("dark-mode");

        const isDark = document.body.classList.contains("dark-mode");

        localStorage.setItem(
            "campusTheme",
            isDark ? "dark" : "light"
        );

        themeToggle.textContent = isDark ? "☀️" : "🌙";
    });
</script>

</body>
</html>
