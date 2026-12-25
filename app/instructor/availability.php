
<?php
session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "instructor") {
    header("Location: ../login.php");
    exit;
}

require_once "../config/database.php";

$error = "";
$success = "";
$instructorId = (int) $_SESSION["user_id"];
$editSchedule = null;

// Read the campus consultation hours configured by the Administrator.
// These limits are enforced server-side for BOTH creating and editing schedules.
$settingsStmt = $conn->prepare(
    "SELECT consultation_start_time, consultation_end_time
     FROM system_settings
     WHERE id = 1
     LIMIT 1"
);
$settingsStmt->execute();
$consultationSettings = $settingsStmt->fetch(PDO::FETCH_ASSOC);

function availabilityTimeToMinutes($time)
{
    if (!is_string($time) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $time)) {
        return false;
    }

    $parts = explode(':', $time);
    return ((int) $parts[0] * 60) + (int) $parts[1];
}

// CREATE OR UPDATE SCHEDULE
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "create";
    $date = trim($_POST["available_date"] ?? "");
    $start = trim($_POST["start_time"] ?? "");
    $end = trim($_POST["end_time"] ?? "");
    $capacity = filter_var($_POST["capacity"] ?? "", FILTER_VALIDATE_INT);

    if (!$date || !$start || !$end || $capacity === false || $capacity === null) {
        $error = "Please complete all fields with valid values.";
    } elseif ($date < date("Y-m-d")) {
        $error = "You cannot create or move a schedule to a past date.";
    } elseif ($start >= $end) {
        $error = "End time must be later than start time.";
    } elseif (!$consultationSettings) {
        $error = "Consultation settings are unavailable. Please contact the Administrator.";
    } elseif (
        availabilityTimeToMinutes($start) === false ||
        availabilityTimeToMinutes($end) === false
    ) {
        $error = "Please enter valid start and end times.";
    } elseif (
        availabilityTimeToMinutes($start) < availabilityTimeToMinutes($consultationSettings["consultation_start_time"]) ||
        availabilityTimeToMinutes($end) > availabilityTimeToMinutes($consultationSettings["consultation_end_time"])
    ) {
        $allowedStart = date("h:i A", strtotime($consultationSettings["consultation_start_time"]));
        $allowedEnd = date("h:i A", strtotime($consultationSettings["consultation_end_time"]));
        $error = "Consultation schedules must be within the campus consultation hours (" . $allowedStart . " - " . $allowedEnd . ").";
    } elseif ($capacity < 1 || $capacity > 100) {
        $error = "Capacity must be between 1 and 100.";
    } elseif ($action === "update") {
        $scheduleId = filter_var($_POST["schedule_id"] ?? "", FILTER_VALIDATE_INT);

        if (!$scheduleId) {
            $error = "Invalid schedule selected.";
        } else {
            $find = $conn->prepare(
                "SELECT * FROM availability
                 WHERE id = ? AND instructor_id = ? AND status = 'available'
                 LIMIT 1"
            );
            $find->execute([$scheduleId, $instructorId]);
            $existing = $find->fetch(PDO::FETCH_ASSOC);

            if (!$existing) {
                $error = "Schedule not found or it is no longer available for editing.";
            } else {
                $confirmed = $conn->prepare(
                    "SELECT COUNT(*) FROM appointments
                     WHERE availability_id = ? AND status = 'approved'"
                );
                $confirmed->execute([$scheduleId]);

                if ((int) $confirmed->fetchColumn() > 0) {
                    $error = "This schedule cannot be edited because it already has a confirmed appointment.";
                } else {
                    $bookingCount = $conn->prepare(
                        "SELECT COUNT(*) FROM appointments
                         WHERE availability_id = ? AND status IN ('pending', 'approved')"
                    );
                    $bookingCount->execute([$scheduleId]);
                    $existingBookings = (int) $bookingCount->fetchColumn();

                    if ($capacity < $existingBookings) {
                        $error = "Capacity cannot be lower than the number of existing active bookings (" . $existingBookings . ").";
                    } else {
                        $overlap = $conn->prepare(
                            "SELECT COUNT(*) FROM availability
                             WHERE instructor_id = ?
                               AND id <> ?
                               AND available_date = ?
                               AND status = 'available'
                               AND start_time < ?
                               AND end_time > ?"
                        );
                        $overlap->execute([$instructorId, $scheduleId, $date, $end, $start]);

                        if ((int) $overlap->fetchColumn() > 0) {
                            $error = "This schedule overlaps another available schedule.";
                        } else {
                            $update = $conn->prepare(
                                "UPDATE availability
                                 SET available_date = ?, start_time = ?, end_time = ?, capacity = ?
                                 WHERE id = ? AND instructor_id = ? AND status = 'available'"
                            );
                            $update->execute([$date, $start, $end, $capacity, $scheduleId, $instructorId]);
                            $success = "Availability schedule updated successfully!";
                        }
                    }
                }
            }
        }
    } else {
        $check = $conn->prepare(
            "SELECT COUNT(*) FROM availability
             WHERE instructor_id = ?
               AND available_date = ?
               AND status = 'available'
               AND start_time < ?
               AND end_time > ?"
        );
        $check->execute([$instructorId, $date, $end, $start]);

        if ((int) $check->fetchColumn() > 0) {
            $error = "This schedule overlaps an existing availability.";
        } else {
            $insert = $conn->prepare(
                "INSERT INTO availability
                 (instructor_id, available_date, start_time, end_time, capacity)
                 VALUES (?, ?, ?, ?, ?)"
            );
            $insert->execute([$instructorId, $date, $start, $end, $capacity]);
            $success = "Availability schedule added successfully!";
        }
    }
}

// LOAD SCHEDULE FOR EDITING
if (isset($_GET["edit"]) && ctype_digit((string) $_GET["edit"])) {
    $editId = (int) $_GET["edit"];

    $find = $conn->prepare(
        "SELECT a.*,
                (SELECT COUNT(*) FROM appointments ap
                 WHERE ap.availability_id = a.id AND ap.status = 'approved') AS confirmed_count
         FROM availability a
         WHERE a.id = ? AND a.instructor_id = ? AND a.status = 'available'
         LIMIT 1"
    );
    $find->execute([$editId, $instructorId]);
    $candidate = $find->fetch(PDO::FETCH_ASSOC);

    if ($candidate && (int) $candidate["confirmed_count"] === 0) {
        $editSchedule = $candidate;
    } elseif ($candidate) {
        $error = "This schedule cannot be edited because it already has a confirmed appointment.";
    } else {
        $error = "Schedule not found or it is no longer available for editing.";
    }
}

// GET INSTRUCTOR SCHEDULES
$stmt = $conn->prepare(
    "SELECT a.*,
            (SELECT COUNT(*) FROM appointments ap
             WHERE ap.availability_id = a.id AND ap.status = 'approved') AS confirmed_count
     FROM availability a
     WHERE a.instructor_id = ?
     ORDER BY a.available_date DESC, a.start_time ASC"
);
$stmt->execute([$instructorId]);
$schedules = $stmt->fetchAll(PDO::FETCH_ASSOC);

$instructorName = htmlspecialchars($_SESSION["full_name"] ?? "Instructor", ENT_QUOTES, "UTF-8");
$today = date("Y-m-d");

$totalSchedules = count($schedules);
$availableSchedules = 0;
$confirmedSchedules = 0;
$upcomingSchedules = 0;

foreach ($schedules as $schedule) {
    if ($schedule["status"] === "available") {
        $availableSchedules++;

        if ($schedule["available_date"] >= $today) {
            $upcomingSchedules++;
        }
    }

    if ((int) $schedule["confirmed_count"] > 0) {
        $confirmedSchedules++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Manage Availability | Campus Consultation</title>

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
            color: #f8fafc !important;
            font-weight: 700 !important;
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
            color: var(--text-main) !important;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .page-description {
            color: var(--text-muted) !important;
            margin-bottom: 0;
        }

        .stat-card,
        .content-card {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 13px;
            box-shadow: 0 3px 12px rgba(15,23,42,.035);
        }

        .stat-card {
            padding: 18px;
            height: 100%;
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .stat-icon {
            width: 46px;
            height: 46px;
            flex: 0 0 46px;
            display: grid;
            place-items: center;
            border-radius: 12px;
            font-size: 21px;
        }

        .icon-blue {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .icon-green {
            background: #dcfce7;
            color: #15803d;
        }

        .icon-purple {
            background: #ede9fe;
            color: #6d28d9;
        }

        .icon-orange {
            background: #ffedd5;
            color: #c2410c;
        }

        .stat-label {
            color: var(--text-muted);
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 4px;
        }

        .stat-value {
            color: var(--text-main);
            font-size: 25px;
            line-height: 1.1;
            font-weight: 800;
        }

        .content-card {
            overflow: hidden;
            margin-bottom: 22px;
        }

        .card-heading {
            padding: 17px 20px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        .card-heading h5 {
            color: var(--text-main);
            font-weight: 750;
            margin: 0;
        }

        .card-body-custom {
            padding: 20px;
        }

        .info-panel {
            background: var(--card-inner);
            border: 1px solid var(--border-color);
            border-radius: 10px;
            padding: 14px 16px;
            margin-bottom: 20px;
            color: var(--text-muted);
            line-height: 1.55;
        }

        .info-panel strong {
            display: block;
            color: var(--text-main);
            margin-bottom: 3px;
        }

        .form-label {
            color: var(--text-main) !important;
            font-weight: 650;
        }

        .form-control {
            background: var(--card-inner) !important;
            color: var(--text-main) !important;
            border: 1px solid var(--border-color) !important;
            border-radius: 8px;
            min-height: 44px;
        }

        .form-control:focus {
            border-color: #3b82f6 !important;
            box-shadow: 0 0 0 .15rem rgba(59,130,246,.2);
        }

        .form-text {
            color: var(--text-muted) !important;
        }

        .btn {
            border-radius: 8px;
            font-weight: 600;
        }

        .table {
            color: var(--text-main) !important;
            margin-bottom: 0;
            border-color: var(--border-color) !important;
        }

        .table thead th {
            background: var(--card-inner) !important;
            color: var(--text-muted) !important;
            border-color: var(--border-color) !important;
            font-size: 11px;
            font-weight: 750;
            text-transform: uppercase;
            letter-spacing: .04em;
            white-space: nowrap;
            vertical-align: middle;
            padding: 13px 12px;
        }

        .table tbody td {
            background: var(--card-bg) !important;
            color: var(--text-main) !important;
            border-color: var(--border-color) !important;
            vertical-align: middle;
            padding: 13px 12px;
        }

        .table tbody tr:hover td {
            background: var(--card-inner) !important;
        }

        .status-badge {
            border-radius: 20px;
            padding: 7px 11px;
            font-weight: 650;
        }

        .empty-state {
            text-align: center;
            padding: 38px 20px !important;
        }

        .empty-state .empty-icon {
            font-size: 30px;
            margin-bottom: 8px;
        }

        .empty-state h6 {
            color: var(--text-main);
            font-weight: 750;
            margin-bottom: 6px;
        }

        .empty-state p {
            color: var(--text-muted);
            margin: 0;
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

        .schedule-date {
            font-weight: 700;
            color: var(--text-main);
        }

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

        body.dark-mode .stat-card,
        body.dark-mode .content-card {
            background: #1e293b;
            border-color: #334155;
        }

        body.dark-mode .info-panel,
        body.dark-mode .form-control {
            background: #172033 !important;
            border-color: #475569 !important;
            color: #f1f5f9 !important;
        }

        body.dark-mode .form-control::-webkit-calendar-picker-indicator {
            filter: invert(1);
        }

        body.dark-mode .table thead th {
            background: #172033 !important;
            color: #cbd5e1 !important;
            border-color: #334155 !important;
        }

        body.dark-mode .table tbody td {
            background: #1e293b !important;
            color: #f1f5f9 !important;
            border-color: #334155 !important;
        }

        body.dark-mode .table tbody tr:hover td {
            background: #273449 !important;
        }

        body.dark-mode .theme-toggle {
            background: #1e293b;
            border-color: #475569;
            color: #f8fafc;
        }

        @media (max-width: 768px) {
            .card-body-custom {
                padding: 15px;
            }

            .card-heading {
                padding: 15px;
            }

            .app-content-header {
                padding-bottom: 0;
            }

            .navbar-brand {
                font-size: 15px;
            }

            .stat-card {
                padding: 14px;
            }

            .stat-value {
                font-size: 22px;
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
                <span class="me-1"><?= $instructorName ?></span>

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
            <span class="brand-text">Instructor Portal</span>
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
                        <a href="availability.php" class="nav-link active">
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

    <!-- MAIN CONTENT -->
    <main class="app-main">

        <div class="app-content-header">
            <div class="container-fluid">
                <h3>Manage Availability</h3>
                <p class="page-description">
                    Create and manage your consultation schedules, available time slots, and student capacity.
                </p>
            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <!-- SUMMARY CARDS -->
                <div class="row g-3 mb-4">

                    <div class="col-12 col-sm-6 col-xl-3">
                        <div class="stat-card">
                            <div class="stat-icon icon-blue">📅</div>
                            <div>
                                <div class="stat-label">Total Schedules</div>
                                <div class="stat-value"><?= $totalSchedules ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-sm-6 col-xl-3">
                        <div class="stat-card">
                            <div class="stat-icon icon-green">✓</div>
                            <div>
                                <div class="stat-label">Available Schedules</div>
                                <div class="stat-value"><?= $availableSchedules ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-sm-6 col-xl-3">
                        <div class="stat-card">
                            <div class="stat-icon icon-purple">👥</div>
                            <div>
                                <div class="stat-label">With Confirmed Bookings</div>
                                <div class="stat-value"><?= $confirmedSchedules ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-sm-6 col-xl-3">
                        <div class="stat-card">
                            <div class="stat-icon icon-orange">⏳</div>
                            <div>
                                <div class="stat-label">Upcoming Available</div>
                                <div class="stat-value"><?= $upcomingSchedules ?></div>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- ADD OR EDIT SCHEDULE -->
                <div class="content-card">

                    <div class="card-heading">
                        <h5>
                            <?= $editSchedule ? "Edit Consultation Schedule" : "Add Consultation Schedule" ?>
                        </h5>

                        <?php if ($editSchedule): ?>
                            <span class="badge text-bg-warning">Editing Schedule</span>
                        <?php else: ?>
                            <span class="badge text-bg-primary">New Schedule</span>
                        <?php endif; ?>
                    </div>

                    <div class="card-body-custom">

                        <?php if ($error): ?>
                            <div class="alert alert-danger" role="alert">
                                <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($success): ?>
                            <div class="alert alert-success" role="alert">
                                <?= htmlspecialchars($success, ENT_QUOTES, "UTF-8") ?>
                            </div>
                        <?php endif; ?>

                        <div class="info-panel">
                            <strong>Schedule guidelines</strong>
                            Choose a future date, set a valid start and end time, and specify the maximum number of students. Schedules for the same date must not overlap.
                        </div>

                        <form
                            method="POST"
                            action="availability.php<?= $editSchedule ? '?edit=' . (int) $editSchedule['id'] : '' ?>">

                            <?php if ($editSchedule): ?>
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="schedule_id" value="<?= (int) $editSchedule["id"] ?>">
                            <?php else: ?>
                                <input type="hidden" name="action" value="create">
                            <?php endif; ?>

                            <div class="row">

                                <div class="col-md-4 mb-3">
                                    <label for="available_date" class="form-label">
                                        Available Date
                                    </label>

                                    <input
                                        type="date"
                                        id="available_date"
                                        name="available_date"
                                        class="form-control"
                                        min="<?= $today ?>"
                                        value="<?= htmlspecialchars($editSchedule["available_date"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                                        required>

                                    <small class="form-text">
                                        Select the date you are available.
                                    </small>
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="start_time" class="form-label">
                                        Start Time
                                    </label>

                                    <input
                                        type="time"
                                        id="start_time"
                                        name="start_time"
                                        class="form-control"
                                        value="<?= htmlspecialchars(isset($editSchedule["start_time"]) ? substr($editSchedule["start_time"], 0, 5) : "", ENT_QUOTES, "UTF-8") ?>"
                                        required>
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="end_time" class="form-label">
                                        End Time
                                    </label>

                                    <input
                                        type="time"
                                        id="end_time"
                                        name="end_time"
                                        class="form-control"
                                        value="<?= htmlspecialchars(isset($editSchedule["end_time"]) ? substr($editSchedule["end_time"], 0, 5) : "", ENT_QUOTES, "UTF-8") ?>"
                                        required>
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="capacity" class="form-label">
                                        Maximum Students
                                    </label>

                                    <input
                                        type="number"
                                        id="capacity"
                                        name="capacity"
                                        class="form-control"
                                        min="1"
                                        max="100"
                                        value="<?= (int) ($editSchedule["capacity"] ?? 5) ?>"
                                        required>

                                    <small class="form-text">
                                        Set the maximum number of students for this slot (1–100).
                                    </small>
                                </div>

                            </div>

                            <div class="d-flex flex-wrap gap-2">

                                <button type="submit" class="btn btn-primary">
                                    <?= $editSchedule ? "↻ Update Schedule" : "+ Save Schedule" ?>
                                </button>

                                <?php if ($editSchedule): ?>
                                    <a href="availability.php" class="btn btn-outline-secondary">
                                        Cancel Edit
                                    </a>
                                <?php endif; ?>

                            </div>
                        </form>

                    </div>
                </div>

                <!-- MY SCHEDULES -->
                <div class="content-card">

                    <div class="card-heading">
                        <h5>My Availability Schedules</h5>

                        <span class="text-muted small">
                            <?= $totalSchedules ?>
                            schedule<?= $totalSchedules === 1 ? '' : 's' ?>
                        </span>
                    </div>

                    <div class="card-body-custom">

                        <div class="info-panel">
                            <strong>Your published schedules</strong>
                            Review your consultation dates, time slots, student capacity, and current status. A schedule with a confirmed booking cannot be edited.
                        </div>

                        <div class="table-responsive">

                            <table class="table table-bordered align-middle">

                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Start Time</th>
                                        <th>End Time</th>
                                        <th>Capacity</th>
                                        <th>Confirmed</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>

                                <tbody>

                                <?php if ($schedules): ?>

                                    <?php foreach ($schedules as $schedule): ?>

                                        <tr>

                                            <td>
                                                <span class="schedule-date">
                                                    <?= date("M d, Y", strtotime($schedule["available_date"])) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <?= date("h:i A", strtotime($schedule["start_time"])) ?>
                                            </td>

                                            <td>
                                                <?= date("h:i A", strtotime($schedule["end_time"])) ?>
                                            </td>

                                            <td>
                                                <?= (int) $schedule["capacity"] ?> students
                                            </td>

                                            <td>
                                                <span class="badge text-bg-info status-badge">
                                                    <?= (int) $schedule["confirmed_count"] ?>
                                                </span>
                                            </td>

                                            <td>
                                                <span class="badge <?= $schedule["status"] === "available" ? "text-bg-success" : "text-bg-secondary" ?> status-badge">
                                                    <?= htmlspecialchars(ucfirst($schedule["status"]), ENT_QUOTES, "UTF-8") ?>
                                                </span>
                                            </td>

                                            <td>

                                                <?php if ($schedule["status"] === "available" && (int) $schedule["confirmed_count"] === 0): ?>

                                                    <a
                                                        href="availability.php?edit=<?= (int) $schedule["id"] ?>"
                                                        class="btn btn-sm btn-outline-primary">
                                                        Edit
                                                    </a>

                                                <?php elseif ((int) $schedule["confirmed_count"] > 0): ?>

                                                    <span class="text-muted small">
                                                        Confirmed booking
                                                    </span>

                                                <?php else: ?>

                                                    <span class="text-muted small">
                                                        Unavailable
                                                    </span>

                                                <?php endif; ?>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <tr>
                                        <td colspan="7" class="empty-state">
                                            <div class="empty-icon">📅</div>
                                            <h6>No Availability Schedules Yet</h6>
                                            <p>
                                                Create your first consultation schedule using the form above.
                                            </p>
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
