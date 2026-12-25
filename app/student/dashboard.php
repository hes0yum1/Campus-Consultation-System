
<?php
session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "student") {
    header("Location: ../login.php");
    exit;
}

require_once "../config/database.php";

$studentId = (int) $_SESSION["user_id"];
$studentName = htmlspecialchars($_SESSION["full_name"] ?? "Student", ENT_QUOTES, "UTF-8");

// Count all appointments belonging to the student
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM appointments
    WHERE student_id = ?
");
$stmt->execute([$studentId]);
$myAppointments = (int) $stmt->fetchColumn();

// Count pending appointment requests
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM appointments
    WHERE student_id = ?
      AND status = 'pending'
");
$stmt->execute([$studentId]);
$pendingRequests = (int) $stmt->fetchColumn();

// Count completed consultations from the queue
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM consultation_queue q
    INNER JOIN appointments ap
        ON q.appointment_id = ap.id
    WHERE ap.student_id = ?
      AND q.status = 'completed'
");
$stmt->execute([$studentId]);
$completedConsultations = (int) $stmt->fetchColumn();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Student Dashboard | Campus Consultation</title>

    <link rel="stylesheet" href="../../dist/css/adminlte.min.css">

    <style>
        :root {
            --portal-bg: #111827;
            --portal-card: #1f2937;
            --portal-text: #f1f5f9;
            --portal-muted: #9ca3af;
            --portal-border: #374151;
            --portal-soft: #273449;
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
        .app-main {
            background: var(--portal-bg) !important;
        }

        /* HEADER */
        .app-header {
            background: var(--portal-card) !important;
            border-bottom: 1px solid var(--portal-border) !important;
        }

        .navbar-brand,
        .user-name {
            color: var(--portal-text) !important;
        }

        .navbar-brand {
            font-weight: 750 !important;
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
        .dashboard-header {
            margin-bottom: 20px;
        }

        .dashboard-title {
            color: var(--portal-text);
            font-size: 1.55rem;
            font-weight: 800;
            margin-bottom: 6px;
        }

        .dashboard-subtitle {
            color: var(--portal-muted);
            font-size: .9rem;
            margin-bottom: 0;
            line-height: 1.6;
        }

        /* STAT CARDS */
        .stat-card {
            height: 100%;
            min-height: 130px;
            background: var(--portal-card);
            color: var(--portal-text);
            border: 1px solid var(--portal-border);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 3px 12px rgba(0,0,0,.08);
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 7px 18px rgba(0,0,0,.14);
        }

        .stat-card .card-body {
            padding: 19px;
        }

        .stat-label {
            color: var(--portal-muted);
            font-size: .76rem;
            font-weight: 750;
            letter-spacing: .04em;
            margin-bottom: 9px;
        }

        .stat-number {
            color: var(--portal-text);
            font-size: 1.9rem;
            font-weight: 850;
            line-height: 1.1;
            margin-bottom: 7px;
        }

        .stat-description {
            color: var(--portal-muted);
            font-size: .75rem;
            margin: 0;
        }

        .stat-icon {
            width: 46px;
            height: 46px;
            flex: 0 0 46px;
            border-radius: 11px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            font-weight: 800;
        }

        .icon-blue {
            background: rgba(59,130,246,.15);
            color: #60a5fa;
        }

        .icon-orange {
            background: rgba(245,158,11,.15);
            color: #fbbf24;
        }

        .icon-green {
            background: rgba(34,197,94,.15);
            color: #4ade80;
        }

        /* WELCOME CARD */
        .welcome-card {
            background: linear-gradient(115deg, #1e3a8a, #1e40af);
            color: #ffffff;
            border: 1px solid rgba(96,165,250,.25);
            border-radius: 12px;
            overflow: hidden;
            margin-bottom: 25px;
        }

        .welcome-card .card-body {
            padding: 24px;
        }

        .welcome-title {
            color: #ffffff;
            font-size: 1.15rem;
            font-weight: 800;
            margin-bottom: 9px;
        }

        .welcome-text {
            color: #dbeafe;
            font-size: .88rem;
            line-height: 1.7;
            margin-bottom: 0;
            max-width: 750px;
        }

        /* QUICK ACTIONS */
        .section-title {
            color: var(--portal-text);
            font-size: 1.05rem;
            font-weight: 800;
            margin-bottom: 14px;
        }

        .action-card {
            display: block;
            height: 100%;
            min-height: 190px;
            background: var(--portal-card);
            color: var(--portal-text) !important;
            border: 1px solid var(--portal-border);
            border-radius: 11px;
            padding: 18px;
            text-decoration: none !important;
            transition: transform .2s ease, border-color .2s ease, box-shadow .2s ease;
        }

        .action-card:hover {
            transform: translateY(-3px);
            border-color: #3b82f6;
            box-shadow: 0 6px 16px rgba(0,0,0,.12);
        }

        .action-icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            background: var(--portal-soft);
            color: #60a5fa;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            font-weight: 800;
            margin-bottom: 13px;
        }

        .action-title {
            color: var(--portal-text);
            font-weight: 750;
            font-size: .9rem;
            margin-bottom: 7px;
        }

        .action-description {
            color: var(--portal-muted);
            font-size: .77rem;
            line-height: 1.6;
            margin-bottom: 0;
        }

        .action-arrow {
            color: #60a5fa;
            font-size: .78rem;
            font-weight: 750;
            margin-top: 14px;
        }

        /* FOOTER */
        .app-footer {
            background: var(--portal-card) !important;
            color: var(--portal-muted) !important;
            border-top: 1px solid var(--portal-border) !important;
        }

        /* THEME BUTTON */
        .theme-toggle {
            border-radius: 8px;
            font-size: .8rem;
            font-weight: 650;
            padding: 6px 10px;
            min-width: 42px;
        }

        /* LIGHT MODE */
        body.light-mode {
            --portal-bg: #f4f7fb;
            --portal-card: #ffffff;
            --portal-text: #1e293b;
            --portal-muted: #64748b;
            --portal-border: #e5eaf1;
            --portal-soft: #eff6ff;
        }

        body.light-mode .app-header,
        body.light-mode .app-footer {
            background: #ffffff !important;
        }

        body.light-mode .navbar-brand,
        body.light-mode .user-name {
            color: #1e293b !important;
        }

        body.light-mode .stat-card,
        body.light-mode .action-card {
            background: #ffffff;
        }

        body.light-mode .dashboard-title,
        body.light-mode .stat-number,
        body.light-mode .section-title,
        body.light-mode .action-title {
            color: #1e293b;
        }

        /* RESPONSIVE */
        @media (max-width: 768px) {
            .dashboard-title {
                font-size: 1.3rem;
            }

            .stat-card {
                min-height: auto;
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

            .user-name {
                display: none;
            }

            .action-card {
                min-height: 175px;
            }
        }
    </style>
</head>

<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">

<div class="app-wrapper">

    <!-- HEADER -->
    <nav class="app-header navbar navbar-expand bg-body">
        <div class="container-fluid">

            <span class="navbar-brand">
                Campus Consultation System
            </span>

            <div class="ms-auto d-flex align-items-center gap-2">

                <span class="user-name">
                    <?= $studentName ?>
                </span>

                <button
                    type="button"
                    id="themeToggle"
                    class="btn btn-outline-secondary btn-sm theme-toggle"
                    aria-label="Toggle light and dark mode">
                    ☀️
                </button>

                <a href="../logout.php" class="btn btn-danger btn-sm">
                    Logout
                </a>

            </div>
        </div>
    </nav>

    <!-- SIDEBAR -->
    <aside class="app-sidebar bg-dark shadow" data-bs-theme="dark">

        <div class="sidebar-brand">
            <span class="brand-text fw-light">
                Student Portal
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
                        <a href="book_appointment.php" class="nav-link">
                            <p>Book Consultation</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="my_appointments.php" class="nav-link">
                            <p>My Appointments</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="queue_status.php" class="nav-link">
                            <p>Queue Status</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="appointment_history.php" class="nav-link">
                            <p>Appointment History</p>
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
                        Student Dashboard
                    </h1>

                    <p class="dashboard-subtitle">
                        Welcome back, <?= $studentName ?>!
                        Here's an overview of your consultation activities.
                    </p>

                </div>

            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <!-- STATISTICS -->
                <div class="row mb-3">

                    <!-- MY APPOINTMENTS -->
                    <div class="col-lg-4 col-md-6 col-12 mb-3">

                        <div class="stat-card">
                            <div class="card-body">

                                <div class="d-flex justify-content-between align-items-start">

                                    <div>
                                        <div class="stat-label">
                                            MY APPOINTMENTS
                                        </div>

                                        <div class="stat-number">
                                            <?= $myAppointments ?>
                                        </div>

                                        <p class="stat-description">
                                            Total appointment requests
                                        </p>
                                    </div>

                                    <div class="stat-icon icon-blue">
                                        A
                                    </div>

                                </div>

                            </div>
                        </div>

                    </div>

                    <!-- PENDING REQUESTS -->
                    <div class="col-lg-4 col-md-6 col-12 mb-3">

                        <div class="stat-card">
                            <div class="card-body">

                                <div class="d-flex justify-content-between align-items-start">

                                    <div>
                                        <div class="stat-label">
                                            PENDING REQUESTS
                                        </div>

                                        <div class="stat-number">
                                            <?= $pendingRequests ?>
                                        </div>

                                        <p class="stat-description">
                                            Awaiting instructor response
                                        </p>
                                    </div>

                                    <div class="stat-icon icon-orange">
                                        P
                                    </div>

                                </div>

                            </div>
                        </div>

                    </div>

                    <!-- COMPLETED CONSULTATIONS -->
                    <div class="col-lg-4 col-md-6 col-12 mb-3">

                        <div class="stat-card">
                            <div class="card-body">

                                <div class="d-flex justify-content-between align-items-start">

                                    <div>
                                        <div class="stat-label">
                                            COMPLETED CONSULTATIONS
                                        </div>

                                        <div class="stat-number">
                                            <?= $completedConsultations ?>
                                        </div>

                                        <p class="stat-description">
                                            Successfully completed sessions
                                        </p>
                                    </div>

                                    <div class="stat-icon icon-green">
                                        C
                                    </div>

                                </div>

                            </div>
                        </div>

                    </div>

                </div>

                <!-- WELCOME CARD -->
                <div class="welcome-card">

                    <div class="card-body">

                        <h2 class="welcome-title">
                            Welcome to Your Student Portal
                        </h2>

                        <p class="welcome-text">
                            Manage your academic consultations in one place.
                            Browse instructor availability, request appointments,
                            monitor your queue status, and review your consultation records.
                        </p>

                    </div>

                </div>

                <!-- QUICK ACTIONS -->
                <h2 class="section-title">
                    Quick Actions
                </h2>

                <div class="row">

                    <!-- BOOK CONSULTATION -->
                    <div class="col-lg-4 col-md-6 col-12 mb-3">

                        <a href="book_appointment.php" class="action-card">

                            <div class="action-icon">
                                B
                            </div>

                            <div class="action-title">
                                Book Consultation
                            </div>

                            <p class="action-description">
                                Browse instructor availability and request a consultation appointment.
                            </p>

                            <div class="action-arrow">
                                Book now →
                            </div>

                        </a>

                    </div>

                    <!-- MY APPOINTMENTS -->
                    <div class="col-lg-4 col-md-6 col-12 mb-3">

                        <a href="my_appointments.php" class="action-card">

                            <div class="action-icon">
                                A
                            </div>

                            <div class="action-title">
                                My Appointments
                            </div>

                            <p class="action-description">
                                Review your appointments and check their current status.
                            </p>

                            <div class="action-arrow">
                                View appointments →
                            </div>

                        </a>

                    </div>

                    <!-- QUEUE STATUS -->
                    <div class="col-lg-4 col-md-6 col-12 mb-3">

                        <a href="queue_status.php" class="action-card">

                            <div class="action-icon">
                                Q
                            </div>

                            <div class="action-title">
                                Queue Status
                            </div>

                            <p class="action-description">
                                Monitor your queue number and consultation progress.
                            </p>

                            <div class="action-arrow">
                                Check queue →
                            </div>

                        </a>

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

<!-- THEME TOGGLE -->
<script>
    const body = document.body;
    const themeToggle = document.getElementById("themeToggle");

    function applyStudentTheme(theme) {
        if (theme === "light") {
            body.classList.add("light-mode");
            themeToggle.innerHTML = "🌙";
            themeToggle.title = "Switch to dark mode";
        } else {
            body.classList.remove("light-mode");
            themeToggle.innerHTML = "☀️";
            themeToggle.title = "Switch to light mode";
        }
    }

    const savedTheme = localStorage.getItem("studentTheme") || "dark";

    applyStudentTheme(savedTheme);

    themeToggle.addEventListener("click", function () {

        const isLightMode = body.classList.contains("light-mode");

        const newTheme = isLightMode ? "dark" : "light";

        localStorage.setItem("studentTheme", newTheme);

        applyStudentTheme(newTheme);
    });
</script>

<script src="../../dist/js/adminlte.min.js"></script>

</body>
</html>
