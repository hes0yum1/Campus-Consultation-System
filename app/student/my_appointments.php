
<?php
session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "student") {
    header("Location: ../login.php");
    exit;
}

require_once "../config/database.php";

$studentId = (int) $_SESSION["user_id"];
$error = "";
$success = "";

// Get system settings
$settingsStmt = $conn->prepare(
    "SELECT cancellation_limit_hours
     FROM system_settings
     WHERE id = 1
     LIMIT 1"
);
$settingsStmt->execute();
$settings = $settingsStmt->fetch(PDO::FETCH_ASSOC);

$cancellationLimit = $settings
    ? (int) $settings["cancellation_limit_hours"]
    : 0;

// Handle appointment cancellation
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $appointmentId = filter_var(
        $_POST["appointment_id"] ?? "",
        FILTER_VALIDATE_INT
    );

    if (!$appointmentId) {

        $error = "Invalid appointment request.";

    } else {

        try {
            $conn->beginTransaction();

            // Verify appointment belongs to this student and lock its record
            $check = $conn->prepare(
                "SELECT
                    ap.id,
                    ap.status,
                    a.available_date,
                    a.start_time
                 FROM appointments ap
                 INNER JOIN availability a
                    ON ap.availability_id = a.id
                 WHERE ap.id = ?
                   AND ap.student_id = ?
                 FOR UPDATE"
            );

            $check->execute([$appointmentId, $studentId]);
            $appointment = $check->fetch(PDO::FETCH_ASSOC);

            if (!$appointment) {
                throw new Exception("Appointment not found.");
            }

            if ($appointment["status"] !== "pending") {
                throw new Exception(
                    "Only pending appointments can be cancelled."
                );
            }

            // Check the latest cancellation setting
            $settingsCheck = $conn->prepare(
                "SELECT cancellation_limit_hours
                 FROM system_settings
                 WHERE id = 1
                 LIMIT 1"
            );

            $settingsCheck->execute();
            $latestSettings = $settingsCheck->fetch(PDO::FETCH_ASSOC);

            if (!$latestSettings) {
                throw new Exception(
                    "System settings are unavailable. Please contact the administrator."
                );
            }

            $limitHours = (int) $latestSettings["cancellation_limit_hours"];

            // Apply cancellation time restriction
            if ($limitHours > 0) {

                $appointmentDateTime = new DateTime(
                    $appointment["available_date"] . " " .
                    $appointment["start_time"]
                );

                $currentDateTime = new DateTime();

                $minimumCancellationTime = clone $currentDateTime;
                $minimumCancellationTime->modify(
                    "+" . $limitHours . " hours"
                );

                if ($appointmentDateTime < $minimumCancellationTime) {

                    throw new Exception(
                        "Cancellation is not allowed. You must cancel at least " .
                        $limitHours .
                        " hour(s) before your consultation."
                    );
                }
            }

            // Cancel appointment
            $update = $conn->prepare(
                "UPDATE appointments
                 SET status = 'cancelled', cancelled_at = CURRENT_TIMESTAMP
                 WHERE id = ?
                   AND student_id = ?
                   AND status = 'pending'"
            );

            $update->execute([$appointmentId, $studentId]);

            if ($update->rowCount() <= 0) {
                throw new Exception(
                    "Appointment could not be cancelled. Please refresh and try again."
                );
            }

            $conn->commit();

            $success = "Appointment cancelled successfully!";

        } catch (Exception $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $error = $e->getMessage();
        }
    }
}

// Retrieve student's appointments
$sql = "SELECT
            ap.id,
            ap.purpose,
            ap.status,
            ap.created_at,
            ap.cancelled_at,
            a.available_date,
            a.start_time,
            a.end_time,
            u.full_name AS instructor_name
        FROM appointments ap
        INNER JOIN availability a
            ON ap.availability_id = a.id
        INNER JOIN users u
            ON ap.instructor_id = u.id
        WHERE ap.student_id = ?
        ORDER BY ap.created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->execute([$studentId]);
$appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Status badge mapping
$statusClasses = [
    "pending" => "status-pending",
    "approved" => "status-approved",
    "declined" => "status-declined",
    "cancelled" => "status-cancelled"
];

function h($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>My Appointments | Campus Consultation</title>

    <link rel="stylesheet" href="../../dist/css/adminlte.min.css">

    <style>

        :root {
            --portal-bg: #111827;
            --portal-card: #1f2937;
            --portal-text: #f1f5f9;
            --portal-muted: #9ca3af;
            --portal-border: #374151;
            --portal-soft: #273449;
            --portal-table: #172033;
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
            font-size: .9rem;
            margin-bottom: 0;
        }

        /* APPOINTMENTS CARD */
        .appointments-card {
            background: var(--portal-card);
            color: var(--portal-text);
            border: 1px solid var(--portal-border);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 3px 12px rgba(0,0,0,.08);
        }

        .appointments-card .card-header {
            background: var(--portal-card);
            border-bottom: 1px solid var(--portal-border);
            padding: 16px 18px;
        }

        .appointments-card .card-body {
            padding: 18px;
        }

        .card-heading {
            color: var(--portal-text);
            font-size: .98rem;
            font-weight: 800;
            margin-bottom: 4px;
        }

        .card-subheading {
            color: var(--portal-muted);
            font-size: .78rem;
            margin-bottom: 0;
        }

        /* INTRO INFORMATION */
        .appointment-intro {
            background: var(--portal-soft);
            border: 1px solid var(--portal-border);
            border-radius: 10px;
            padding: 14px 15px;
            margin-bottom: 17px;
        }

        .intro-title {
            color: var(--portal-text);
            font-size: .85rem;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .intro-text {
            color: var(--portal-muted);
            font-size: .78rem;
            margin-bottom: 0;
            line-height: 1.55;
        }

        /* TABLE */
        .table-responsive {
            border-radius: 9px;
        }

        .appointments-table {
            margin-bottom: 0;
            min-width: 850px;
            color: var(--portal-text);
            border-color: var(--portal-border) !important;
        }

        .appointments-table thead th {
            background: var(--portal-soft);
            color: var(--portal-muted);
            font-size: .72rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .04em;
            white-space: nowrap;
            padding: 12px;
            border-color: var(--portal-border) !important;
        }

        .appointments-table tbody td {
            background: var(--portal-card);
            color: var(--portal-text);
            font-size: .81rem;
            padding: 13px 12px;
            vertical-align: middle;
            border-color: var(--portal-border) !important;
        }

        .appointments-table tbody tr {
            transition: background .15s ease;
        }

        .appointments-table tbody tr:hover td {
            background: var(--portal-soft);
        }

        .instructor-name {
            font-weight: 700;
            color: var(--portal-text);
        }

        .date-text {
            font-weight: 600;
            white-space: nowrap;
        }

        .time-text {
            white-space: nowrap;
            color: var(--portal-muted);
        }

        .purpose-text {
            min-width: 170px;
            max-width: 260px;
            white-space: normal;
            overflow-wrap: anywhere;
            line-height: 1.5;
        }

        /* STATUS BADGES */
        .appointment-status {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 20px;
            padding: 5px 10px;
            font-size: .72rem;
            font-weight: 800;
            white-space: nowrap;
        }

        .status-pending {
            background: rgba(245,158,11,.15);
            color: #fbbf24;
            border: 1px solid rgba(245,158,11,.25);
        }

        .status-approved {
            background: rgba(34,197,94,.15);
            color: #4ade80;
            border: 1px solid rgba(34,197,94,.25);
        }

        .status-declined {
            background: rgba(239,68,68,.15);
            color: #f87171;
            border: 1px solid rgba(239,68,68,.25);
        }

        .status-cancelled {
            background: rgba(148,163,184,.15);
            color: #cbd5e1;
            border: 1px solid rgba(148,163,184,.25);
        }

        /* CANCEL BUTTON */
        .cancel-btn {
            border-radius: 7px;
            font-size: .73rem;
            font-weight: 700;
            padding: 6px 10px;
            white-space: nowrap;
            transition: transform .2s ease;
        }

        .cancel-btn:hover {
            transform: translateY(-1px);
        }

        .no-action {
            color: var(--portal-muted);
            font-size: .72rem;
            white-space: nowrap;
        }

        .cancelled-date {
            display: block;
            margin-top: 5px;
            color: var(--portal-muted);
            font-size: .68rem;
            white-space: nowrap;
        }

        /* ALERTS */
        .custom-alert {
            border-radius: 8px;
            padding: 12px 14px;
            font-size: .83rem;
            margin-bottom: 16px;
        }

        /* EMPTY STATE */
        .empty-state {
            text-align: center;
            padding: 42px 18px;
        }

        .empty-icon {
            width: 60px;
            height: 60px;
            border-radius: 15px;
            background: rgba(37,99,235,.15);
            color: #60a5fa;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin: 0 auto 14px;
        }

        .empty-title {
            color: var(--portal-text);
            font-weight: 800;
            font-size: 1.05rem;
            margin-bottom: 7px;
        }

        .empty-description {
            color: var(--portal-muted);
            font-size: .83rem;
            max-width: 430px;
            line-height: 1.6;
            margin: 0 auto 17px;
        }

        .empty-action {
            font-size: .82rem;
            font-weight: 700;
            border-radius: 8px;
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
            --portal-table: #ffffff;
        }

        body.light-mode .app-header,
        body.light-mode .app-footer {
            background: #fff !important;
        }

        body.light-mode .navbar-brand,
        body.light-mode .user-name {
            color: #1e293b !important;
        }

        body.light-mode .appointments-card,
        body.light-mode .appointments-card .card-header {
            background: #fff !important;
        }

        body.light-mode .appointments-table thead th {
            background: #f1f5f9 !important;
            color: #64748b !important;
        }

        body.light-mode .appointments-table tbody td {
            background: #fff !important;
            color: #1e293b !important;
        }

        body.light-mode .appointments-table tbody tr:hover td {
            background: #f8fafc !important;
        }

        body.light-mode .instructor-name,
        body.light-mode .empty-title,
        body.light-mode .intro-title,
        body.light-mode .card-heading {
            color: #1e293b;
        }

        body.light-mode .status-cancelled {
            color: #64748b;
        }

        /* RESPONSIVE */
        @media (max-width: 768px) {

            .page-title {
                font-size: 1.25rem;
            }

            .appointments-card .card-header {
                padding: 13px;
            }

            .appointments-card .card-body {
                padding: 13px;
            }

            .appointment-intro {
                padding: 12px;
            }

            .user-name {
                display: none;
            }

            .empty-state {
                padding: 30px 12px;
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
                        <a href="my_appointments.php" class="nav-link active">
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

                <div class="page-header">

                    <h1 class="page-title">
                        My Appointments
                    </h1>

                    <p class="page-subtitle">
                        View and manage your consultation requests.
                    </p>

                </div>

            </div>

        </div>

        <div class="app-content">

            <div class="container-fluid">

                <div class="card appointments-card">

                    <div class="card-header">

                        <h3 class="card-heading">
                            📋 My Consultation Appointments
                        </h3>

                        <p class="card-subheading">
                            Review your appointment details and current request status.
                        </p>

                    </div>

                    <div class="card-body">

                        <!-- APPOINTMENT INFORMATION -->
                        <div class="appointment-intro">

                            <div class="intro-title">
                                ℹ️ Appointment Information
                            </div>

                            <p class="intro-text">
                                Pending requests may be cancelled according to the campus cancellation policy.
                                Approved, declined, and cancelled appointments cannot be changed from this page.
                            </p>

                            <p class="intro-text mt-2">

                                <strong>Cancellation limit:</strong>

                                <?php if ($cancellationLimit === 0): ?>

                                    No advance-hour restriction.

                                <?php else: ?>

                                    At least <?= $cancellationLimit ?> hour(s) before consultation.

                                <?php endif; ?>

                            </p>

                        </div>

                        <!-- ERROR ALERT -->
                        <?php if ($error): ?>

                            <div class="alert alert-danger custom-alert">
                                <strong>⚠️ Notice:</strong>
                                <?= h($error) ?>
                            </div>

                        <?php endif; ?>

                        <!-- SUCCESS ALERT -->
                        <?php if ($success): ?>

                            <div class="alert alert-success custom-alert">
                                <strong>✅ Success:</strong>
                                <?= h($success) ?>
                            </div>

                        <?php endif; ?>

                        <!-- APPOINTMENTS TABLE -->
                        <?php if ($appointments): ?>

                            <div class="table-responsive">

                                <table class="table table-bordered appointments-table">

                                    <thead>

                                        <tr>
                                            <th>Instructor</th>
                                            <th>Date</th>
                                            <th>Time</th>
                                            <th>Purpose</th>
                                            <th>Status</th>
                                            <th>Action</th>
                                        </tr>

                                    </thead>

                                    <tbody>

                                    <?php foreach ($appointments as $appointment): ?>

                                        <?php
                                        $status = $appointment["status"];

                                        $statusClass = $statusClasses[$status]
                                            ?? "status-cancelled";
                                        ?>

                                        <tr>

                                            <td>
                                                <span class="instructor-name">
                                                    <?= h($appointment["instructor_name"]) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <span class="date-text">
                                                    <?= date(
                                                        "M d, Y",
                                                        strtotime($appointment["available_date"])
                                                    ) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <span class="time-text">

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
                                                <div class="purpose-text">
                                                    <?= nl2br(h($appointment["purpose"])) ?>
                                                </div>
                                            </td>

                                            <td>

                                                <span class="appointment-status <?= h($statusClass) ?>">
                                                    <?= h(ucfirst($status)) ?>
                                                </span>

                                                <?php if ($status === "cancelled" && !empty($appointment["cancelled_at"])): ?>

                                                    <small class="cancelled-date">
                                                        Cancelled:
                                                        <?= h(date(
                                                            "M d, Y h:i A",
                                                            strtotime($appointment["cancelled_at"])
                                                        )) ?>
                                                    </small>

                                                <?php endif; ?>

                                            </td>

                                            <td>

                                                <?php if ($status === "pending"): ?>

                                                    <form
                                                        method="POST"
                                                        onsubmit="return confirm('Are you sure you want to cancel this appointment?');"
                                                    >

                                                        <input
                                                            type="hidden"
                                                            name="appointment_id"
                                                            value="<?= (int) $appointment["id"] ?>"
                                                        >

                                                        <button
                                                            type="submit"
                                                            class="btn btn-danger btn-sm cancel-btn"
                                                        >
                                                            ✖ Cancel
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

                                    </tbody>

                                </table>

                            </div>

                        <?php else: ?>

                            <!-- EMPTY STATE -->
                            <div class="empty-state">

                                <div class="empty-icon">
                                    📅
                                </div>

                                <h3 class="empty-title">
                                    No Appointments Yet
                                </h3>

                                <p class="empty-description">
                                    You haven't submitted any consultation requests yet.
                                    Browse available instructor schedules and book your first consultation.
                                </p>

                                <a
                                    href="book_appointment.php"
                                    class="btn btn-primary empty-action"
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
