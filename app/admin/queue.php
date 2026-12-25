
<?php
session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once "../config/database.php";

$adminName = htmlspecialchars($_SESSION["full_name"]);

$search = trim($_GET["search"] ?? "");
$statusFilter = $_GET["status"] ?? "";

$allowedStatuses = [
    "waiting",
    "in_consultation",
    "completed",
    "cancelled"
];

$where = [];
$params = [];

if ($search !== "") {
    $where[] = "(student.full_name LIKE ?
                OR instructor.full_name LIKE ?)";
    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
}

if (in_array($statusFilter, $allowedStatuses, true)) {
    $where[] = "q.status = ?";
    $params[] = $statusFilter;
}

$whereSQL = "";

if (!empty($where)) {
    $whereSQL = "WHERE " . implode(" AND ", $where);
}

// Retrieve all queue records
$sql = "SELECT
            q.id AS queue_id,
            q.queue_number,
            q.status AS queue_status,
            student.full_name AS student_name,
            instructor.full_name AS instructor_name,
            ap.purpose,
            a.available_date,
            a.start_time,
            a.end_time
        FROM consultation_queue q
        INNER JOIN appointments ap
            ON q.appointment_id = ap.id
        INNER JOIN users student
            ON ap.student_id = student.id
        INNER JOIN users instructor
            ON ap.instructor_id = instructor.id
        INNER JOIN availability a
            ON ap.availability_id = a.id
        $whereSQL
        ORDER BY a.available_date DESC,
                 q.queue_number ASC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$queues = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Summary counts
$totalQueues = $conn->query(
    "SELECT COUNT(*) FROM consultation_queue"
)->fetchColumn();

$waitingCount = $conn->query(
    "SELECT COUNT(*) FROM consultation_queue WHERE status = 'waiting'"
)->fetchColumn();

$consultationCount = $conn->query(
    "SELECT COUNT(*) FROM consultation_queue WHERE status = 'in_consultation'"
)->fetchColumn();

$completedCount = $conn->query(
    "SELECT COUNT(*) FROM consultation_queue WHERE status = 'completed'"
)->fetchColumn();

function queueBadge($status) {
    switch ($status) {
        case "waiting":
            return "text-bg-warning";

        case "in_consultation":
            return "text-bg-primary";

        case "completed":
            return "text-bg-success";

        case "cancelled":
            return "text-bg-danger";

        default:
            return "text-bg-secondary";
    }
}

function queueLabel($status) {
    switch ($status) {
        case "waiting":
            return "Waiting";

        case "in_consultation":
            return "In Consultation";

        case "completed":
            return "Completed";

        case "cancelled":
            return "Cancelled";

        default:
            return ucfirst($status);
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Queue Management | Admin Portal</title>

    <link rel="stylesheet" href="../../dist/css/adminlte.min.css">

    <style>
        :root {
            --portal-bg: #f4f7fb;
            --portal-card: #ffffff;
            --portal-text: #1e293b;
            --portal-muted: #64748b;
            --portal-border: #e5eaf1;
            --portal-soft: #eff6ff;
            --portal-shadow: 0 4px 16px rgba(15,23,42,.055);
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

        /* SUMMARY CARDS */

        .summary-card {
            background: var(--portal-card);
            color: var(--portal-text);
            border: 1px solid var(--portal-border);
            border-radius: 13px;
            min-height: 120px;
            box-shadow: var(--portal-shadow);
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .summary-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(15,23,42,.10);
        }

        .summary-card .card-body {
            padding: 19px;
        }

        .summary-label {
            color: var(--portal-muted);
            font-size: .78rem;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .summary-number {
            color: var(--portal-text);
            font-size: 1.9rem;
            font-weight: 800;
            line-height: 1;
            margin-bottom: 8px;
        }

        .summary-description {
            color: var(--portal-muted);
            font-size: .76rem;
            margin: 0;
        }

        .summary-icon {
            width: 45px;
            height: 45px;
            border-radius: 11px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            font-weight: 800;
        }

        .icon-blue {
            background: #e0ecff;
            color: #2563eb;
        }

        .icon-orange {
            background: #fff1d6;
            color: #f59e0b;
        }

        .icon-info {
            background: #e0f2fe;
            color: #0ea5e9;
        }

        .icon-green {
            background: #d9f5e9;
            color: #16a36a;
        }

        /* CONTENT CARD */

        .content-card {
            background: var(--portal-card);
            border: 1px solid var(--portal-border);
            border-radius: 13px;
            overflow: hidden;
            box-shadow: var(--portal-shadow);
        }

        .content-card-header {
            padding: 18px 20px;
            border-bottom: 1px solid var(--portal-border);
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

        .content-card-footer {
            padding: 14px 20px;
            background: #f8fafc;
            border-top: 1px solid var(--portal-border);
            color: var(--portal-muted);
            font-size: .82rem;
        }

        /* SEARCH AND FILTER */

        .form-control,
        .form-select {
            min-height: 40px;
            background: #ffffff !important;
            color: #1e293b !important;
            border: 1px solid var(--portal-border);
            border-radius: 8px !important;
            font-size: .85rem;
        }

        .form-control:focus,
        .form-select:focus {
            background: #ffffff !important;
            color: #1e293b !important;
            border-color: #3b82f6;
            box-shadow: 0 0 0 .2rem rgba(59,130,246,.15);
        }

        .form-control::placeholder {
            color: #64748b;
        }

        .form-select option {
            background: #ffffff;
            color: #1e293b;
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

        /* TABLE */

        .table-responsive {
            border: 1px solid var(--portal-border);
            border-radius: 10px;
            overflow-x: auto;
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
            min-width: 950px;
        }

        .table thead th {
            background-color: #eff6ff !important;
            color: #1e293b !important;
            border-color: #e5eaf1 !important;
            font-size: .77rem;
            font-weight: 700;
            letter-spacing: .2px;
            white-space: nowrap;
            padding: 14px 12px;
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
            padding: 13px 12px;
            vertical-align: middle;
        }

        .table .badge {
            padding: 6px 10px;
            font-size: .72rem;
            font-weight: 700;
            border-radius: 6px;
            white-space: nowrap;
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
        body.dark-mode .summary-number,
        body.dark-mode .content-card-title {
            color: #f1f5f9;
        }

        body.dark-mode .summary-card,
        body.dark-mode .content-card {
            background: #273449;
            border-color: #374151;
        }

        body.dark-mode .icon-blue {
            background: rgba(59,130,246,.15);
            color: #60a5fa;
        }

        body.dark-mode .icon-orange {
            background: rgba(245,158,11,.15);
            color: #fbbf24;
        }

        body.dark-mode .icon-info {
            background: rgba(14,165,233,.15);
            color: #38bdf8;
        }

        body.dark-mode .icon-green {
            background: rgba(34,197,94,.15);
            color: #4ade80;
        }

        body.dark-mode .form-control,
        body.dark-mode .form-select,
        body.dark-mode .form-control:focus,
        body.dark-mode .form-select:focus {
            background: #1f2937 !important;
            color: #f1f5f9 !important;
            border-color: #374151;
        }

        body.dark-mode .form-control::placeholder {
            color: #9ca3af;
        }

        body.dark-mode .form-select option {
            background: #273449;
            color: #f1f5f9;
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

            .summary-card {
                min-height: auto;
            }

            .summary-card .card-body {
                padding: 14px;
            }

            .summary-number {
                font-size: 1.6rem;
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
                        <a href="queue.php" class="nav-link active">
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
                        Queue Management
                    </h1>

                    <p class="page-subtitle">
                        Monitor consultation queues across all instructors and students.
                    </p>

                </div>

            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <!-- SUMMARY CARDS -->
                <div class="row mb-3">

                    <div class="col-lg-3 col-md-6 col-12 mb-3">
                        <div class="summary-card">
                            <div class="card-body">

                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <div class="summary-label">
                                            TOTAL QUEUE RECORDS
                                        </div>

                                        <div class="summary-number">
                                            <?= (int)$totalQueues ?>
                                        </div>

                                        <p class="summary-description">
                                            All registered queue entries
                                        </p>
                                    </div>

                                    <div class="summary-icon icon-blue">
                                        Q
                                    </div>
                                </div>

                            </div>
                        </div>
                    </div>

                    <div class="col-lg-3 col-md-6 col-12 mb-3">
                        <div class="summary-card">
                            <div class="card-body">

                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <div class="summary-label">
                                            WAITING
                                        </div>

                                        <div class="summary-number">
                                            <?= (int)$waitingCount ?>
                                        </div>

                                        <p class="summary-description">
                                            Waiting for consultation
                                        </p>
                                    </div>

                                    <div class="summary-icon icon-orange">
                                        W
                                    </div>
                                </div>

                            </div>
                        </div>
                    </div>

                    <div class="col-lg-3 col-md-6 col-12 mb-3">
                        <div class="summary-card">
                            <div class="card-body">

                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <div class="summary-label">
                                            IN CONSULTATION
                                        </div>

                                        <div class="summary-number">
                                            <?= (int)$consultationCount ?>
                                        </div>

                                        <p class="summary-description">
                                            Currently being attended
                                        </p>
                                    </div>

                                    <div class="summary-icon icon-info">
                                        C
                                    </div>
                                </div>

                            </div>
                        </div>
                    </div>

                    <div class="col-lg-3 col-md-6 col-12 mb-3">
                        <div class="summary-card">
                            <div class="card-body">

                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <div class="summary-label">
                                            COMPLETED
                                        </div>

                                        <div class="summary-number">
                                            <?= (int)$completedCount ?>
                                        </div>

                                        <p class="summary-description">
                                            Completed consultations
                                        </p>
                                    </div>

                                    <div class="summary-icon icon-green">
                                        D
                                    </div>
                                </div>

                            </div>
                        </div>
                    </div>

                </div>

                <!-- QUEUE RECORDS -->
                <div class="content-card">

                    <div class="content-card-header">

                        <h2 class="content-card-title">
                            Registered Queue Records
                        </h2>

                    </div>

                    <div class="content-card-body">

                        <!-- SEARCH AND FILTER -->
                        <form method="GET" class="row g-2 mb-3">

                            <div class="col-md-5">
                                <input
                                    type="text"
                                    name="search"
                                    class="form-control"
                                    placeholder="Search student or instructor..."
                                    value="<?= htmlspecialchars($search) ?>"
                                >
                            </div>

                            <div class="col-md-4">
                                <select name="status" class="form-select">

                                    <option value="">
                                        All Statuses
                                    </option>

                                    <option value="waiting"
                                        <?= $statusFilter === "waiting" ? "selected" : "" ?>>
                                        Waiting
                                    </option>

                                    <option value="in_consultation"
                                        <?= $statusFilter === "in_consultation" ? "selected" : "" ?>>
                                        In Consultation
                                    </option>

                                    <option value="completed"
                                        <?= $statusFilter === "completed" ? "selected" : "" ?>>
                                        Completed
                                    </option>

                                    <option value="cancelled"
                                        <?= $statusFilter === "cancelled" ? "selected" : "" ?>>
                                        Cancelled
                                    </option>

                                </select>
                            </div>

                            <div class="col-md-3">

                                <button type="submit" class="btn btn-primary">
                                    Search
                                </button>

                                <a href="queue.php" class="btn btn-secondary">
                                    Reset
                                </a>

                            </div>

                        </form>

                        <!-- QUEUE TABLE -->
                        <div class="table-responsive">

                            <table class="table table-bordered">

                                <thead>
                                    <tr>
                                        <th>Queue No.</th>
                                        <th>Student</th>
                                        <th>Instructor</th>
                                        <th>Date</th>
                                        <th>Time</th>
                                        <th>Purpose</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>

                                <tbody>

                                <?php if (!empty($queues)): ?>

                                    <?php foreach ($queues as $queue): ?>

                                        <tr>

                                            <td>
                                                #<?= (int)$queue["queue_number"] ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars($queue["student_name"]) ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars($queue["instructor_name"]) ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars($queue["available_date"]) ?>
                                            </td>

                                            <td>
                                                <?= date("h:i A", strtotime($queue["start_time"])) ?>
                                                -
                                                <?= date("h:i A", strtotime($queue["end_time"])) ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars($queue["purpose"]) ?>
                                            </td>

                                            <td>
                                                <span class="badge <?= queueBadge($queue["queue_status"]) ?>">
                                                    <?= htmlspecialchars(queueLabel($queue["queue_status"])) ?>
                                                </span>
                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <tr>
                                        <td colspan="7" class="text-center py-4">
                                            No queue records found.
                                        </td>
                                    </tr>

                                <?php endif; ?>

                                </tbody>

                            </table>

                        </div>

                    </div>

                    <div class="content-card-footer">

                        Total Queue Records:
                        <strong><?= count($queues) ?></strong>

                        <?php if ($search !== "" || in_array($statusFilter, $allowedStatuses, true)): ?>

                            <span class="ms-2">
                                (Filtered Results)
                            </span>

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
