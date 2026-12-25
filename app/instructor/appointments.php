
<?php
session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "instructor") {
    header("Location: ../login.php");
    exit;
}

require_once "../config/database.php";

$instructorId = $_SESSION["user_id"];
$instructorName = htmlspecialchars($_SESSION["full_name"]);
$error = "";
$success = "";

// Check instructor approval setting
$approvalSettingStmt = $conn->prepare(
    "SELECT instructor_approval_required FROM system_settings WHERE id = 1 LIMIT 1"
);
$approvalSettingStmt->execute();
$approvalRequired = (int) $approvalSettingStmt->fetchColumn();

// Handle approve or decline
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $appointmentId = filter_var(
        $_POST["appointment_id"] ?? "",
        FILTER_VALIDATE_INT
    );

    $newStatus = $_POST["status"] ?? "";

    if (!$appointmentId || !in_array($newStatus, ["approved", "declined"], true)) {
        $error = "Invalid appointment request.";
    } elseif ($approvalRequired !== 1) {
        $error = "Instructor approval is currently disabled by the administrator.";
    } else {
        $stmt = $conn->prepare(
            "UPDATE appointments
             SET status = ?
             WHERE id = ?
             AND instructor_id = ?
             AND status = 'pending'"
        );

        $stmt->execute([
            $newStatus,
            $appointmentId,
            $instructorId
        ]);

        if ($stmt->rowCount() > 0) {
            $success = "Appointment request successfully " . $newStatus . "!";
        } else {
            $error = "Request not found or it has already been processed.";
        }
    }
}

// Retrieve instructor appointment requests
$sql = "SELECT
            ap.id,
            ap.purpose,
            ap.status,
            ap.created_at,
            ap.availability_id,
            u.full_name AS student_name,
            a.available_date,
            a.start_time,
            a.end_time
        FROM appointments ap
        INNER JOIN users u ON ap.student_id = u.id
        INNER JOIN availability a ON ap.availability_id = a.id
        WHERE ap.instructor_id = ?
        ORDER BY
            CASE WHEN ap.status = 'pending' THEN 0 ELSE 1 END,
            ap.created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->execute([$instructorId]);
$appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count appointment statuses
$totalRequests = count($appointments);
$pendingCount = 0;
$approvedCount = 0;
$declinedCount = 0;

foreach ($appointments as $appointment) {
    if ($appointment["status"] === "pending") {
        $pendingCount++;
    } elseif ($appointment["status"] === "approved") {
        $approvedCount++;
    } elseif ($appointment["status"] === "declined") {
        $declinedCount++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Appointment Requests | Campus Consultation</title>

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

        .app-header {
            background: var(--header-bg) !important;
            border-bottom: 1px solid var(--border-color);
        }

        .navbar-brand {
            color: var(--text-main) !important;
            font-weight: 700;
        }

        .app-sidebar {
            background: var(--sidebar-bg) !important;
        }

        .sidebar-brand {
            border-bottom: 1px solid #334155;
        }

        .brand-text {
            font-weight: 700 !important;
            color: #f8fafc !important;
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
            margin-bottom: 5px;
        }

        .page-description {
            color: var(--text-muted) !important;
            margin-bottom: 0;
        }

        /* SUMMARY CARDS */
        .summary-card {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 18px;
            height: 100%;
            box-shadow: 0 3px 10px rgba(15,23,42,.04);
            transition: transform .2s;
        }

        .summary-card:hover {
            transform: translateY(-3px);
        }

        .summary-label {
            color: var(--text-muted);
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .summary-number {
            font-size: 27px;
            font-weight: 800;
            color: var(--text-main);
            line-height: 1.2;
        }

        .summary-icon {
            width: 43px;
            height: 43px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }

        .icon-blue {
            background: #dbeafe;
            color: #2563eb;
        }

        .icon-yellow {
            background: #fef3c7;
            color: #b45309;
        }

        .icon-green {
            background: #d1fae5;
            color: #047857;
        }

        .icon-red {
            background: #fee2e2;
            color: #dc2626;
        }

        /* MAIN CARD */
        .request-card {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 3px 10px rgba(15,23,42,.04);
        }

        .request-card-header {
            padding: 18px 20px;
            border-bottom: 1px solid var(--border-color);
        }

        .request-card-header h5 {
            margin: 0;
            font-weight: 700;
            color: var(--text-main);
        }

        .request-card-header p {
            color: var(--text-muted);
            font-size: 13px;
            margin: 7px 0 0;
        }

        .request-card-body {
            padding: 20px;
        }

        /* TABLE */
        .table-responsive {
            border-radius: 8px;
        }

        .request-table {
            margin-bottom: 0;
            color: var(--text-main);
            border-color: var(--border-color);
            vertical-align: middle;
        }

        .request-table thead th {
            background: var(--card-inner);
            color: var(--text-muted);
            border-color: var(--border-color);
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .5px;
            padding: 14px 12px;
            white-space: nowrap;
        }

        .request-table tbody td {
            background: var(--card-bg);
            color: var(--text-main);
            border-color: var(--border-color);
            font-size: 13px;
            padding: 14px 12px;
        }

        .request-table tbody tr:hover td {
            background: var(--card-inner);
        }

        .student-name {
            font-weight: 700;
            color: var(--text-main);
        }

        .purpose-text {
            min-width: 160px;
            max-width: 260px;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        .date-text {
            white-space: nowrap;
        }

        /* STATUS BADGES */
        .status-badge {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .status-pending {
            background: #fef3c7;
            color: #92400e;
        }

        .status-approved {
            background: #d1fae5;
            color: #065f46;
        }

        .status-declined {
            background: #fee2e2;
            color: #991b1b;
        }

        .status-cancelled {
            background: #e2e8f0;
            color: #475569;
        }

        /* ACTION BUTTONS */
        .action-buttons {
            display: flex;
            align-items: center;
            gap: 7px;
            min-width: 150px;
        }

        .action-buttons .btn {
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            padding: 6px 11px;
        }

        .no-action {
            color: var(--text-muted);
            font-size: 12px;
            white-space: nowrap;
        }

        .custom-alert {
            border-radius: 8px;
            font-size: 13px;
            padding: 12px 15px;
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

        body.dark-mode .request-card {
            background: #1e293b;
            border-color: #334155;
        }

        body.dark-mode .request-card-header {
            border-color: #334155;
        }

        body.dark-mode .request-table thead th {
            background: #172033;
            color: #cbd5e1;
            border-color: #334155;
        }

        body.dark-mode .request-table tbody td {
            background: #1e293b;
            color: #f1f5f9;
            border-color: #334155;
        }

        body.dark-mode .request-table tbody tr:hover td {
            background: #273449;
        }

        body.dark-mode .student-name {
            color: #f1f5f9;
        }

        body.dark-mode .status-pending {
            background: rgba(245,158,11,.18);
            color: #fcd34d;
        }

        body.dark-mode .status-approved {
            background: rgba(16,185,129,.18);
            color: #6ee7b7;
        }

        body.dark-mode .status-declined {
            background: rgba(239,68,68,.18);
            color: #fca5a5;
        }

        body.dark-mode .status-cancelled {
            background: rgba(148,163,184,.18);
            color: #cbd5e1;
        }

        body.dark-mode .theme-toggle {
            background: #1e293b;
            border-color: #475569;
            color: #f8fafc;
        }

        body.dark-mode .icon-blue {
            background: rgba(37,99,235,.2);
            color: #93c5fd;
        }

        body.dark-mode .icon-yellow {
            background: rgba(245,158,11,.2);
            color: #fcd34d;
        }

        body.dark-mode .icon-green {
            background: rgba(16,185,129,.2);
            color: #6ee7b7;
        }

        body.dark-mode .icon-red {
            background: rgba(239,68,68,.2);
            color: #fca5a5;
        }

        @media (max-width: 768px) {
            .request-card-body {
                padding: 12px;
            }

            .request-card-header {
                padding: 16px;
            }

            .action-buttons {
                min-width: 140px;
            }

            .app-content-header {
                padding-bottom: 0;
            }

            .navbar-brand {
                font-size: 15px;
            }

            .summary-number {
                font-size: 23px;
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
                    <?= $instructorName ?>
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
                        <a href="appointments.php" class="nav-link active">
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

    <!-- MAIN CONTENT -->
    <main class="app-main">

        <div class="app-content-header">
            <div class="container-fluid">

                <h3>Appointment Requests</h3>

                <p class="page-description">
                    Review and manage student consultation requests.
                </p>

            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <!-- SUMMARY CARDS -->
                <div class="row g-3 mb-4">

                    <div class="col-6 col-xl-3">
                        <div class="summary-card">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="summary-label">Total Requests</div>
                                    <div class="summary-number">
                                        <?= $totalRequests ?>
                                    </div>
                                </div>
                                <div class="summary-icon icon-blue">📋</div>
                            </div>
                        </div>
                    </div>

                    <div class="col-6 col-xl-3">
                        <div class="summary-card">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="summary-label">Pending</div>
                                    <div class="summary-number">
                                        <?= $pendingCount ?>
                                    </div>
                                </div>
                                <div class="summary-icon icon-yellow">⏳</div>
                            </div>
                        </div>
                    </div>

                    <div class="col-6 col-xl-3">
                        <div class="summary-card">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="summary-label">Approved</div>
                                    <div class="summary-number">
                                        <?= $approvedCount ?>
                                    </div>
                                </div>
                                <div class="summary-icon icon-green">✓</div>
                            </div>
                        </div>
                    </div>

                    <div class="col-6 col-xl-3">
                        <div class="summary-card">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="summary-label">Declined</div>
                                    <div class="summary-number">
                                        <?= $declinedCount ?>
                                    </div>
                                </div>
                                <div class="summary-icon icon-red">✕</div>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- APPOINTMENT REQUEST TABLE -->
                <div class="request-card mb-4">

                    <div class="request-card-header">
                        <h5>Student Appointment Requests</h5>

                        <p>
                            Review pending requests and manage their appointment status.
                        </p>
                    </div>

                    <div class="request-card-body">

                        <?php if ($error): ?>
                            <div class="alert alert-danger custom-alert">
                                <?= htmlspecialchars($error) ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($success): ?>
                            <div class="alert alert-success custom-alert">
                                <?= htmlspecialchars($success) ?>
                            </div>
                        <?php endif; ?>

                        <div class="table-responsive">

                            <table class="table table-bordered request-table">

                                <thead>
                                    <tr>
                                        <th>Student</th>
                                        <th>Consultation Date</th>
                                        <th>Time</th>
                                        <th>Purpose</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php if ($appointments): ?>

                                        <?php foreach ($appointments as $appointment): ?>

                                            <tr>

                                                <td>
                                                    <span class="student-name">
                                                        <?= htmlspecialchars($appointment["student_name"]) ?>
                                                    </span>
                                                </td>

                                                <td class="date-text">
                                                    <?= htmlspecialchars($appointment["available_date"]) ?>
                                                </td>

                                                <td class="date-text">
                                                    <?= date("h:i A", strtotime($appointment["start_time"])) ?>
                                                    -
                                                    <?= date("h:i A", strtotime($appointment["end_time"])) ?>
                                                </td>

                                                <td>
                                                    <div class="purpose-text">
                                                        <?= nl2br(htmlspecialchars($appointment["purpose"])) ?>
                                                    </div>
                                                </td>

                                                <td>
                                                    <?php
                                                    $status = $appointment["status"];

                                                    $statusClass = [
                                                        "pending" => "status-pending",
                                                        "approved" => "status-approved",
                                                        "declined" => "status-declined",
                                                        "cancelled" => "status-cancelled"
                                                    ][$status] ?? "status-cancelled";
                                                    ?>

                                                    <span class="status-badge <?= $statusClass ?>">
                                                        <?= htmlspecialchars(ucfirst($status)) ?>
                                                    </span>
                                                </td>

                                                <td>

                                                    <?php if ($appointment["status"] === "pending" && $approvalRequired !== 1): ?>

                                                        <span class="text-muted small">
                                                            Approval disabled by administrator
                                                        </span>

                                                    <?php endif; ?>

                                                    <?php if ($appointment["status"] === "pending" && $approvalRequired === 1): ?>

                                                        <form method="POST" class="action-buttons">

                                                            <input
                                                                type="hidden"
                                                                name="appointment_id"
                                                                value="<?= (int)$appointment["id"] ?>">

                                                            <button
                                                                type="submit"
                                                                name="status"
                                                                value="approved"
                                                                class="btn btn-success btn-sm"
                                                                onclick="return confirm('Approve this appointment request?')">
                                                                Approve
                                                            </button>

                                                            <button
                                                                type="submit"
                                                                name="status"
                                                                value="declined"
                                                                class="btn btn-danger btn-sm"
                                                                onclick="return confirm('Decline this appointment request?')">
                                                                Decline
                                                            </button>

                                                        </form>

                                                    <?php else: ?>

                                                        <span class="no-action">
                                                            No action available
                                                        </span>

                                                    <?php endif; ?>

                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    <?php else: ?>

                                        <tr>
                                            <td colspan="6" class="empty-state">

                                                <span class="empty-state-icon">📅</span>

                                                <strong>No appointment requests yet.</strong>

                                                <div class="mt-1">
                                                    Student consultation requests will appear here.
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
        <strong>Campus Consultation System</strong>
        <span class="float-end">© 2026</span>
    </footer>

</div>

<script src="../../dist/js/adminlte.min.js"></script>

<script>
    // Theme settings shared with other instructor pages
    const themeToggle = document.getElementById("themeToggle");

    const savedTheme = localStorage.getItem("campusTheme");

    if (savedTheme === "dark") {
        document.body.classList.add("dark-mode");
        themeToggle.textContent = "☀️";
    } else {
        document.body.classList.remove("dark-mode");
        themeToggle.textContent = "🌙";
        localStorage.setItem("campusTheme", "light");
    }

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
