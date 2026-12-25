
<?php
session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "student") {
    header("Location: ../login.php");
    exit;
}

require_once "../config/database.php";

$studentId = (int) $_SESSION["user_id"];

// Retrieve all appointments and related consultation records
$sql = "SELECT
            ap.id AS appointment_id,
            ap.status AS appointment_status,
            ap.purpose,
            a.available_date,
            a.start_time,
            a.end_time,
            u.full_name AS instructor_name,
            q.queue_number,
            q.status AS queue_status,
            q.attendance,
            q.outcome_note
        FROM appointments ap
        INNER JOIN availability a
            ON ap.availability_id = a.id
        INNER JOIN users u
            ON ap.instructor_id = u.id
        LEFT JOIN consultation_queue q
            ON ap.id = q.appointment_id
        WHERE ap.student_id = ?
        ORDER BY a.available_date DESC, a.start_time DESC";

$stmt = $conn->prepare($sql);
$stmt->execute([$studentId]);
$appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count appointment records
$totalAppointments = count($appointments);

$completedCount = 0;
$cancelledCount = 0;
$declinedCount = 0;

foreach ($appointments as $appointment) {

    $appointmentStatus = strtolower($appointment["appointment_status"]);
    $queueStatus = strtolower($appointment["queue_status"] ?? "");

    if ($queueStatus === "completed") {
        $completedCount++;
    } elseif ($appointmentStatus === "cancelled" || $queueStatus === "cancelled") {
        $cancelledCount++;
    } elseif ($appointmentStatus === "declined") {
        $declinedCount++;
    }
}

// Appointment status badge
function appointmentStatusClass($status)
{
    switch (strtolower($status)) {

        case "approved":
            return "status-approved";

        case "pending":
            return "status-pending";

        case "declined":
            return "status-declined";

        case "cancelled":
            return "status-cancelled";

        default:
            return "status-default";
    }
}

// Attendance label
function historyAttendance($attendance)
{
    if ($attendance === "present") {
        return "Present";
    }

    if ($attendance === "absent") {
        return "Absent";
    }

    return "Not Recorded";
}

// Queue status badge
function historyQueueClass($status)
{
    switch (strtolower($status)) {

        case "waiting":
            return "queue-waiting";

        case "in_consultation":
            return "queue-consultation";

        case "completed":
            return "queue-completed";

        case "cancelled":
            return "queue-cancelled";

        default:
            return "queue-default";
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

    <title>Appointment History | Campus Consultation</title>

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
            color: var(--portal-muted) !important;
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
            margin-bottom: 19px;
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

        /* STAT CARDS */
        .history-stat {
            background: var(--portal-card);
            border: 1px solid var(--portal-border);
            border-radius: 11px;
            padding: 17px;
            height: 100%;
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .history-stat:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 14px rgba(0,0,0,.12);
        }

        .stat-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 12px;
        }

        .stat-label {
            color: var(--portal-muted);
            font-size: .72rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .035em;
        }

        .stat-icon {
            width: 35px;
            height: 35px;
            min-width: 35px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 9px;
            font-size: 1.1rem;
        }

        .icon-total {
            background: rgba(59,130,246,.16);
        }

        .icon-completed {
            background: rgba(34,197,94,.15);
        }

        .icon-cancelled {
            background: rgba(148,163,184,.15);
        }

        .icon-declined {
            background: rgba(239,68,68,.15);
        }

        .stat-number {
            color: var(--portal-text);
            font-size: 1.85rem;
            font-weight: 900;
            line-height: 1.1;
        }

        .stat-description {
            color: var(--portal-muted);
            font-size: .72rem;
            margin-top: 6px;
        }

        /* HISTORY CARD */
        .history-card {
            background: var(--portal-card);
            color: var(--portal-text);
            border: 1px solid var(--portal-border);
            border-radius: 11px;
            overflow: hidden;
        }

        .history-card .card-header {
            background: var(--portal-card);
            border-bottom: 1px solid var(--portal-border);
            padding: 16px 18px;
        }

        .history-card .card-body {
            padding: 17px;
        }

        .card-heading {
            color: var(--portal-text);
            font-size: .95rem;
            font-weight: 800;
            margin-bottom: 4px;
        }

        .card-subheading {
            color: var(--portal-muted);
            font-size: .77rem;
            margin-bottom: 0;
        }

        /* TABLE */
        .table-responsive {
            border-radius: 9px;
        }

        .history-table {
            min-width: 1050px;
            margin-bottom: 0;
            border-color: var(--portal-border) !important;
        }

        .history-table thead th {
            background: var(--portal-soft);
            color: var(--portal-muted);
            font-size: .7rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .035em;
            padding: 12px;
            white-space: nowrap;
            border-color: var(--portal-border) !important;
        }

        .history-table tbody td {
            background: var(--portal-card);
            color: var(--portal-text);
            font-size: .78rem;
            padding: 13px 12px;
            vertical-align: middle;
            border-color: var(--portal-border) !important;
        }

        .history-table tbody tr {
            transition: background .15s ease;
        }

        .history-table tbody tr:hover td {
            background: var(--portal-soft);
        }

        .instructor-name {
            font-weight: 700;
            color: var(--portal-text);
            min-width: 120px;
        }

        .date-cell,
        .time-cell {
            white-space: nowrap;
        }

        .purpose-cell {
            min-width: 160px;
            max-width: 230px;
            white-space: normal;
            overflow-wrap: anywhere;
            line-height: 1.5;
        }

        /* STATUS BADGES */
        .status-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: .68rem;
            font-weight: 800;
            white-space: nowrap;
        }

        .status-approved {
            background: rgba(34,197,94,.15);
            color: #4ade80;
        }

        .status-pending {
            background: rgba(245,158,11,.15);
            color: #fbbf24;
        }

        .status-declined {
            background: rgba(239,68,68,.15);
            color: #f87171;
        }

        .status-cancelled {
            background: rgba(148,163,184,.15);
            color: #cbd5e1;
        }

        .status-default {
            background: rgba(59,130,246,.15);
            color: #60a5fa;
        }

        .queue-waiting {
            background: rgba(245,158,11,.15);
            color: #fbbf24;
        }

        .queue-consultation {
            background: rgba(59,130,246,.15);
            color: #60a5fa;
        }

        .queue-completed {
            background: rgba(34,197,94,.15);
            color: #4ade80;
        }

        .queue-cancelled {
            background: rgba(148,163,184,.15);
            color: #cbd5e1;
        }

        .queue-default {
            background: rgba(59,130,246,.15);
            color: #60a5fa;
        }

        /* QUEUE NUMBER */
        .queue-number {
            display: inline-block;
            color: #60a5fa;
            background: rgba(59,130,246,.12);
            border-radius: 6px;
            padding: 4px 8px;
            font-weight: 900;
            white-space: nowrap;
        }

        .not-available {
            color: var(--portal-muted);
            font-size: .75rem;
        }

        /* ATTENDANCE */
        .attendance-present {
            color: #4ade80;
            font-weight: 800;
        }

        .attendance-absent {
            color: #f87171;
            font-weight: 800;
        }

        .attendance-pending {
            color: #fbbf24;
            font-weight: 700;
        }

        /* OUTCOME */
        .outcome-text {
            min-width: 130px;
            max-width: 230px;
            white-space: normal;
            overflow-wrap: anywhere;
            color: var(--portal-muted);
            line-height: 1.5;
        }

        /* EMPTY STATE */
        .empty-state {
            text-align: center;
            padding: 42px 18px;
        }

        .empty-icon {
            width: 62px;
            height: 62px;
            border-radius: 15px;
            background: rgba(37,99,235,.15);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            margin: 0 auto 14px;
        }

        .empty-state h5 {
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
        body.light-mode .history-stat,
        body.light-mode .history-card,
        body.light-mode .history-card .card-header {
            background: #fff !important;
        }

        body.light-mode .navbar-brand,
        body.light-mode .user-name,
        body.light-mode .card-heading,
        body.light-mode .stat-number,
        body.light-mode .empty-state h5,
        body.light-mode .instructor-name {
            color: #1e293b !important;
        }

        body.light-mode .history-table thead th {
            background: #f1f5f9 !important;
            color: #64748b !important;
        }

        body.light-mode .history-table tbody td {
            background: #fff !important;
            color: #1e293b !important;
        }

        body.light-mode .history-table tbody tr:hover td {
            background: #f8fafc !important;
        }

        body.light-mode .queue-number {
            color: #2563eb;
            background: #eff6ff;
        }

        body.light-mode .status-cancelled,
        body.light-mode .queue-cancelled {
            color: #64748b;
        }

        /* RESPONSIVE */
        @media (max-width: 768px) {

            .page-title {
                font-size: 1.25rem;
            }

            .history-card .card-body {
                padding: 12px;
            }

            .history-stat {
                padding: 13px;
            }

            .stat-number {
                font-size: 1.55rem;
            }

            .stat-label {
                font-size: .66rem;
            }

            .stat-icon {
                width: 30px;
                height: 30px;
                min-width: 30px;
                font-size: .95rem;
            }

            .user-name {
                display: none;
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
                        <a href="queue_status.php" class="nav-link">
                            <p>Queue Status</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="appointment_history.php" class="nav-link active">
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
                        Appointment History
                    </h1>

                    <p class="page-subtitle">
                        Review your consultation appointments, attendance, and recorded outcomes.
                    </p>

                </div>

            </div>

        </div>

        <div class="app-content">

            <div class="container-fluid">

                <!-- STATISTICS -->
                <div class="row">

                    <div class="col-lg-3 col-md-6 col-6 mb-3">

                        <div class="history-stat">

                            <div class="stat-top">

                                <div class="stat-label">
                                    Total Appointments
                                </div>

                                <div class="stat-icon icon-total">
                                    📋
                                </div>

                            </div>

                            <div class="stat-number">
                                <?= $totalAppointments ?>
                            </div>

                            <div class="stat-description">
                                All your consultation records
                            </div>

                        </div>

                    </div>

                    <div class="col-lg-3 col-md-6 col-6 mb-3">

                        <div class="history-stat">

                            <div class="stat-top">

                                <div class="stat-label">
                                    Completed
                                </div>

                                <div class="stat-icon icon-completed">
                                    ✅
                                </div>

                            </div>

                            <div class="stat-number">
                                <?= $completedCount ?>
                            </div>

                            <div class="stat-description">
                                Completed consultations
                            </div>

                        </div>

                    </div>

                    <div class="col-lg-3 col-md-6 col-6 mb-3">

                        <div class="history-stat">

                            <div class="stat-top">

                                <div class="stat-label">
                                    Cancelled
                                </div>

                                <div class="stat-icon icon-cancelled">
                                    ↩️
                                </div>

                            </div>

                            <div class="stat-number">
                                <?= $cancelledCount ?>
                            </div>

                            <div class="stat-description">
                                Cancelled appointment records
                            </div>

                        </div>

                    </div>

                    <div class="col-lg-3 col-md-6 col-6 mb-3">

                        <div class="history-stat">

                            <div class="stat-top">

                                <div class="stat-label">
                                    Declined
                                </div>

                                <div class="stat-icon icon-declined">
                                    ❌
                                </div>

                            </div>

                            <div class="stat-number">
                                <?= $declinedCount ?>
                            </div>

                            <div class="stat-description">
                                Declined appointment requests
                            </div>

                        </div>

                    </div>

                </div>

                <!-- HISTORY TABLE -->
                <div class="card history-card">

                    <div class="card-header">

                        <h3 class="card-heading">
                            📚 My Consultation Records
                        </h3>

                        <p class="card-subheading">
                            View your appointment status, queue information, attendance, and consultation outcome.
                        </p>

                    </div>

                    <div class="card-body">

                        <?php if ($appointments): ?>

                            <div class="table-responsive">

                                <table class="table table-bordered history-table">

                                    <thead>

                                        <tr>
                                            <th>Instructor</th>
                                            <th>Date</th>
                                            <th>Time</th>
                                            <th>Purpose</th>
                                            <th>Appointment Status</th>
                                            <th>Queue No.</th>
                                            <th>Queue Status</th>
                                            <th>Attendance</th>
                                            <th>Outcome Note</th>
                                        </tr>

                                    </thead>

                                    <tbody>

                                        <?php foreach ($appointments as $appointment): ?>

                                            <?php

                                            $appointmentStatus = $appointment["appointment_status"];
                                            $queueStatus = $appointment["queue_status"] ?? "";

                                            $attendance = $appointment["attendance"] ?? "not_recorded";

                                            $attendanceClass = "attendance-pending";

                                            if ($attendance === "present") {
                                                $attendanceClass = "attendance-present";
                                            } elseif ($attendance === "absent") {
                                                $attendanceClass = "attendance-absent";
                                            }

                                            ?>

                                            <tr>

                                                <td>
                                                    <div class="instructor-name">
                                                        <?= h($appointment["instructor_name"]) ?>
                                                    </div>
                                                </td>

                                                <td>
                                                    <span class="date-cell">
                                                        <?= date(
                                                            "M d, Y",
                                                            strtotime($appointment["available_date"])
                                                        ) ?>
                                                    </span>
                                                </td>

                                                <td>
                                                    <span class="time-cell">

                                                        <?= date(
                                                            "h:i A",
                                                            strtotime($appointment["start_time"])
                                                        ) ?>

                                                        -

                                                        <?= date(
                                                            "h:i A",
                                                            strtotime($appointment["end_time"])
                                                        ) ?>

                                                    </span>
                                                </td>

                                                <td>
                                                    <div class="purpose-cell">
                                                        <?= nl2br(h($appointment["purpose"])) ?>
                                                    </div>
                                                </td>

                                                <td>

                                                    <span class="status-badge <?= h(appointmentStatusClass($appointmentStatus)) ?>">

                                                        <?= h(
                                                            ucwords(str_replace("_", " ", $appointmentStatus))
                                                        ) ?>

                                                    </span>

                                                </td>

                                                <td>

                                                    <?php if ($appointment["queue_number"] !== null): ?>

                                                        <span class="queue-number">
                                                            #<?= (int) $appointment["queue_number"] ?>
                                                        </span>

                                                    <?php else: ?>

                                                        <span class="not-available">
                                                            —
                                                        </span>

                                                    <?php endif; ?>

                                                </td>

                                                <td>

                                                    <?php if ($queueStatus !== ""): ?>

                                                        <span class="status-badge <?= h(historyQueueClass($queueStatus)) ?>">

                                                            <?= h(
                                                                ucwords(str_replace("_", " ", $queueStatus))
                                                            ) ?>

                                                        </span>

                                                    <?php else: ?>

                                                        <span class="not-available">
                                                            Not in queue
                                                        </span>

                                                    <?php endif; ?>

                                                </td>

                                                <td>

                                                    <span class="<?= h($attendanceClass) ?>">
                                                        <?= h(historyAttendance($attendance)) ?>
                                                    </span>

                                                </td>

                                                <td>

                                                    <div class="outcome-text">

                                                        <?php if (!empty($appointment["outcome_note"])): ?>

                                                            <?= nl2br(h($appointment["outcome_note"])) ?>

                                                        <?php else: ?>

                                                            <span class="not-available">
                                                                Not recorded
                                                            </span>

                                                        <?php endif; ?>

                                                    </div>

                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    </tbody>

                                </table>

                            </div>

                        <?php else: ?>

                            <!-- EMPTY STATE -->
                            <div class="empty-state">

                                <div class="empty-icon">
                                    📚
                                </div>

                                <h5>
                                    No Appointment History Yet
                                </h5>

                                <p>
                                    Your consultation appointment records will appear here.
                                    Once you submit an appointment request, you can review its
                                    status, queue information, attendance, and outcome.
                                </p>

                                <a
                                    href="book_appointment.php"
                                    class="btn btn-primary btn-sm empty-action"
                                >
                                    📅 Book Consultation
                                </a>

                            </div>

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
