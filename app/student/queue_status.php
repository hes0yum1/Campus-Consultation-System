
<?php
session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "student") {
    header("Location: ../login.php");
    exit;
}

require_once "../config/database.php";

$studentId = (int) $_SESSION["user_id"];

// Retrieve the student's queue records
$sql = "SELECT
            q.id AS queue_id,
            q.queue_number,
            q.status AS queue_status,
            q.attendance,
            q.outcome_note,
            q.created_at,
            q.updated_at,
            a.available_date,
            a.start_time,
            a.end_time,
            u.full_name AS instructor_name,
            ap.purpose
        FROM consultation_queue q
        INNER JOIN appointments ap
            ON q.appointment_id = ap.id
        INNER JOIN availability a
            ON ap.availability_id = a.id
        INNER JOIN users u
            ON ap.instructor_id = u.id
        WHERE ap.student_id = ?
        ORDER BY a.available_date DESC, q.queue_number ASC";

$stmt = $conn->prepare($sql);
$stmt->execute([$studentId]);
$queues = $stmt->fetchAll(PDO::FETCH_ASSOC);

function queueBadge($status)
{
    switch ($status) {
        case "waiting":
            return "status-waiting";

        case "in_consultation":
            return "status-consultation";

        case "completed":
            return "status-completed";

        case "cancelled":
            return "status-cancelled";

        default:
            return "status-cancelled";
    }
}

function attendanceLabel($attendance)
{
    switch ($attendance) {
        case "present":
            return "Present";

        case "absent":
            return "Absent";

        default:
            return "Not Recorded";
    }
}

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- Automatically refresh queue information every 15 seconds -->
    <meta http-equiv="refresh" content="15">

    <title>Queue Status | Campus Consultation</title>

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
            font-size: 1.45rem;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .page-subtitle {
            color: var(--portal-muted);
            font-size: .88rem;
            margin-bottom: 0;
        }

        /* REFRESH INFORMATION */
        .refresh-info {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            color: var(--portal-muted);
            font-size: .75rem;
            background: var(--portal-soft);
            border: 1px solid var(--portal-border);
            padding: 7px 11px;
            border-radius: 20px;
            margin-bottom: 17px;
        }

        .refresh-dot {
            width: 7px;
            height: 7px;
            background: #22c55e;
            border-radius: 50%;
            display: inline-block;
        }

        /* QUEUE CARD */
        .queue-card {
            height: 100%;
            background: var(--portal-card);
            color: var(--portal-text);
            border: 1px solid var(--portal-border);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 3px 12px rgba(0,0,0,.07);
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .queue-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 7px 18px rgba(0,0,0,.13);
        }

        .queue-card .card-header {
            background: var(--portal-card);
            border-bottom: 1px solid var(--portal-border);
            padding: 15px 17px;
        }

        .queue-card .card-body {
            padding: 18px;
        }

        .card-heading {
            color: var(--portal-text);
            font-weight: 800;
            font-size: .95rem;
            margin-bottom: 4px;
        }

        .card-subheading {
            color: var(--portal-muted);
            font-size: .76rem;
            margin-bottom: 0;
        }

        /* QUEUE NUMBER */
        .queue-number-container {
            background: var(--portal-soft);
            border: 1px solid var(--portal-border);
            border-radius: 11px;
            padding: 19px 12px;
            margin-bottom: 15px;
        }

        .queue-number {
            color: #60a5fa;
            font-size: 2.7rem;
            line-height: 1.1;
            font-weight: 900;
            margin-bottom: 5px;
        }

        .queue-label {
            color: var(--portal-muted);
            font-size: .7rem;
            font-weight: 800;
            letter-spacing: .07em;
            margin-bottom: 0;
        }

        /* STATUS BADGES */
        .queue-status-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: .7rem;
            font-weight: 800;
            white-space: nowrap;
        }

        .status-waiting {
            background: rgba(245,158,11,.15);
            color: #fbbf24;
            border: 1px solid rgba(245,158,11,.25);
        }

        .status-consultation {
            background: rgba(59,130,246,.15);
            color: #60a5fa;
            border: 1px solid rgba(59,130,246,.25);
        }

        .status-completed {
            background: rgba(34,197,94,.15);
            color: #4ade80;
            border: 1px solid rgba(34,197,94,.25);
        }

        .status-cancelled {
            background: rgba(148,163,184,.15);
            color: #cbd5e1;
            border: 1px solid rgba(148,163,184,.25);
        }

        /* QUEUE INFORMATION */
        .queue-divider {
            border-color: var(--portal-border);
            margin: 14px 0;
        }

        .queue-info {
            margin-bottom: 13px;
            font-size: .81rem;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        .queue-info strong {
            display: block;
            color: var(--portal-muted);
            font-size: .7rem;
            text-transform: uppercase;
            letter-spacing: .04em;
            margin-bottom: 3px;
        }

        .queue-info span {
            color: var(--portal-text);
        }

        .queue-info:last-of-type {
            margin-bottom: 0;
        }

        /* RECORD BOX */
        .record-box {
            background: var(--portal-soft);
            border: 1px solid var(--portal-border);
            border-radius: 9px;
            padding: 13px;
            margin-top: 13px;
        }

        .record-title {
            color: var(--portal-text);
            font-size: .78rem;
            font-weight: 800;
            margin-bottom: 7px;
        }

        .record-value {
            color: var(--portal-muted);
            font-size: .79rem;
            line-height: 1.6;
            white-space: normal;
            overflow-wrap: anywhere;
            margin-bottom: 0;
        }

        .attendance-present {
            color: #4ade80 !important;
            font-weight: 800;
        }

        .attendance-absent {
            color: #f87171 !important;
            font-weight: 800;
        }

        .attendance-pending {
            color: #fbbf24 !important;
            font-weight: 800;
        }

        /* STATUS MESSAGES */
        .queue-alert {
            padding: 11px 13px;
            font-size: .78rem;
            line-height: 1.5;
            border-radius: 8px;
            margin-top: 14px;
            margin-bottom: 0;
        }

        /* EMPTY STATE */
        .empty-state {
            background: var(--portal-card);
            border: 1px solid var(--portal-border);
            border-radius: 12px;
            padding: 45px 20px;
            text-align: center;
        }

        .empty-icon {
            width: 65px;
            height: 65px;
            border-radius: 16px;
            background: rgba(37,99,235,.15);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            margin: 0 auto 15px;
        }

        .empty-state h4 {
            color: var(--portal-text);
            font-weight: 800;
            margin-bottom: 8px;
        }

        .empty-state p {
            color: var(--portal-muted);
            font-size: .83rem;
            max-width: 430px;
            line-height: 1.6;
            margin: 0 auto 17px;
        }

        .empty-action {
            border-radius: 8px;
            font-size: .82rem;
            font-weight: 700;
            padding: 9px 15px;
        }

        /* FOOTER */
        .app-footer {
            background: var(--portal-card) !important;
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
        body.light-mode .app-footer,
        body.light-mode .queue-card,
        body.light-mode .queue-card .card-header,
        body.light-mode .empty-state {
            background: #fff !important;
        }

        body.light-mode .navbar-brand,
        body.light-mode .user-name,
        body.light-mode .card-heading,
        body.light-mode .record-title,
        body.light-mode .empty-state h4 {
            color: #1e293b !important;
        }

        body.light-mode .queue-info span {
            color: #1e293b;
        }

        body.light-mode .queue-number-container,
        body.light-mode .record-box,
        body.light-mode .refresh-info {
            background: #eff6ff;
            border-color: #dbeafe;
        }

        body.light-mode .queue-number {
            color: #2563eb;
        }

        body.light-mode .record-value {
            color: #475569;
        }

        /* RESPONSIVE */
        @media (max-width: 768px) {

            .page-title {
                font-size: 1.25rem;
            }

            .queue-card .card-body {
                padding: 14px;
            }

            .queue-card .card-header {
                padding: 13px 14px;
            }

            .queue-number {
                font-size: 2.3rem;
            }

            .user-name {
                display: none;
            }

            .empty-state {
                padding: 32px 15px;
            }

        }

    </style>

</head>

<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">

<div class="app-wrapper">

    <!-- HEADER -->
    <nav class="app-header navbar navbar-expand bg-body">

        <div class="container-fluid">

            <span class="navbar-brand fw-bold">
                Campus Consultation System
            </span>

            <div class="ms-auto d-flex align-items-center gap-2">

                <span class="user-name">
                    <?= h($_SESSION["full_name"] ?? "Student") ?>
                </span>

                <button
                    type="button"
                    id="themeToggle"
                    class="btn btn-outline-secondary btn-sm theme-toggle"
                >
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
                        <a href="dashboard.php" class="nav-link">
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
                        <a href="queue_status.php" class="nav-link active">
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

                <div class="page-header">

                    <h1 class="page-title">
                        My Queue Status
                    </h1>

                    <p class="page-subtitle">
                        Monitor your consultation queue and view your attendance and consultation records.
                    </p>

                </div>

            </div>

        </div>

        <div class="app-content">

            <div class="container-fluid">

                <!-- AUTO REFRESH INDICATOR -->
                <div class="refresh-info">
                    <span class="refresh-dot"></span>
                    Queue information refreshes automatically every 15 seconds.
                </div>

                <?php if ($queues): ?>

                    <div class="row">

                        <?php foreach ($queues as $queue): ?>

                            <?php
                            $status = $queue["queue_status"];
                            $badge = queueBadge($status);

                            $attendance = $queue["attendance"] ?? "not_recorded";

                            $attendanceClass = "attendance-pending";

                            if ($attendance === "present") {
                                $attendanceClass = "attendance-present";
                            } elseif ($attendance === "absent") {
                                $attendanceClass = "attendance-absent";
                            }
                            ?>

                            <div class="col-lg-6 col-md-6 col-12 mb-3">

                                <div class="card queue-card">

                                    <div class="card-header">

                                        <div class="d-flex justify-content-between align-items-start gap-2">

                                            <div>
                                                <h3 class="card-heading">
                                                    Consultation Queue
                                                </h3>

                                                <p class="card-subheading">
                                                    Your appointment queue information
                                                </p>
                                            </div>

                                            <span class="queue-status-badge <?= h($badge) ?>">
                                                <?= h(
                                                    ucwords(str_replace("_", " ", $status))
                                                ) ?>
                                            </span>

                                        </div>

                                    </div>

                                    <div class="card-body">

                                        <!-- QUEUE NUMBER -->
                                        <div class="queue-number-container text-center">

                                            <h1 class="queue-number">
                                                #<?= (int) $queue["queue_number"] ?>
                                            </h1>

                                            <p class="queue-label">
                                                YOUR QUEUE NUMBER
                                            </p>

                                        </div>

                                        <hr class="queue-divider">

                                        <!-- APPOINTMENT INFORMATION -->
                                        <div class="queue-info">

                                            <strong>Instructor</strong>

                                            <span>
                                                <?= h($queue["instructor_name"]) ?>
                                            </span>

                                        </div>

                                        <div class="queue-info">

                                            <strong>Consultation Date</strong>

                                            <span>
                                                <?= date(
                                                    "M d, Y",
                                                    strtotime($queue["available_date"])
                                                ) ?>
                                            </span>

                                        </div>

                                        <div class="queue-info">

                                            <strong>Consultation Time</strong>

                                            <span>

                                                <?= date(
                                                    "h:i A",
                                                    strtotime($queue["start_time"])
                                                ) ?>

                                                -

                                                <?= date(
                                                    "h:i A",
                                                    strtotime($queue["end_time"])
                                                ) ?>

                                            </span>

                                        </div>

                                        <div class="queue-info">

                                            <strong>Consultation Purpose</strong>

                                            <span>
                                                <?= nl2br(h($queue["purpose"])) ?>
                                            </span>

                                        </div>

                                        <!-- ATTENDANCE -->
                                        <div class="record-box">

                                            <div class="record-title">
                                                Attendance Record
                                            </div>

                                            <p class="record-value <?= h($attendanceClass) ?>">
                                                <?= h(attendanceLabel($attendance)) ?>
                                            </p>

                                        </div>

                                        <!-- CONSULTATION OUTCOME -->
                                        <div class="record-box">

                                            <div class="record-title">
                                                Consultation Outcome
                                            </div>

                                            <p class="record-value">

                                                <?php if (!empty($queue["outcome_note"])): ?>

                                                    <?= nl2br(h($queue["outcome_note"])) ?>

                                                <?php else: ?>

                                                    Not recorded yet.

                                                <?php endif; ?>

                                            </p>

                                        </div>

                                        <!-- QUEUE STATUS MESSAGE -->
                                        <?php if ($status === "waiting"): ?>

                                            <div class="alert alert-warning queue-alert">
                                                Your appointment is in the queue.
                                                Please wait for your turn.
                                            </div>

                                        <?php elseif ($status === "in_consultation"): ?>

                                            <div class="alert alert-primary queue-alert">
                                                Your consultation is currently in progress.
                                            </div>

                                        <?php elseif ($status === "completed"): ?>

                                            <div class="alert alert-success queue-alert">
                                                Your consultation has been completed.
                                                Thank you!
                                            </div>

                                        <?php elseif ($status === "cancelled"): ?>

                                            <div class="alert alert-secondary queue-alert">
                                                This queue entry has been cancelled.
                                            </div>

                                        <?php endif; ?>

                                    </div>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php else: ?>

                    <!-- EMPTY STATE -->
                    <div class="empty-state">

                        <div class="empty-icon">
                            📋
                        </div>

                        <h4>
                            No Queue Information Yet
                        </h4>

                        <p>
                            Your approved appointment has not yet been added
                            to the consultation queue. Once your appointment
                            is included in the queue, its status will appear here.
                        </p>

                        <a
                            href="my_appointments.php"
                            class="btn btn-primary btn-sm empty-action"
                        >
                            View My Appointments
                        </a>

                    </div>

                <?php endif; ?>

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

<!-- STUDENT THEME SCRIPT -->
<script>

    const body = document.body;
    const themeToggle = document.getElementById("themeToggle");

    function applyStudentTheme(theme) {

        if (theme === "light") {

            body.classList.add("light-mode");
            themeToggle.innerHTML = "🌙";

        } else {

            body.classList.remove("light-mode");
            themeToggle.innerHTML = "☀️";

        }

    }

    // Use the same theme preference as the Student Dashboard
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
