<?php
session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once "../config/database.php";

$adminName = $_SESSION["full_name"] ?? "Administrator";

// ==========================================
// HELPER FUNCTIONS
// ==========================================

function h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function statusBadge($status)
{
    switch ($status) {
        case "pending":
        case "waiting":
            return "badge-warning";

        case "approved":
        case "completed":
            return "badge-success";

        case "declined":
        case "cancelled":
            return "badge-danger";

        case "in_consultation":
            return "badge-info";

        default:
            return "badge-secondary";
    }
}

// ==========================================
// DATE FILTER
// ==========================================

$startDate = $_GET["start_date"] ?? "";
$endDate = $_GET["end_date"] ?? "";
$dateError = "";

if (
    ($startDate !== "" && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) ||
    ($endDate !== "" && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate))
) {
    $dateError = "Invalid date format.";
    $startDate = "";
    $endDate = "";
}

if ($startDate !== "" && $endDate !== "" && $startDate > $endDate) {
    $dateError = "Start date cannot be later than end date.";
    $startDate = "";
    $endDate = "";
}

$whereDate = "";
$dateParams = [];

if ($startDate !== "") {
    $whereDate .= " AND av.available_date >= ?";
    $dateParams[] = $startDate;
}

if ($endDate !== "") {
    $whereDate .= " AND av.available_date <= ?";
    $dateParams[] = $endDate;
}

// ==========================================
// USER STATISTICS
// ==========================================

$totalStudents = (int)$conn->query(
    "SELECT COUNT(*) FROM users WHERE role = 'student'"
)->fetchColumn();

$totalInstructors = (int)$conn->query(
    "SELECT COUNT(*) FROM users WHERE role = 'instructor'"
)->fetchColumn();

// ==========================================
// APPOINTMENT STATISTICS
// ==========================================

function getAppointmentCount($conn, $whereDate, $dateParams, $status = null)
{
    $sql = "
        SELECT COUNT(*)
        FROM appointments ap
        INNER JOIN availability av
            ON ap.availability_id = av.id
        WHERE 1=1
        $whereDate
    ";

    $params = $dateParams;

    if ($status !== null) {
        $sql .= " AND ap.status = ?";
        $params[] = $status;
    }

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);

    return (int)$stmt->fetchColumn();
}

$totalAppointments = getAppointmentCount(
    $conn, $whereDate, $dateParams
);

$pendingAppointments = getAppointmentCount(
    $conn, $whereDate, $dateParams, "pending"
);

$approvedAppointments = getAppointmentCount(
    $conn, $whereDate, $dateParams, "approved"
);

$declinedAppointments = getAppointmentCount(
    $conn, $whereDate, $dateParams, "declined"
);

$cancelledAppointments = getAppointmentCount(
    $conn, $whereDate, $dateParams, "cancelled"
);

// ==========================================
// QUEUE STATISTICS
// ==========================================

function getQueueCount($conn, $whereDate, $dateParams, $status = null)
{
    $sql = "
        SELECT COUNT(*)
        FROM consultation_queue q
        INNER JOIN appointments ap
            ON q.appointment_id = ap.id
        INNER JOIN availability av
            ON ap.availability_id = av.id
        WHERE 1=1
        $whereDate
    ";

    $params = $dateParams;

    if ($status !== null) {
        $sql .= " AND q.status = ?";
        $params[] = $status;
    }

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);

    return (int)$stmt->fetchColumn();
}

$totalQueue = getQueueCount(
    $conn, $whereDate, $dateParams
);

$waitingQueue = getQueueCount(
    $conn, $whereDate, $dateParams, "waiting"
);

$inConsultationQueue = getQueueCount(
    $conn, $whereDate, $dateParams, "in_consultation"
);

$completedQueue = getQueueCount(
    $conn, $whereDate, $dateParams, "completed"
);

// ==========================================
// CONSULTATION SUMMARY BY DATE
// ==========================================

$summarySQL = "
    SELECT
        av.available_date,
        COUNT(DISTINCT ap.id) AS total_appointments,
        SUM(CASE WHEN ap.status = 'approved' THEN 1 ELSE 0 END) AS approved,
        SUM(CASE WHEN ap.status = 'pending' THEN 1 ELSE 0 END) AS pending,
        SUM(CASE WHEN ap.status = 'declined' THEN 1 ELSE 0 END) AS declined,
        SUM(CASE WHEN ap.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled,
        COUNT(DISTINCT CASE WHEN q.status = 'completed' THEN q.id END) AS completed
    FROM appointments ap
    INNER JOIN availability av
        ON ap.availability_id = av.id
    LEFT JOIN consultation_queue q
        ON ap.id = q.appointment_id
    WHERE 1=1
    $whereDate
    GROUP BY av.available_date
    ORDER BY av.available_date DESC
";

$summaryStmt = $conn->prepare($summarySQL);
$summaryStmt->execute($dateParams);
$dailySummary = $summaryStmt->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// DETAILED APPOINTMENT RECORDS
// ==========================================

$recordsSQL = "
    SELECT
        ap.id,
        student.full_name AS student_name,
        instructor.full_name AS instructor_name,
        av.available_date,
        av.start_time,
        av.end_time,
        ap.purpose,
        ap.status AS appointment_status,
        ap.created_at,
        q.queue_number,
        q.status AS queue_status
    FROM appointments ap
    INNER JOIN users student
        ON ap.student_id = student.id
    INNER JOIN users instructor
        ON ap.instructor_id = instructor.id
    INNER JOIN availability av
        ON ap.availability_id = av.id
    LEFT JOIN consultation_queue q
        ON ap.id = q.appointment_id
    WHERE 1=1
    $whereDate
    ORDER BY av.available_date DESC, av.start_time DESC
";

$recordsStmt = $conn->prepare($recordsSQL);
$recordsStmt->execute($dateParams);
$records = $recordsStmt->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// FRS EXPORTS: SCHEDULES (FR-36) AND COUNTS (FR-37)
// ==========================================

$exportType = $_GET["export"] ?? "";

if ($exportType === "schedules") {
    $scheduleSQL = "
        SELECT av.id, instructor.full_name AS instructor_name,
               av.available_date, av.start_time, av.end_time,
               av.capacity, av.status,
               (SELECT COUNT(*) FROM appointments ap
                WHERE ap.availability_id = av.id
                  AND ap.status IN ('pending', 'approved')) AS active_bookings
        FROM availability av
        INNER JOIN users instructor ON instructor.id = av.instructor_id
        WHERE 1=1 $whereDate
        ORDER BY av.available_date ASC, av.start_time ASC
    ";
    $scheduleStmt = $conn->prepare($scheduleSQL);
    $scheduleStmt->execute($dateParams);
    $scheduleRows = $scheduleStmt->fetchAll(PDO::FETCH_ASSOC);

    if (ob_get_length()) { ob_end_clean(); }
    $filename = "consultation_schedules_" . date("Ymd_His") . ".xls";
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header("Cache-Control: no-cache, must-revalidate");
    echo "\xEF\xBB\xBF";
    echo '<table border="1"><tr><th>Schedule ID</th><th>Instructor</th><th>Date</th><th>Start Time</th><th>End Time</th><th>Capacity</th><th>Active Bookings</th><th>Availability Status</th></tr>';
    foreach ($scheduleRows as $row) {
        echo '<tr><td>' . h($row["id"]) . '</td><td>' . h($row["instructor_name"]) . '</td><td>' . h($row["available_date"]) . '</td><td>' . h($row["start_time"]) . '</td><td>' . h($row["end_time"]) . '</td><td>' . h($row["capacity"]) . '</td><td>' . h($row["active_bookings"]) . '</td><td>' . h(ucfirst($row["status"])) . '</td></tr>';
    }
    echo '</table>';
    exit;
}

if ($exportType === "counts") {
    $countRows = [
        ["Metric", "Count"],
        ["Total Appointments", $totalAppointments],
        ["Pending Appointments", $pendingAppointments],
        ["Approved Appointments", $approvedAppointments],
        ["Declined Appointments", $declinedAppointments],
        ["Cancelled Appointments", $cancelledAppointments],
        ["Total Queue Entries", $totalQueue],
        ["Waiting Queue", $waitingQueue],
        ["In Consultation Queue", $inConsultationQueue],
        ["Completed Queue", $completedQueue]
    ];
    if (ob_get_length()) { ob_end_clean(); }
    $filename = "consultation_counts_" . date("Ymd_His") . ".xls";
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header("Cache-Control: no-cache, must-revalidate");
    echo "\xEF\xBB\xBF";
    echo '<h2>Consultation Counts Report</h2><p>Reporting period: ' . h($startDate ?: "All dates") . ' to ' . h($endDate ?: "All dates") . '</p><table border="1">';
    foreach ($countRows as $row) {
        echo '<tr><' . ($row[0] === "Metric" ? 'th' : 'td') . '>' . h($row[0]) . '</' . ($row[0] === "Metric" ? 'th' : 'td') . '><' . ($row[0] === "Metric" ? 'th' : 'td') . '>' . h($row[1]) . '</' . ($row[0] === "Metric" ? 'th' : 'td') . '></tr>';
    }
    echo '</table>';
    exit;
}

// ==========================================
// EXISTING APPOINTMENT RECORD EXPORT
// ==========================================

if (isset($_GET["export"]) && $_GET["export"] === "excel") {

    $filename = "campus_consultation_report_" .
                date("Ymd_His") . ".xls";

    if (ob_get_length()) {
        ob_end_clean();
    }

    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header("Cache-Control: no-cache, must-revalidate");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo "\xEF\xBB\xBF";
    ?>
    <html>
    <head>
        <meta charset="UTF-8">

        <style>
            body {
                font-family: Arial, sans-serif;
                font-size: 10pt;
            }

            table {
                border-collapse: collapse;
                width: 100%;
            }

            th {
                background-color: #1F4E78;
                color: white;
                font-weight: bold;
                text-align: center;
                border: 1px solid #000000;
                padding: 10px;
            }

            td {
                border: 1px solid #999999;
                padding: 8px;
                vertical-align: middle;
            }

            .center {
                text-align: center;
            }

            .date {
                mso-number-format: "yyyy-mm-dd";
                white-space: nowrap;
            }

            .time {
                mso-number-format: "h:mm AM/PM";
                white-space: nowrap;
            }

            .text {
                mso-number-format: "\@";
            }
        </style>
    </head>

    <body>

        <h2>Campus Academic Consultation Scheduling and Queue Management System</h2>
        <h3>Appointment Records Report</h3>

        <p>
            <strong>Report Period:</strong>
            <?= h($startDate !== "" ? $startDate : "All Dates") ?>
            to
            <?= h($endDate !== "" ? $endDate : "All Dates") ?>
        </p>

        <p>
            <strong>Date Generated:</strong>
            <?= date("F d, Y h:i A") ?>
        </p>

        <table>
            <thead>
                <tr>
                    <th>Appointment ID</th>
                    <th>Student Name</th>
                    <th>Instructor Name</th>
                    <th>Consultation Date</th>
                    <th>Start Time</th>
                    <th>End Time</th>
                    <th>Purpose</th>
                    <th>Appointment Status</th>
                    <th>Queue Number</th>
                    <th>Queue Status</th>
                    <th>Request Date</th>
                </tr>
            </thead>

            <tbody>

                <?php if (!empty($records)): ?>

                    <?php foreach ($records as $record): ?>

                        <tr>
                            <td class="center text">
                                <?= h($record["id"]) ?>
                            </td>

                            <td><?= h($record["student_name"]) ?></td>

                            <td><?= h($record["instructor_name"]) ?></td>

                            <td class="date">
                                <?= h($record["available_date"]) ?>
                            </td>

                            <td class="time">
                                <?= h($record["start_time"]) ?>
                            </td>

                            <td class="time">
                                <?= h($record["end_time"]) ?>
                            </td>

                            <td><?= h($record["purpose"]) ?></td>

                            <td>
                                <?= h(ucfirst($record["appointment_status"])) ?>
                            </td>

                            <td class="center">
                                <?= h($record["queue_number"] ?? "—") ?>
                            </td>

                            <td>
                                <?= h(
                                    $record["queue_status"] !== null
                                    ? ucwords(str_replace("_", " ", $record["queue_status"]))
                                    : "Not in queue"
                                ) ?>
                            </td>

                            <td class="text">
                                <?= h($record["created_at"]) ?>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="11" class="center">
                            No appointment records found.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>
        </table>

    </body>
    </html>
    <?php
    exit;
}

// ==========================================
// EXPORT LINK
// ==========================================

$exportQuery = http_build_query([
    "start_date" => $startDate,
    "end_date" => $endDate,
    "export" => "excel"
]);

$scheduleExportQuery = http_build_query([
    "start_date" => $startDate,
    "end_date" => $endDate,
    "export" => "schedules"
]);

$countExportQuery = http_build_query([
    "start_date" => $startDate,
    "end_date" => $endDate,
    "export" => "counts"
]);

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>System Reports | Admin Portal</title>

    <link rel="stylesheet" href="../../dist/css/adminlte.min.css">

    <style>
        :root {
            --portal-bg: #f4f7fb;
            --portal-text: #1e293b;
            --portal-muted: #64748b;
            --portal-border: #e5eaf1;
            --portal-shadow: 0 3px 12px rgba(15,23,42,.06);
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

        .app-header {
            background: #ffffff !important;
            border-bottom: 1px solid var(--portal-border) !important;
        }

        .navbar-brand,
        .admin-name {
            color: #1e293b !important;
        }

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
            color: #cbd5e1 !important;
            margin: 3px 10px;
            border-radius: 8px;
            padding: 10px 14px;
        }

        .sidebar-menu .nav-link:hover {
            background: rgba(255,255,255,.08) !important;
            color: #ffffff !important;
        }

        .sidebar-menu .nav-link.active {
            background: #2563eb !important;
            color: #ffffff !important;
        }

        .sidebar-menu .nav-link p {
            margin: 0;
            font-weight: 500;
        }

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

        .section-title {
            color: var(--portal-text);
            font-size: 1rem;
            font-weight: 800;
            margin: 22px 0 12px;
        }

        .stat-card,
        .content-card,
        .filter-card {
            background: #ffffff;
            color: var(--portal-text);
            border: 1px solid var(--portal-border);
            border-radius: 11px;
            overflow: hidden;
            box-shadow: var(--portal-shadow);
        }

        .stat-card {
            min-height: 120px;
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(15,23,42,.10);
        }

        .stat-card .card-body {
            padding: 17px;
        }

        .stat-label {
            color: var(--portal-muted);
            font-size: .78rem;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .stat-number {
            color: var(--portal-text);
            font-size: 1.8rem;
            font-weight: 800;
            line-height: 1;
            margin-bottom: 8px;
        }

        .stat-description {
            color: var(--portal-muted);
            font-size: .73rem;
            margin: 0;
        }

        .stat-icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            font-weight: 800;
            flex-shrink: 0;
        }

        .icon-blue {
            background: #e0ecff;
            color: #2563eb;
        }

        .icon-orange {
            background: #fff1d6;
            color: #d97706;
        }

        .icon-green {
            background: #d9f5e9;
            color: #15803d;
        }

        .icon-red {
            background: #fee2e2;
            color: #dc2626;
        }

        .icon-info {
            background: #e0f2fe;
            color: #0284c7;
        }

        .content-card {
            margin-bottom: 20px;
        }

        .content-card-header {
            padding: 16px 18px;
            border-bottom: 1px solid var(--portal-border);
            font-weight: 800;
        }

        .content-card-body {
            padding: 18px;
        }

        .table {
            color: var(--portal-text);
            margin-bottom: 0;
        }

        .table thead th {
            background: #f1f5f9;
            color: #334155;
            border-color: var(--portal-border);
            font-size: .76rem;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .table td {
            border-color: var(--portal-border);
            vertical-align: middle;
            font-size: .85rem;
        }

        .badge {
            padding: 6px 9px;
            border-radius: 20px;
            font-size: .72rem;
        }

        .badge-warning {
            background: #fef3c7;
            color: #92400e;
        }

        .badge-success {
            background: #dcfce7;
            color: #166534;
        }

        .badge-danger {
            background: #fee2e2;
            color: #991b1b;
        }

        .badge-info {
            background: #dbeafe;
            color: #1e40af;
        }

        .badge-secondary {
            background: #e2e8f0;
            color: #475569;
        }

        .filter-card {
            padding: 18px;
        }

        .filter-card label {
            font-size: .85rem;
            font-weight: 700;
        }

        .form-control {
            border-color: var(--portal-border);
            min-height: 40px;
        }

        .app-footer {
            background: #ffffff !important;
            color: var(--portal-muted) !important;
            border-top: 1px solid var(--portal-border) !important;
        }

        .theme-toggle {
            border-radius: 7px;
            font-size: .78rem;
            font-weight: 600;
            padding: 5px 10px;
        }

        /* DARK MODE */

        body.dark-mode {
            --portal-bg: #1f2937;
            --portal-text: #f1f5f9;
            --portal-muted: #cbd5e1;
                        --portal-border: #374151;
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
        body.dark-mode .section-title,
        body.dark-mode .stat-number {
            color: #f1f5f9;
        }

        body.dark-mode .stat-card,
        body.dark-mode .content-card,
        body.dark-mode .filter-card {
            background: #273449;
            border-color: #374151;
        }

        body.dark-mode .table {
            color: #f1f5f9;
        }

        body.dark-mode .table thead th {
            background: #172033;
            color: #e2e8f0;
            border-color: #374151;
        }

        body.dark-mode .table td {
            border-color: #374151;
        }

        body.dark-mode .form-control {
            background: #111827;
            color: #f1f5f9;
            border-color: #475569;
        }

        body.dark-mode .form-control::-webkit-calendar-picker-indicator {
            filter: invert(1);
        }

        body.dark-mode .icon-blue {
            background: rgba(59,130,246,.15);
            color: #60a5fa;
        }

        body.dark-mode .icon-orange {
            background: rgba(245,158,11,.15);
            color: #fbbf24;
        }

        body.dark-mode .icon-green {
            background: rgba(34,197,94,.15);
            color: #4ade80;
        }

        body.dark-mode .icon-red {
            background: rgba(239,68,68,.15);
            color: #f87171;
        }

        body.dark-mode .icon-info {
            background: rgba(14,165,233,.15);
            color: #38bdf8;
        }

        body.dark-mode .badge-warning {
            background: rgba(245,158,11,.18);
            color: #fbbf24;
        }

        body.dark-mode .badge-success {
            background: rgba(34,197,94,.18);
            color: #4ade80;
        }

        body.dark-mode .badge-danger {
            background: rgba(239,68,68,.18);
            color: #f87171;
        }

        body.dark-mode .badge-info {
            background: rgba(14,165,233,.18);
            color: #38bdf8;
        }

        body.dark-mode .badge-secondary {
            background: #475569;
            color: #e2e8f0;
        }

        @media (max-width: 768px) {
            .page-title {
                font-size: 1.3rem;
            }

            .stat-card {
                min-height: auto;
            }

            .stat-number {
                font-size: 1.6rem;
            }

            .admin-name {
                display: none;
            }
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
                    <?= h($adminName) ?>
                </span>

                <button type="button"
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
            <span class="brand-text fw-light">
                Admin Portal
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
                        <a href="reports.php" class="nav-link active">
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
                        System Reports
                    </h1>

                    <p class="page-subtitle">
                        Overview of campus consultation system statistics and records.
                    </p>

                </div>

            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <!-- DATE FILTER -->

                <div class="filter-card mb-4">

                    <h5 class="fw-bold mb-3">
                        Report Date Range
                    </h5>

                    <?php if ($dateError !== ""): ?>
                        <div class="alert alert-danger">
                            <?= h($dateError) ?>
                        </div>
                    <?php endif; ?>

                    <form method="GET" class="row g-3 align-items-end">

                        <div class="col-md-4">

                            <label for="start_date" class="form-label">
                                Start Date
                            </label>

                            <input type="date"
                                   id="start_date"
                                   name="start_date"
                                   class="form-control"
                                   value="<?= h($startDate) ?>">

                        </div>

                        <div class="col-md-4">

                            <label for="end_date" class="form-label">
                                End Date
                            </label>

                            <input type="date"
                                   id="end_date"
                                   name="end_date"
                                   class="form-control"
                                   value="<?= h($endDate) ?>">

                        </div>

                        <div class="col-md-4 d-flex gap-2 flex-wrap">

                            <button type="submit" class="btn btn-primary">
                                Apply Filter
                            </button>

                            <a href="reports.php" class="btn btn-secondary">
                                Reset
                            </a>

                            <a href="reports.php?<?= h($exportQuery) ?>"
                               class="btn btn-success">
                                Export Appointments
                            </a>

                            <a href="reports.php?<?= h($scheduleExportQuery) ?>"
                               class="btn btn-info">
                                Export Schedules
                            </a>

                            <a href="reports.php?<?= h($countExportQuery) ?>"
                               class="btn btn-outline-primary">
                                Export Counts
                            </a>

                        </div>

                    </form>

                    <p class="text-secondary small mt-3 mb-0">
                        Appointment and queue statistics are based on the consultation schedule date.
                    </p>

                </div>

                <!-- USER STATISTICS -->

                <h2 class="section-title">
                    User Statistics
                </h2>

                <div class="row">

                    <div class="col-lg-3 col-md-6 col-12 mb-3">

                        <div class="stat-card">
                            <div class="card-body">

                                <div class="d-flex justify-content-between align-items-start">

                                    <div>

                                        <div class="stat-label">
                                            TOTAL STUDENTS
                                        </div>

                                        <div class="stat-number">
                                            <?= $totalStudents ?>
                                        </div>

                                        <p class="stat-description">
                                            Registered student accounts
                                        </p>

                                    </div>

                                    <div class="stat-icon icon-blue">
                                        S
                                    </div>

                                </div>

                            </div>
                        </div>

                    </div>

                    <div class="col-lg-3 col-md-6 col-12 mb-3">

                        <div class="stat-card">
                            <div class="card-body">

                                <div class="d-flex justify-content-between align-items-start">

                                    <div>

                                        <div class="stat-label">
                                            TOTAL INSTRUCTORS
                                        </div>

                                        <div class="stat-number">
                                            <?= $totalInstructors ?>
                                        </div>

                                        <p class="stat-description">
                                            Registered instructor accounts
                                        </p>

                                    </div>

                                    <div class="stat-icon icon-green">
                                        I
                                    </div>

                                </div>

                            </div>
                        </div>

                    </div>

                </div>

                <!-- APPOINTMENT STATISTICS -->

                <h2 class="section-title">
                    Appointment Statistics
                </h2>
                                <div class="row">

                    <?php
                    $appointmentCards = [
                        ["TOTAL APPOINTMENTS", $totalAppointments, "All appointment requests", "A", "icon-blue"],
                        ["PENDING", $pendingAppointments, "Awaiting instructor response", "P", "icon-orange"],
                        ["APPROVED", $approvedAppointments, "Approved appointments", "A", "icon-green"],
                        ["DECLINED", $declinedAppointments, "Declined requests", "D", "icon-red"],
                        ["CANCELLED", $cancelledAppointments, "Cancelled requests", "C", "icon-red"]
                    ];
                    ?>

                    <?php foreach ($appointmentCards as $card): ?>

                        <div class="col-lg-3 col-md-6 col-12 mb-3">

                            <div class="stat-card">
                                <div class="card-body">

                                    <div class="d-flex justify-content-between align-items-start">

                                        <div>

                                            <div class="stat-label">
                                                <?= h($card[0]) ?>
                                            </div>

                                            <div class="stat-number">
                                                <?= (int)$card[1] ?>
                                            </div>

                                            <p class="stat-description">
                                                <?= h($card[2]) ?>
                                            </p>

                                        </div>

                                        <div class="stat-icon <?= h($card[4]) ?>">
                                            <?= h($card[3]) ?>
                                        </div>

                                    </div>

                                </div>
                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

                <!-- QUEUE STATISTICS -->

                <h2 class="section-title">
                    Queue Statistics
                </h2>

                <div class="row">

                    <?php
                    $queueCards = [
                        ["TOTAL QUEUE RECORDS", $totalQueue, "All registered queue entries", "Q", "icon-blue"],
                        ["WAITING", $waitingQueue, "Waiting for consultation", "W", "icon-orange"],
                        ["IN CONSULTATION", $inConsultationQueue, "Currently being attended", "C", "icon-info"],
                        ["COMPLETED", $completedQueue, "Completed consultations", "D", "icon-green"]
                    ];
                    ?>

                    <?php foreach ($queueCards as $card): ?>

                        <div class="col-lg-3 col-md-6 col-12 mb-3">

                            <div class="stat-card">
                                <div class="card-body">

                                    <div class="d-flex justify-content-between align-items-start">

                                        <div>

                                            <div class="stat-label">
                                                <?= h($card[0]) ?>
                                            </div>

                                            <div class="stat-number">
                                                <?= (int)$card[1] ?>
                                            </div>

                                            <p class="stat-description">
                                                <?= h($card[2]) ?>
                                            </p>

                                        </div>

                                        <div class="stat-icon <?= h($card[4]) ?>">
                                            <?= h($card[3]) ?>
                                        </div>

                                    </div>

                                </div>
                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

                <!-- DAILY SUMMARY -->

                <h2 class="section-title">
                    Consultation Summary by Date
                </h2>

                <div class="content-card">

                    <div class="content-card-header">
                        Daily Appointment Summary
                    </div>

                    <div class="content-card-body">

                        <div class="table-responsive">

                            <table class="table table-bordered table-hover">

                                <thead>
                                    <tr>
                                        <th>Consultation Date</th>
                                        <th>Total Appointments</th>
                                        <th>Approved</th>
                                        <th>Pending</th>
                                        <th>Declined</th>
                                        <th>Cancelled</th>
                                        <th>Completed</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php if (count($dailySummary) > 0): ?>

                                        <?php foreach ($dailySummary as $day): ?>

                                            <tr>

                                                <td>
                                                    <?= date("M d, Y", strtotime($day["available_date"])) ?>
                                                </td>

                                                <td>
                                                    <strong>
                                                        <?= (int)$day["total_appointments"] ?>
                                                    </strong>
                                                </td>

                                                <td><?= (int)$day["approved"] ?></td>

                                                <td><?= (int)$day["pending"] ?></td>

                                                <td><?= (int)$day["declined"] ?></td>

                                                <td><?= (int)$day["cancelled"] ?></td>

                                                <td><?= (int)$day["completed"] ?></td>

                                            </tr>

                                        <?php endforeach; ?>

                                    <?php else: ?>

                                        <tr>
                                            <td colspan="7" class="text-center text-secondary py-4">
                                                No consultation records found for the selected date range.
                                            </td>
                                        </tr>

                                    <?php endif; ?>

                                </tbody>

                            </table>

                        </div>

                    </div>

                </div>

                <!-- DETAILED APPOINTMENT RECORDS -->

                <h2 class="section-title">
                    Detailed Appointment Records
                </h2>

                <div class="content-card">

                    <div class="content-card-header">
                        Appointment Report
                    </div>

                    <div class="content-card-body">

                        <div class="table-responsive">

                            <table class="table table-bordered table-hover">

                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Student</th>
                                        <th>Instructor</th>
                                        <th>Date</th>
                                        <th>Time</th>
                                        <th>Purpose</th>
                                        <th>Appointment Status</th>
                                        <th>Queue No.</th>
                                        <th>Queue Status</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php if (count($records) > 0): ?>

                                        <?php foreach ($records as $record): ?>

                                            <tr>

                                                <td>
                                                    <?= (int)$record["id"] ?>
                                                </td>

                                                <td>
                                                    <?= h($record["student_name"]) ?>
                                                </td>

                                                <td>
                                                    <?= h($record["instructor_name"]) ?>
                                                </td>

                                                <td>
                                                    <?= date("M d, Y", strtotime($record["available_date"])) ?>
                                                </td>

                                                <td>
                                                    <?= date("h:i A", strtotime($record["start_time"])) ?>
                                                    -
                                                    <?= date("h:i A", strtotime($record["end_time"])) ?>
                                                </td>

                                                <td>
                                                    <?= h($record["purpose"]) ?>
                                                </td>

                                                <td>
                                                    <span class="badge <?= statusBadge($record["appointment_status"]) ?>">
                                                        <?= h(ucfirst($record["appointment_status"])) ?>
                                                    </span>
                                                </td>

                                                <td>
                                                    <?= $record["queue_number"] !== null
                                                        ? "#" . (int)$record["queue_number"]
                                                        : "—" ?>
                                                </td>

                                                <td>

                                                    <?php if ($record["queue_status"] !== null): ?>

                                                        <span class="badge <?= statusBadge($record["queue_status"]) ?>">
                                                            <?= h(ucwords(str_replace("_", " ", $record["queue_status"]))) ?>
                                                        </span>

                                                    <?php else: ?>

                                                        <span class="text-secondary">
                                                            Not in queue
                                                        </span>

                                                    <?php endif; ?>

                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    <?php else: ?>

                                        <tr>
                                            <td colspan="9" class="text-center text-secondary py-4">
                                                No appointment records found.
                                            </td>
                                        </tr>

                                    <?php endif; ?>

                                </tbody>

                            </table>

                        </div>

                        <div class="mt-3 text-secondary small">
                            Total Records:
                            <strong><?= count($records) ?></strong>
                        </div>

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

<!-- THEME SCRIPT -->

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