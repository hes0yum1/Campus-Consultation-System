
<?php
session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "instructor") {
    header("Location: ../login.php");
    exit;
}

require_once "../config/database.php";

$instructorId = (int) $_SESSION["user_id"];
$error = "";
$success = "";

// Handle queue actions
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";
    $appointmentId = filter_var(
        $_POST["appointment_id"] ?? "",
        FILTER_VALIDATE_INT
    );

    if (!$appointmentId) {
        $error = "Invalid appointment.";
    } else {
        try {
            if ($action === "add") {
                $conn->beginTransaction();

                // Verify approved appointment ownership
                $check = $conn->prepare(
                    "SELECT ap.id, a.available_date
                     FROM appointments ap
                     INNER JOIN availability a
                        ON ap.availability_id = a.id
                     WHERE ap.id = ?
                       AND ap.instructor_id = ?
                       AND ap.status = 'approved'
                     FOR UPDATE"
                );

                $check->execute([$appointmentId, $instructorId]);
                $appointment = $check->fetch(PDO::FETCH_ASSOC);

                if (!$appointment) {
                    throw new Exception(
                        "Only your approved appointments can be added to the queue."
                    );
                }

                // Prevent duplicate queue entries
                $duplicate = $conn->prepare(
                    "SELECT id
                     FROM consultation_queue
                     WHERE appointment_id = ?"
                );

                $duplicate->execute([$appointmentId]);

                if ($duplicate->fetch()) {
                    throw new Exception(
                        "This appointment is already in the queue."
                    );
                }

                // Get next queue number for instructor and date
                $max = $conn->prepare(
                    "SELECT COALESCE(MAX(q.queue_number), 0)
                     FROM consultation_queue q
                     INNER JOIN appointments ap
                        ON q.appointment_id = ap.id
                     INNER JOIN availability a
                        ON ap.availability_id = a.id
                     WHERE a.instructor_id = ?
                       AND a.available_date = ?"
                );

                $max->execute([
                    $instructorId,
                    $appointment["available_date"]
                ]);

                $nextNumber = (int) $max->fetchColumn() + 1;

                // Create queue entry
                $insert = $conn->prepare(
                    "INSERT INTO consultation_queue
                     (appointment_id, queue_number, status, attendance, outcome_note)
                     VALUES (?, ?, 'waiting', 'not_recorded', NULL)"
                );

                $insert->execute([
                    $appointmentId,
                    $nextNumber
                ]);

                $queueId = (int) $conn->lastInsertId();

                // Record initial queue status
                $historyInsert = $conn->prepare(
                    "INSERT INTO consultation_queue_status_history
                     (queue_id, old_status, new_status, changed_by)
                     VALUES (?, NULL, 'waiting', ?)"
                );

                $historyInsert->execute([
                    $queueId,
                    $instructorId
                ]);

                $conn->commit();

                $success = "Student successfully added to queue. Queue number: "
                    . $nextNumber;

            } elseif ($action === "update") {
                $conn->beginTransaction();

                $newStatus = $_POST["new_status"] ?? "";
                $attendance = $_POST["attendance"] ?? "not_recorded";
                $outcomeNote = trim($_POST["outcome_note"] ?? "");

                $allowedStatuses = [
                    "waiting",
                    "in_consultation",
                    "completed",
                    "cancelled"
                ];

                $allowedAttendance = [
                    "not_recorded",
                    "present",
                    "absent"
                ];

                if (!in_array($newStatus, $allowedStatuses, true)) {
                    throw new Exception("Invalid queue status.");
                }

                if (!in_array($attendance, $allowedAttendance, true)) {
                    throw new Exception("Invalid attendance value.");
                }

                // Outcome note only allowed for completed consultations
                if ($outcomeNote !== "" && $newStatus !== "completed") {
                    throw new Exception(
                        "An outcome note can only be recorded when the consultation is marked Completed."
                    );
                }

                // Completion requires attendance and outcome note
                if ($newStatus === "completed") {
                    if (!in_array($attendance, ["present", "absent"], true)) {
                        throw new Exception(
                            "Please record the student's attendance before completing the consultation."
                        );
                    }

                    if ($outcomeNote === "") {
                        throw new Exception(
                            "Please enter the consultation outcome before marking it as completed."
                        );
                    }
                }

                // Verify ownership and current queue record
                $check = $conn->prepare(
                    "SELECT q.id, q.status
                     FROM consultation_queue q
                     INNER JOIN appointments ap
                        ON q.appointment_id = ap.id
                     WHERE q.appointment_id = ?
                       AND ap.instructor_id = ?
                     LIMIT 1"
                );

                $check->execute([$appointmentId, $instructorId]);
                $queueEntry = $check->fetch(PDO::FETCH_ASSOC);

                if (!$queueEntry) {
                    throw new Exception("Queue entry not found.");
                }

                if (in_array($queueEntry["status"], ["completed", "cancelled"], true)) {
                    throw new Exception(
                        "Completed or cancelled queue entries can no longer be changed."
                    );
                }

                // Update queue information
                $update = $conn->prepare(
                    "UPDATE consultation_queue q
                     INNER JOIN appointments ap
                        ON q.appointment_id = ap.id
                     SET
                        q.status = ?,
                        q.attendance = ?,
                        q.outcome_note = ?
                     WHERE q.appointment_id = ?
                       AND ap.instructor_id = ?
                       AND q.status NOT IN ('completed', 'cancelled')"
                );

                $update->execute([
                    $newStatus,
                    $attendance,
                    $outcomeNote !== "" ? $outcomeNote : null,
                    $appointmentId,
                    $instructorId
                ]);

                // Record status changes
                if ($update->rowCount() > 0 && $queueEntry["status"] !== $newStatus) {
                    $historyInsert = $conn->prepare(
                        "INSERT INTO consultation_queue_status_history
                         (queue_id, old_status, new_status, changed_by)
                         VALUES (?, ?, ?, ?)"
                    );

                    $historyInsert->execute([
                        (int) $queueEntry["id"],
                        $queueEntry["status"],
                        $newStatus,
                        $instructorId
                    ]);
                }

                $conn->commit();
                $success = "Queue information updated successfully.";

            } else {
                throw new Exception("Invalid action.");
            }

        } catch (Exception $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $error = $e->getMessage();
        }
    }
}

// Retrieve approved appointments and queue information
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
            q.outcome_note
        FROM appointments ap
        INNER JOIN users u
            ON ap.student_id = u.id
        INNER JOIN availability a
            ON ap.availability_id = a.id
        LEFT JOIN consultation_queue q
            ON ap.id = q.appointment_id
        WHERE ap.instructor_id = ?
          AND ap.status = 'approved'
        ORDER BY a.available_date ASC,
                 q.queue_number ASC,
                 a.start_time ASC";

$stmt = $conn->prepare($sql);
$stmt->execute([$instructorId]);
$appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Summary counts
$totalAppointments = count($appointments);
$waitingCount = 0;
$consultationCount = 0;
$completedCount = 0;
$notInQueueCount = 0;

foreach ($appointments as $appointment) {
    $status = $appointment["queue_status"];

    if ($status === null) {
        $notInQueueCount++;
    } elseif ($status === "waiting") {
        $waitingCount++;
    } elseif ($status === "in_consultation") {
        $consultationCount++;
    } elseif ($status === "completed") {
        $completedCount++;
    }
}

$statusClasses = [
    "waiting" => "status-waiting",
    "in_consultation" => "status-consultation",
    "completed" => "status-completed",
    "cancelled" => "status-cancelled"
];
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Queue Management | Campus Consultation</title>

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

        .page-title {
            color: var(--text-main) !important;
            font-size: 1.75rem;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .page-subtitle {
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
            color: var(--text-main);
            font-size: 27px;
            font-weight: 800;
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

        .icon-purple {
            background: #ede9fe;
            color: #7c3aed;
        }

        .icon-green {
            background: #d1fae5;
            color: #047857;
        }

        .icon-gray {
            background: #e2e8f0;
            color: #475569;
        }

        /* MAIN CARD */
        .queue-card {
            background: var(--card-bg) !important;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 3px 10px rgba(15,23,42,.04);
        }

        .queue-card .card-header {
            background: var(--card-bg) !important;
            border-bottom: 1px solid var(--border-color);
            padding: 18px 20px;
        }

        .queue-card .card-body {
            padding: 20px;
        }

        .card-heading {
            color: var(--text-main) !important;
            font-weight: 700;
            font-size: 1.05rem;
            margin-bottom: 0;
        }

        .card-subheading {
            color: var(--text-muted) !important;
            font-size: 13px;
            margin: 7px 0 0;
            line-height: 1.5;
        }

        .queue-info {
            background: var(--card-inner);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 13px 15px;
            margin-bottom: 18px;
        }

        .queue-info strong {
            display: block;
            color: var(--text-main);
            font-size: 13px;
            margin-bottom: 4px;
        }

        .queue-info p {
            color: var(--text-muted);
            font-size: 13px;
            margin: 0;
            line-height: 1.5;
        }

        /* TABLE */
        .table-responsive {
            border-radius: 8px;
        }

        .queue-table {
            min-width: 1050px;
            margin-bottom: 0;
            color: var(--text-main) !important;
            border-color: var(--border-color) !important;
            vertical-align: middle;
        }

        .queue-table thead th {
            background: var(--card-inner) !important;
            color: var(--text-muted) !important;
            border-color: var(--border-color) !important;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .5px;
            padding: 14px 12px;
            white-space: nowrap;
        }

        .queue-table tbody td {
            background: var(--card-bg) !important;
            color: var(--text-main) !important;
            border-color: var(--border-color) !important;
            font-size: 13px;
            padding: 14px 12px;
            vertical-align: middle;
        }

        .queue-table tbody tr:hover td {
            background: var(--card-inner) !important;
        }

        .student-name {
            font-weight: 700;
            color: var(--text-main) !important;
        }

        .queue-number {
            color: #2563eb;
            font-size: 14px;
            font-weight: 800;
            white-space: nowrap;
        }

        /* STATUS BADGES */
        .queue-badge {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .status-waiting {
            background: #fef3c7;
            color: #92400e;
        }

        .status-consultation {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .status-completed {
            background: #d1fae5;
            color: #065f46;
        }

        .status-cancelled {
            background: #e2e8f0;
            color: #475569;
        }

        /* ACTION FORM */
        .form-control,
        .form-select {
            background-color: var(--card-bg) !important;
            color: var(--text-main) !important;
            border: 1px solid var(--border-color) !important;
            font-size: .8rem;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #3b82f6 !important;
            box-shadow: 0 0 0 .15rem rgba(59,130,246,.2) !important;
        }

        .form-select option {
            background: var(--card-bg);
            color: var(--text-main);
        }

        .action-form {
            min-width: 190px;
        }

        .action-form .form-select,
        .action-form .form-control {
            margin-bottom: 6px;
        }

        .action-form textarea {
            min-height: 55px;
            resize: vertical;
        }

        .action-form .btn {
            font-size: 12px;
            font-weight: 600;
            border-radius: 6px;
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

        .empty-state h5 {
            color: var(--text-main) !important;
            font-weight: 800;
        }

        .empty-state p {
            color: var(--text-muted) !important;
            font-size: 13px;
            margin-bottom: 0;
        }

        .custom-alert {
            border-radius: 8px;
            font-size: 13px;
            padding: 12px 15px;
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

        body.dark-mode .queue-card,
        body.dark-mode .queue-card .card-header {
            background: #1e293b !important;
            border-color: #334155 !important;
        }

        body.dark-mode .queue-table thead th {
            background: #172033 !important;
            color: #cbd5e1 !important;
            border-color: #334155 !important;
        }

        body.dark-mode .queue-table tbody td {
            background: #1e293b !important;
            color: #f1f5f9 !important;
            border-color: #334155 !important;
        }

        body.dark-mode .queue-table tbody tr:hover td {
            background: #273449 !important;
        }

        body.dark-mode .student-name,
        body.dark-mode .card-heading,
        body.dark-mode .queue-info strong,
        body.dark-mode .empty-state h5 {
            color: #f1f5f9 !important;
        }

        body.dark-mode .status-waiting {
            background: rgba(245,158,11,.18);
            color: #fcd34d;
        }

        body.dark-mode .status-consultation {
            background: rgba(59,130,246,.18);
            color: #93c5fd;
        }

        body.dark-mode .status-completed {
            background: rgba(16,185,129,.18);
            color: #6ee7b7;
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

        body.dark-mode .icon-purple {
            background: rgba(124,58,237,.2);
            color: #c4b5fd;
        }

        body.dark-mode .icon-green {
            background: rgba(16,185,129,.2);
            color: #6ee7b7;
        }

        body.dark-mode .icon-gray {
            background: rgba(148,163,184,.18);
            color: #cbd5e1;
        }

        @media (max-width: 768px) {
            .page-title {
                font-size: 1.4rem;
            }

            .queue-card .card-body {
                padding: 12px;
            }

            .queue-card .card-header {
                padding: 16px;
            }

            .summary-number {
                font-size: 23px;
            }

            .navbar-brand {
                font-size: 15px;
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

                <span>
                    <?= htmlspecialchars($_SESSION["full_name"] ?? "Instructor") ?>
                </span>

                <button
                    type="button"
                    id="themeToggle"
                    class="theme-toggle"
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
                        <a href="queue.php" class="nav-link active">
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

                <h1 class="page-title">
                    Queue Management
                </h1>

                <p class="page-subtitle">
                    Manage approved students waiting for consultation.
                </p>

            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <!-- SUMMARY CARDS -->
                <div class="row g-3 mb-4">

                    <div class="col-6 col-xl">
                        <div class="summary-card">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="summary-label">Approved Appointments</div>
                                    <div class="summary-number">
                                        <?= $totalAppointments ?>
                                    </div>
                                </div>
                                <div class="summary-icon icon-blue">📋</div>
                            </div>
                        </div>
                    </div>

                    <div class="col-6 col-xl">
                        <div class="summary-card">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="summary-label">Not in Queue</div>
                                    <div class="summary-number">
                                        <?= $notInQueueCount ?>
                                    </div>
                                </div>
                                <div class="summary-icon icon-gray">＋</div>
                            </div>
                        </div>
                    </div>

                    <div class="col-6 col-xl">
                        <div class="summary-card">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="summary-label">Waiting</div>
                                    <div class="summary-number">
                                        <?= $waitingCount ?>
                                    </div>
                                </div>
                                <div class="summary-icon icon-yellow">⏳</div>
                            </div>
                        </div>
                    </div>

                    <div class="col-6 col-xl">
                        <div class="summary-card">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="summary-label">In Consultation</div>
                                    <div class="summary-number">
                                        <?= $consultationCount ?>
                                    </div>
                                </div>
                                <div class="summary-icon icon-purple">👤</div>
                            </div>
                        </div>
                    </div>

                    <div class="col-6 col-xl">
                        <div class="summary-card">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="summary-label">Completed</div>
                                    <div class="summary-number">
                                        <?= $completedCount ?>
                                    </div>
                                </div>
                                <div class="summary-icon icon-green">✓</div>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- QUEUE TABLE -->
                <div class="card queue-card">

                    <div class="card-header">

                        <h3 class="card-heading">
                            Approved Appointments
                        </h3>

                        <p class="card-subheading">
                            Add approved students to the queue and update consultation records.
                        </p>

                    </div>

                    <div class="card-body">

                        <div class="queue-info">
                            <strong>Queue Management Information</strong>
                            <p>
                                Update the student's queue status, record attendance,
                                and enter the consultation outcome when the consultation is completed.
                            </p>
                        </div>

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

                            <table class="table table-bordered queue-table">

                                <thead>
                                    <tr>
                                        <th>Queue No.</th>
                                        <th>Student</th>
                                        <th>Date</th>
                                        <th>Time</th>
                                        <th>Purpose</th>
                                        <th>Status</th>
                                        <th>Attendance</th>
                                        <th>Outcome Note</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php if ($appointments): ?>

                                        <?php foreach ($appointments as $appointment): ?>

                                            <?php
                                            $status = $appointment["queue_status"];

                                            $statusClass = $statusClasses[$status]
                                                ?? "status-cancelled";

                                            $isFinal = in_array(
                                                $status,
                                                ["completed", "cancelled"],
                                                true
                                            );
                                            ?>

                                            <tr>

                                                <!-- QUEUE NUMBER -->
                                                <td>
                                                    <?php if ($appointment["queue_number"] !== null): ?>

                                                        <span class="queue-number">
                                                            #<?= (int) $appointment["queue_number"] ?>
                                                        </span>

                                                    <?php else: ?>

                                                        <span class="text-secondary">
                                                            Not assigned
                                                        </span>

                                                    <?php endif; ?>
                                                </td>

                                                <!-- STUDENT -->
                                                <td>
                                                    <span class="student-name">
                                                        <?= htmlspecialchars($appointment["student_name"]) ?>
                                                    </span>
                                                </td>

                                                <!-- DATE -->
                                                <td>
                                                    <?= date(
                                                        "M d, Y",
                                                        strtotime($appointment["available_date"])
                                                    ) ?>
                                                </td>

                                                <!-- TIME -->
                                                <td>
                                                    <?= date(
                                                        "h:i A",
                                                        strtotime($appointment["start_time"])
                                                    ) ?>
                                                    -
                                                    <?= date(
                                                        "h:i A",
                                                        strtotime($appointment["end_time"])
                                                    ) ?>
                                                </td>

                                                <!-- PURPOSE -->
                                                <td>
                                                    <?= htmlspecialchars($appointment["purpose"]) ?>
                                                </td>

                                                <!-- STATUS -->
                                                <td>
                                                    <?php if ($status): ?>

                                                        <span class="queue-badge <?= $statusClass ?>">
                                                            <?= htmlspecialchars(
                                                                ucwords(str_replace("_", " ", $status))
                                                            ) ?>
                                                        </span>

                                                    <?php else: ?>

                                                        <span class="queue-badge status-cancelled">
                                                            Not in Queue
                                                        </span>

                                                    <?php endif; ?>
                                                </td>

                                                <!-- ATTENDANCE -->
                                                <td>
                                                    <?php if ($appointment["attendance"]): ?>

                                                        <?= htmlspecialchars(
                                                            ucwords(str_replace(
                                                                "_",
                                                                " ",
                                                                $appointment["attendance"]
                                                            ))
                                                        ) ?>

                                                    <?php else: ?>

                                                        <span class="text-secondary">
                                                            Not recorded
                                                        </span>

                                                    <?php endif; ?>
                                                </td>

                                                <!-- OUTCOME NOTE -->
                                                <td>
                                                    <?php if (!empty($appointment["outcome_note"])): ?>

                                                        <?= nl2br(htmlspecialchars($appointment["outcome_note"])) ?>

                                                    <?php else: ?>

                                                        <span class="text-secondary">
                                                            No outcome recorded
                                                        </span>

                                                    <?php endif; ?>
                                                </td>

                                                <!-- ACTION -->
                                                <td>

                                                    <?php if (!$status): ?>

                                                        <form
                                                            method="POST"
                                                            onsubmit="return confirm('Add this student to the queue?');">

                                                            <input
                                                                type="hidden"
                                                                name="appointment_id"
                                                                value="<?= (int) $appointment["appointment_id"] ?>">

                                                            <input
                                                                type="hidden"
                                                                name="action"
                                                                value="add">

                                                            <button
                                                                type="submit"
                                                                class="btn btn-primary btn-sm">
                                                                Add to Queue
                                                            </button>

                                                        </form>

                                                    <?php elseif (!$isFinal): ?>

                                                        <form
                                                            method="POST"
                                                            class="action-form"
                                                            onsubmit="return confirm('Save these queue updates?');">

                                                            <input
                                                                type="hidden"
                                                                name="appointment_id"
                                                                value="<?= (int) $appointment["appointment_id"] ?>">

                                                            <input
                                                                type="hidden"
                                                                name="action"
                                                                value="update">

                                                            <label class="form-label small">
                                                                Queue Status
                                                            </label>

                                                            <select
                                                                name="new_status"
                                                                class="form-select form-select-sm"
                                                                required>

                                                                <option
                                                                    value="waiting"
                                                                    <?= $status === "waiting" ? "selected" : "" ?>>
                                                                    Waiting
                                                                </option>

                                                                <option
                                                                    value="in_consultation"
                                                                    <?= $status === "in_consultation" ? "selected" : "" ?>>
                                                                    In Consultation
                                                                </option>

                                                                <option value="completed">
                                                                    Completed
                                                                </option>

                                                                <option value="cancelled">
                                                                    Cancelled
                                                                </option>

                                                            </select>

                                                            <label class="form-label small">
                                                                Attendance
                                                            </label>

                                                            <select
                                                                name="attendance"
                                                                class="form-select form-select-sm"
                                                                required>

                                                                <option
                                                                    value="not_recorded"
                                                                    <?= ($appointment["attendance"] ?? "not_recorded") === "not_recorded" ? "selected" : "" ?>>
                                                                    Not Recorded
                                                                </option>

                                                                <option
                                                                    value="present"
                                                                    <?= ($appointment["attendance"] ?? "") === "present" ? "selected" : "" ?>>
                                                                    Present
                                                                </option>

                                                                <option
                                                                    value="absent"
                                                                    <?= ($appointment["attendance"] ?? "") === "absent" ? "selected" : "" ?>>
                                                                    Absent
                                                                </option>

                                                            </select>

                                                            <label class="form-label small">
                                                                Outcome Note
                                                            </label>

                                                            <textarea
                                                                name="outcome_note"
                                                                class="form-control form-control-sm"
                                                                placeholder="Enter consultation outcome..."><?= htmlspecialchars($appointment["outcome_note"] ?? "") ?></textarea>

                                                            <button
                                                                type="submit"
                                                                class="btn btn-success btn-sm w-100 mt-2">
                                                                Save Update
                                                            </button>

                                                        </form>

                                                    <?php else: ?>

                                                        <span class="text-secondary small">
                                                            Finalized
                                                        </span>

                                                    <?php endif; ?>

                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    <?php else: ?>

                                        <tr>
                                            <td colspan="9">

                                                <div class="empty-state">

                                                    <span class="empty-state-icon">📋</span>

                                                    <h5>
                                                        No Approved Appointments
                                                    </h5>

                                                    <p>
                                                        Approved student appointments will appear here.
                                                    </p>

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
    // Shared light and dark theme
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
