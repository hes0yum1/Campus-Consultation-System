
<?php
session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "instructor") {
    header("Location: ../login.php");
    exit;
}

require_once "../config/database.php";

$instructorId = (int) $_SESSION["user_id"];
$instructorName = $_SESSION["full_name"] ?? "Instructor";
$search = trim($_GET["search"] ?? "");

// Retrieve completed consultations
$sql = "SELECT
            ap.id AS appointment_id,
            u.full_name AS student_name,
            ap.purpose,
            a.available_date,
            a.start_time,
            a.end_time,
            q.queue_number,
            q.status AS queue_status,
            q.attendance,
            q.outcome_note,
            q.updated_at AS completed_at
        FROM appointments ap
        INNER JOIN users u
            ON ap.student_id = u.id
        INNER JOIN availability a
            ON ap.availability_id = a.id
        INNER JOIN consultation_queue q
            ON ap.id = q.appointment_id
        WHERE ap.instructor_id = ?
        AND q.status = 'completed'";

$params = [$instructorId];

if ($search !== "") {
    $sql .= " AND (
        u.full_name LIKE ?
        OR ap.purpose LIKE ?
    )";

    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
}

$sql .= " ORDER BY a.available_date DESC, a.start_time DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$histories = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Total completed consultations
$countStmt = $conn->prepare(
    "SELECT COUNT(*)
     FROM appointments ap
     INNER JOIN consultation_queue q
        ON ap.id = q.appointment_id
     WHERE ap.instructor_id = ?
     AND q.status = 'completed'"
);

$countStmt->execute([$instructorId]);
$totalCompleted = (int) $countStmt->fetchColumn();

// Attendance statistics
$attendanceStmt = $conn->prepare(
    "SELECT
        SUM(CASE WHEN LOWER(attendance) = 'present' THEN 1 ELSE 0 END) AS present_count,
        SUM(CASE WHEN LOWER(attendance) = 'absent' THEN 1 ELSE 0 END) AS absent_count
     FROM appointments ap
     INNER JOIN consultation_queue q
        ON ap.id = q.appointment_id
     WHERE ap.instructor_id = ?
     AND q.status = 'completed'"
);

$attendanceStmt->execute([$instructorId]);
$attendanceStats = $attendanceStmt->fetch(PDO::FETCH_ASSOC);

$totalPresent = (int) ($attendanceStats["present_count"] ?? 0);
$totalAbsent = (int) ($attendanceStats["absent_count"] ?? 0);

function attendanceLabel($attendance)
{
    if (strtolower((string) $attendance) === "present") {
        return "Present";
    }

    if (strtolower((string) $attendance) === "absent") {
        return "Absent";
    }

    return "Not Recorded";
}

function attendanceClass($attendance)
{
    if (strtolower((string) $attendance) === "present") {
        return "attendance-present";
    }

    if (strtolower((string) $attendance) === "absent") {
        return "attendance-absent";
    }

    return "attendance-pending";
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Consultation History | Campus Consultation</title>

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

        /* HEADER */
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

        /* PAGE HEADER */
        .app-content-header h3 {
            font-weight: 800;
            color: var(--text-main) !important;
            margin-bottom: 5px;
        }

        .page-description {
            color: var(--text-muted) !important;
            margin-bottom: 0;
        }

        /* SUMMARY CARDS */
        .history-stat {
            background: var(--card-bg) !important;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            min-height: 125px;
            padding: 20px;
            box-shadow: 0 3px 10px rgba(15,23,42,.04);
            transition: transform .2s, box-shadow .2s;
            height: 100%;
        }

        .history-stat:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 18px rgba(15,23,42,.08);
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
            font-size: 19px;
            font-weight: 800;
        }

        .icon-completed {
            background: #d1fae5;
            color: #047857;
        }

        .icon-present {
            background: #dbeafe;
            color: #2563eb;
        }

        .icon-absent {
            background: #fee2e2;
            color: #dc2626;
        }

        /* HISTORY CARD */
        .history-card {
            background: var(--card-bg) !important;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 3px 10px rgba(15,23,42,.04);
        }

        .history-card-header {
            padding: 18px 20px;
            border-bottom: 1px solid var(--border-color);
        }

        .history-card-header h5 {
            margin: 0;
            font-weight: 700;
            color: var(--text-main) !important;
        }

        .history-card-header p {
            color: var(--text-muted) !important;
            font-size: 13px;
            margin: 7px 0 0;
            line-height: 1.5;
        }

        .history-card-body {
            padding: 20px;
        }

        /* SEARCH */
        .history-search .form-control {
            background: var(--card-inner) !important;
            color: var(--text-main) !important;
            border: 1px solid var(--border-color) !important;
            border-radius: 7px;
            font-size: 13px;
            min-height: 40px;
        }

        .history-search .form-control::placeholder {
            color: var(--text-muted) !important;
        }

        .history-search .form-control:focus {
            border-color: #3b82f6 !important;
            box-shadow: 0 0 0 .15rem rgba(59,130,246,.15);
        }

        .history-search .btn {
            border-radius: 7px;
            font-size: 13px;
            font-weight: 600;
            min-height: 40px;
        }

        /* TABLE */
        .table-responsive {
            border-radius: 8px;
        }

        .history-table {
            min-width: 1100px;
            margin-bottom: 0;
            color: var(--text-main) !important;
            border-color: var(--border-color) !important;
            vertical-align: middle;
        }

        .history-table thead th {
            background: var(--card-inner) !important;
            color: var(--text-muted) !important;
            border-color: var(--border-color) !important;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .4px;
            padding: 14px 12px;
            white-space: nowrap;
        }

        .history-table tbody td {
            background: var(--card-bg) !important;
            color: var(--text-main) !important;
            border-color: var(--border-color) !important;
            font-size: 12px;
            padding: 14px 12px;
            vertical-align: middle;
        }

        .history-table tbody tr:hover td {
            background: var(--card-inner) !important;
        }

        .student-name {
            font-weight: 700;
            color: var(--text-main) !important;
        }

        .queue-number {
            font-size: 14px;
            font-weight: 800;
            color: #2563eb !important;
            white-space: nowrap;
        }

        .purpose-text {
            min-width: 150px;
            max-width: 230px;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        .date-text {
            white-space: nowrap;
        }

        /* STATUS BADGES */
        .completed-badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            background: #d1fae5;
            color: #065f46;
            white-space: nowrap;
        }

        .attendance-present {
            color: #16a34a !important;
            font-weight: 800;
            white-space: nowrap;
        }

        .attendance-absent {
            color: #dc2626 !important;
            font-weight: 800;
            white-space: nowrap;
        }

        .attendance-pending {
            color: #d97706 !important;
            font-weight: 700;
            white-space: nowrap;
        }

        .outcome-text {
            min-width: 150px;
            max-width: 250px;
            line-height: 1.6;
            overflow-wrap: anywhere;
            white-space: normal;
        }

        /* EMPTY STATE */
        .empty-state {
            padding: 45px 15px !important;
            text-align: center;
            color: var(--text-muted) !important;
        }

        .empty-state-icon {
            display: block;
            font-size: 35px;
            margin-bottom: 12px;
        }

        .app-footer {
            background: var(--header-bg) !important;
            border-top: 1px solid var(--border-color);
            color: var(--text-muted) !important;
        }

        /* THEME BUTTON */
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

        body.dark-mode .history-stat,
        body.dark-mode .history-card {
            background: #1e293b !important;
            border-color: #334155 !important;
        }

        body.dark-mode .history-card-header {
            border-color: #334155 !important;
        }

        body.dark-mode .history-search .form-control {
            background: #172033 !important;
            color: #f1f5f9 !important;
            border-color: #475569 !important;
        }

        body.dark-mode .history-table thead th {
            background: #172033 !important;
            color: #cbd5e1 !important;
            border-color: #334155 !important;
        }

        body.dark-mode .history-table tbody td {
            background: #1e293b !important;
            color: #f1f5f9 !important;
            border-color: #334155 !important;
        }

        body.dark-mode .history-table tbody tr:hover td {
            background: #273449 !important;
        }

        body.dark-mode .student-name {
            color: #f1f5f9 !important;
        }

        body.dark-mode .queue-number {
            color: #93c5fd !important;
        }

        body.dark-mode .icon-completed {
            background: rgba(16,185,129,.18);
            color: #6ee7b7;
        }

        body.dark-mode .icon-present {
            background: rgba(37,99,235,.2);
            color: #93c5fd;
        }

        body.dark-mode .icon-absent {
            background: rgba(239,68,68,.18);
            color: #fca5a5;
        }

        body.dark-mode .completed-badge {
            background: rgba(16,185,129,.18);
            color: #6ee7b7;
        }

        body.dark-mode .attendance-present {
            color: #4ade80 !important;
        }

        body.dark-mode .attendance-absent {
            color: #f87171 !important;
        }

        body.dark-mode .attendance-pending {
            color: #fbbf24 !important;
        }

        body.dark-mode .theme-toggle {
            background: #1e293b;
            border-color: #475569;
            color: #f8fafc;
        }

        @media (max-width: 768px) {
            .history-card-body {
                padding: 12px;
            }

            .history-card-header {
                padding: 16px;
            }

            .history-stat {
                margin-bottom: 15px;
            }

            .app-content-header {
                padding-bottom: 0;
            }

            .history-search .search-actions {
                margin-top: 10px;
            }

            .navbar-brand {
                font-size: 15px;
            }

            .stat-number {
                font-size: 25px;
            }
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

                <span class="me-1">
                    <?= htmlspecialchars($instructorName) ?>
                </span>

                <button
                    type="button"
                    class="theme-toggle"
                    id="themeToggle"
                    title="Toggle dark/light mode"
                    aria-label="Toggle dark/light mode">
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
            <span class="brand-text">
                Instructor Portal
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
                        <a href="history.php" class="nav-link active">
                            <p>Consultation History</p>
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

                <h3>Consultation History</h3>

                <p class="page-description">
                    View your completed consultations, student attendance, and recorded outcomes.
                </p>

            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <!-- STATISTICS -->
                <div class="row g-3 mb-4">

                    <div class="col-lg-4 col-md-6 col-12">

                        <div class="history-stat">
                            <div class="d-flex justify-content-between align-items-start">

                                <div>
                                    <div class="stat-label">
                                        Total Completed Consultations
                                    </div>

                                    <div class="stat-number">
                                        <?= $totalCompleted ?>
                                    </div>

                                    <div class="stat-description">
                                        Successfully completed sessions
                                    </div>
                                </div>

                                <div class="stat-icon icon-completed">
                                    ✓
                                </div>

                            </div>
                        </div>

                    </div>

                    <div class="col-lg-4 col-md-6 col-12">

                        <div class="history-stat">
                            <div class="d-flex justify-content-between align-items-start">

                                <div>
                                    <div class="stat-label">
                                        Students Present
                                    </div>

                                    <div class="stat-number">
                                        <?= $totalPresent ?>
                                    </div>

                                    <div class="stat-description">
                                        Recorded present attendance
                                    </div>
                                </div>

                                <div class="stat-icon icon-present">
                                    P
                                </div>

                            </div>
                        </div>

                    </div>

                    <div class="col-lg-4 col-md-6 col-12">

                        <div class="history-stat">
                            <div class="d-flex justify-content-between align-items-start">

                                <div>
                                    <div class="stat-label">
                                        Students Absent
                                    </div>

                                    <div class="stat-number">
                                        <?= $totalAbsent ?>
                                    </div>

                                    <div class="stat-description">
                                        Recorded absent attendance
                                    </div>
                                </div>

                                <div class="stat-icon icon-absent">
                                    A
                                </div>

                            </div>
                        </div>

                    </div>

                </div>

                <!-- HISTORY TABLE -->
                <div class="history-card mb-4">

                    <div class="history-card-header">

                        <h5>
                            Completed Consultation Records
                        </h5>

                        <p>
                            Review completed consultation sessions, attendance, and outcome notes.
                        </p>

                    </div>

                    <div class="history-card-body">

                        <!-- SEARCH -->
                        <form method="GET" class="history-search mb-4">

                            <div class="row align-items-center">

                                <div class="col-md-5 col-12">

                                    <input
                                        type="text"
                                        name="search"
                                        class="form-control"
                                        placeholder="Search student name or purpose..."
                                        value="<?= htmlspecialchars($search) ?>">

                                </div>

                                <div class="col-md-3 col-12 search-actions">

                                    <button
                                        type="submit"
                                        class="btn btn-primary">
                                        Search
                                    </button>

                                    <a
                                        href="history.php"
                                        class="btn btn-secondary">
                                        Reset
                                    </a>

                                </div>

                            </div>

                        </form>

                        <!-- RECORDS -->
                        <div class="table-responsive">

                            <table class="table table-bordered history-table">

                                <thead>
                                    <tr>
                                        <th>Queue No.</th>
                                        <th>Student Name</th>
                                        <th>Consultation Date</th>
                                        <th>Time</th>
                                        <th>Purpose</th>
                                        <th>Status</th>
                                        <th>Attendance</th>
                                        <th>Outcome Note</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php if ($histories): ?>

                                        <?php foreach ($histories as $history): ?>

                                            <tr>

                                                <td>
                                                    <span class="queue-number">
                                                        #<?= (int) $history["queue_number"] ?>
                                                    </span>
                                                </td>

                                                <td>
                                                    <span class="student-name">
                                                        <?= htmlspecialchars($history["student_name"]) ?>
                                                    </span>
                                                </td>

                                                <td class="date-text">
                                                    <?= date(
                                                        "M d, Y",
                                                        strtotime($history["available_date"])
                                                    ) ?>
                                                </td>

                                                <td class="date-text">
                                                    <?= date(
                                                        "h:i A",
                                                        strtotime($history["start_time"])
                                                    ) ?>
                                                    -
                                                    <?= date(
                                                        "h:i A",
                                                        strtotime($history["end_time"])
                                                    ) ?>
                                                </td>

                                                <td>
                                                    <div class="purpose-text">
                                                        <?= htmlspecialchars($history["purpose"]) ?>
                                                    </div>
                                                </td>

                                                <td>
                                                    <span class="completed-badge">
                                                        Completed
                                                    </span>
                                                </td>

                                                <td>
                                                    <span class="<?= attendanceClass($history["attendance"]) ?>">
                                                        <?= htmlspecialchars(
                                                            attendanceLabel($history["attendance"])
                                                        ) ?>
                                                    </span>
                                                </td>

                                                <td>
                                                    <div class="outcome-text">

                                                        <?php if (!empty($history["outcome_note"])): ?>

                                                            <?= nl2br(htmlspecialchars($history["outcome_note"])) ?>

                                                        <?php else: ?>

                                                            <span class="text-secondary">
                                                                No outcome recorded
                                                            </span>

                                                        <?php endif; ?>

                                                    </div>
                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    <?php else: ?>

                                        <tr>
                                            <td colspan="8" class="empty-state">

                                                <span class="empty-state-icon">
                                                    📚
                                                </span>

                                                <strong>
                                                    No completed consultation records found.
                                                </strong>

                                                <div class="mt-1">
                                                    Completed consultations will appear here.
                                                </div>

                                            </td>
                                        </tr>

                                    <?php endif; ?>

                                </tbody>

                            </table>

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

<script src="../../dist/js/adminlte.min.js"></script>

<script>
    // Shared theme settings
    const themeToggle = document.getElementById("themeToggle");

    const savedTheme = localStorage.getItem("campusTheme");

    function applyTheme(theme) {
        if (theme === "dark") {
            document.body.classList.add("dark-mode");
            themeToggle.textContent = "☀️";
        } else {
            document.body.classList.remove("dark-mode");
            themeToggle.textContent = "🌙";
        }
    }

    applyTheme(savedTheme || "light");

    themeToggle.addEventListener("click", function () {
        const isDark = document.body.classList.contains("dark-mode");
        const newTheme = isDark ? "light" : "dark";

        localStorage.setItem("campusTheme", newTheme);

        applyTheme(newTheme);
    });
</script>

</body>
</html>
