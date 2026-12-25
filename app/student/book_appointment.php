
<?php
session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "student") {
    header("Location: ../login.php");
    exit;
}

require_once "../config/database.php";

$error = "";
$success = "";
$settings = null;

$studentId = (int) $_SESSION["user_id"];

// Load system settings
try {
    $settingsStmt = $conn->prepare(
        "SELECT *
         FROM system_settings
         WHERE id = 1
         LIMIT 1"
    );
    $settingsStmt->execute();

    $settings = $settingsStmt->fetch(PDO::FETCH_ASSOC);

    if (!$settings) {
        throw new Exception("System settings are not configured. Please contact the administrator.");
    }

} catch (Exception $e) {
    die(htmlspecialchars($e->getMessage(), ENT_QUOTES, "UTF-8"));
}

// Process appointment booking
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $availabilityId = filter_var(
        $_POST["availability_id"] ?? "",
        FILTER_VALIDATE_INT
    );

    $purpose = trim($_POST["purpose"] ?? "");

    if (!$availabilityId || $purpose === "") {

        $error = "Please select a schedule and enter your consultation purpose.";

    } elseif (strlen($purpose) > 5000) {

        $error = "Consultation purpose is too long.";

    } else {

        try {
            $conn->beginTransaction();

            // Lock student account
            $studentLock = $conn->prepare(
                "SELECT id
                 FROM users
                 WHERE id = ?
                   AND role = 'student'
                   AND status = 'active'
                 FOR UPDATE"
            );

            $studentLock->execute([$studentId]);

            if (!$studentLock->fetch(PDO::FETCH_ASSOC)) {
                throw new Exception("Your student account is not active.");
            }

            // Lock selected availability
            $check = $conn->prepare(
                "SELECT *
                 FROM availability
                 WHERE id = ?
                   AND status = 'available'
                   AND available_date >= CURDATE()
                 FOR UPDATE"
            );

            $check->execute([$availabilityId]);
            $schedule = $check->fetch(PDO::FETCH_ASSOC);

            if (!$schedule) {
                throw new Exception("This schedule is no longer available.");
            }

            // Get latest system settings
            $settingCheck = $conn->prepare(
                "SELECT *
                 FROM system_settings
                 WHERE id = 1
                 LIMIT 1"
            );

            $settingCheck->execute();
            $currentSettings = $settingCheck->fetch(PDO::FETCH_ASSOC);

            if (!$currentSettings) {
                throw new Exception("System settings are not configured.");
            }

            // Validate consultation hours
            $openingTime = $currentSettings["consultation_start_time"];
            $closingTime = $currentSettings["consultation_end_time"];

            if (
                $schedule["start_time"] < $openingTime ||
                $schedule["end_time"] > $closingTime
            ) {
                throw new Exception(
                    "This schedule is outside the campus consultation hours (" .
                    date("h:i A", strtotime($openingTime)) .
                    " - " .
                    date("h:i A", strtotime($closingTime)) .
                    ")."
                );
            }

            // Check maximum active bookings per student
            $activeCount = $conn->prepare(
                "SELECT COUNT(*)
                 FROM appointments
                 WHERE student_id = ?
                   AND status IN ('pending', 'approved')"
            );

            $activeCount->execute([$studentId]);

            $currentBookings = (int) $activeCount->fetchColumn();

            $maximumBookings = (int)
                $currentSettings["max_active_bookings_per_student"];

            if ($currentBookings >= $maximumBookings) {
                throw new Exception(
                    "You have reached the maximum limit of " .
                    $maximumBookings .
                    " active bookings. Please complete or cancel an existing appointment first."
                );
            }

            // Check duplicate booking
            $duplicate = $conn->prepare(
                "SELECT COUNT(*)
                 FROM appointments
                 WHERE student_id = ?
                   AND availability_id = ?
                   AND status IN ('pending', 'approved')"
            );

            $duplicate->execute([$studentId, $availabilityId]);

            if ((int) $duplicate->fetchColumn() > 0) {
                throw new Exception("You already booked this schedule.");
            }

            // Check overlapping appointments by the same student
            $conflict = $conn->prepare(
                "SELECT COUNT(*)
                 FROM appointments ap
                 INNER JOIN availability a
                    ON ap.availability_id = a.id
                 WHERE ap.student_id = ?
                   AND ap.status IN ('pending', 'approved')
                   AND a.available_date = ?
                   AND a.start_time < ?
                   AND a.end_time > ?"
            );

            $conflict->execute([
                $studentId,
                $schedule["available_date"],
                $schedule["end_time"],
                $schedule["start_time"]
            ]);

            if ((int) $conflict->fetchColumn() > 0) {
                throw new Exception(
                    "You already have another appointment that overlaps this schedule."
                );
            }

            // Serialize bookings for the same instructor
            $instructorLock = $conn->prepare(
                "SELECT id FROM users WHERE id = ? AND role = 'instructor' FOR UPDATE"
            );
            $instructorLock->execute([$schedule["instructor_id"]]);

            // Check instructor overlapping appointment
            $instructorConflict = $conn->prepare(
                "SELECT COUNT(*)
                 FROM appointments ap
                 INNER JOIN availability a
                    ON ap.availability_id = a.id
                 WHERE ap.instructor_id = ?
                   AND ap.availability_id <> ?
                   AND ap.status IN ('pending', 'approved')
                   AND a.available_date = ?
                   AND a.start_time < ?
                   AND a.end_time > ?"
            );

            $instructorConflict->execute([
                $schedule["instructor_id"],
                $availabilityId,
                $schedule["available_date"],
                $schedule["end_time"],
                $schedule["start_time"]
            ]);

            if ((int) $instructorConflict->fetchColumn() > 0) {
                throw new Exception(
                    "This instructor already has an appointment during the selected time. Please choose another schedule."
                );
            }

            // Check schedule capacity
            $count = $conn->prepare(
                "SELECT COUNT(*)
                 FROM appointments
                 WHERE availability_id = ?
                   AND status IN ('pending', 'approved')"
            );

            $count->execute([$availabilityId]);

            $booked = (int) $count->fetchColumn();

            if ($booked >= (int) $schedule["capacity"]) {
                throw new Exception("This schedule is already full.");
            }

            // Determine appointment status
            $approvalRequired = (int)
                $currentSettings["instructor_approval_required"];

            $appointmentStatus = $approvalRequired === 1
                ? "pending"
                : "approved";

            // Insert appointment
            $insert = $conn->prepare(
                "INSERT INTO appointments
                 (student_id, instructor_id, availability_id, purpose, status)
                 VALUES (?, ?, ?, ?, ?)"
            );

            $insert->execute([
                $studentId,
                $schedule["instructor_id"],
                $availabilityId,
                $purpose,
                $appointmentStatus
            ]);

            $conn->commit();

            if ($appointmentStatus === "approved") {
                $success = "Your consultation appointment has been automatically approved!";
            } else {
                $success = "Appointment request submitted successfully! Please wait for instructor approval.";
            }

        } catch (Exception $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $error = $e->getMessage();
        }
    }
}

// Get available schedules that follow configured consultation hours
$sql = "
    SELECT
        a.id,
        a.available_date,
        a.start_time,
        a.end_time,
        a.capacity,
        u.full_name AS instructor_name,

        (
            SELECT COUNT(*)
            FROM appointments ap
            WHERE ap.availability_id = a.id
              AND ap.status IN ('pending', 'approved')
        ) AS booked

    FROM availability a

    INNER JOIN users u
        ON a.instructor_id = u.id

    CROSS JOIN system_settings ss

    WHERE a.status = 'available'
      AND a.available_date >= CURDATE()
      AND a.start_time >= ss.consultation_start_time
      AND a.end_time <= ss.consultation_end_time

      AND a.capacity > (
          SELECT COUNT(*)
          FROM appointments ap
          WHERE ap.availability_id = a.id
            AND ap.status IN ('pending', 'approved')
      )

    ORDER BY a.available_date ASC, a.start_time ASC
";

$stmt = $conn->query($sql);
$schedules = $stmt->fetchAll(PDO::FETCH_ASSOC);

function h($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Book Consultation | Campus Consultation</title>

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
        .app-content-header h3 {
            color: var(--portal-text) !important;
            font-size: 1.5rem;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .page-description {
            color: var(--portal-muted) !important;
            font-size: .9rem;
            margin-bottom: 0;
        }

        /* MAIN CARD */
        .content-card {
            background: var(--portal-card) !important;
            color: var(--portal-text) !important;
            border: 1px solid var(--portal-border) !important;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 3px 12px rgba(0,0,0,.08);
        }

        .content-card .card-header {
            background: var(--portal-card) !important;
            color: var(--portal-text) !important;
            border-bottom: 1px solid var(--portal-border) !important;
            padding: 17px 20px;
        }

        .content-card .card-title {
            color: var(--portal-text) !important;
            font-size: 1rem;
            font-weight: 800;
            margin: 0;
        }

        .content-card .card-body {
            padding: 22px;
        }

        /* BOOKING HERO */
        .booking-hero {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-bottom: 22px;
        }

        .booking-hero-icon {
            width: 48px;
            height: 48px;
            min-width: 48px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            background: rgba(37,99,235,.16);
            color: #60a5fa;
        }

        /* Emoji does not require an icon library */
        .booking-emoji {
            font-size: 25px;
            line-height: 1;
        }

        .booking-hero h4 {
            color: var(--portal-text);
            font-size: 1.05rem;
            font-weight: 800;
            margin: 0 0 4px;
        }

        .booking-hero p {
            color: var(--portal-muted);
            font-size: .84rem;
            margin: 0;
        }

        /* BOOKING INFORMATION */
        .booking-info {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 20px;
        }

        .booking-rule {
            background: var(--portal-soft);
            border: 1px solid var(--portal-border);
            border-radius: 10px;
            padding: 15px;
            min-width: 0;
        }

        .booking-rule-label {
            color: var(--portal-muted);
            font-size: .76rem;
            font-weight: 600;
            margin-bottom: 7px;
        }

        .booking-rule-value {
            color: var(--portal-text);
            font-size: .93rem;
            font-weight: 800;
        }

        /* FORM SECTION */
        .booking-form-section {
            padding-top: 21px;
            border-top: 1px solid var(--portal-border);
        }

        .booking-form-section h5 {
            color: var(--portal-text);
            font-size: .98rem;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .booking-form-description {
            color: var(--portal-muted);
            font-size: .83rem;
            margin-bottom: 20px;
        }

        .form-label {
            color: var(--portal-text) !important;
            font-size: .85rem;
            font-weight: 700;
        }

        .form-control,
        .form-select,
        .schedule-select {
            background-color: #111827 !important;
            color: var(--portal-text) !important;
            border: 1px solid var(--portal-border) !important;
            border-radius: 8px;
            min-height: 45px;
            font-size: .88rem;
        }

        .form-control::placeholder {
            color: #9ca3af !important;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #3b82f6 !important;
            box-shadow: 0 0 0 .15rem rgba(59,130,246,.2) !important;
        }

        .form-select option {
            background: #1f2937;
            color: #f1f5f9;
        }

        textarea.form-control {
            min-height: 125px;
            resize: vertical;
        }

        .form-hint {
            color: var(--portal-muted);
            font-size: .76rem;
            margin-top: 7px;
        }

        /* SUBMIT BUTTON */
        .submit-btn {
            min-height: 45px;
            padding: 10px 22px;
            border-radius: 8px;
            font-weight: 700;
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .submit-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 5px 14px rgba(37,99,235,.2);
        }

        /* ALERTS */
        .alert {
            border-radius: 8px;
            font-size: .85rem;
        }

        /* EMPTY STATE */
        .empty-schedules {
            text-align: center;
            padding: 38px 15px;
            border: 1px dashed var(--portal-border);
            border-radius: 10px;
            background: rgba(255,255,255,.02);
        }

        .empty-icon {
            font-size: 2.2rem;
            margin-bottom: 12px;
        }

        .empty-schedules h5 {
            color: var(--portal-text);
            font-weight: 800;
        }

        .empty-schedules p {
            color: var(--portal-muted);
            font-size: .84rem;
            margin-bottom: 0;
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
        body.light-mode .app-footer {
            background: #fff !important;
        }

        body.light-mode .navbar-brand,
        body.light-mode .user-name,
        body.light-mode .app-content-header h3 {
            color: #1e293b !important;
        }

        body.light-mode .content-card,
        body.light-mode .content-card .card-header {
            background: #fff !important;
            color: #1e293b !important;
        }

        body.light-mode .content-card .card-title,
        body.light-mode .form-label,
        body.light-mode .booking-rule-value,
        body.light-mode .booking-hero h4,
        body.light-mode .booking-form-section h5 {
            color: #1e293b !important;
        }

        body.light-mode .booking-rule {
            background: #eff6ff !important;
            border-color: #bfdbfe !important;
        }

        body.light-mode .booking-rule-label {
            color: #475569 !important;
        }

        body.light-mode .form-control,
        body.light-mode .form-select,
        body.light-mode .schedule-select {
            background: #fff !important;
            color: #1e293b !important;
            border-color: #e2e8f0 !important;
        }

        body.light-mode .form-control::placeholder {
            color: #94a3b8 !important;
        }

        body.light-mode .form-select option {
            background: #fff;
            color: #1e293b;
        }

        body.light-mode .empty-schedules {
            background: #fff;
        }

        body.light-mode .empty-schedules h5 {
            color: #1e293b;
        }

        /* RESPONSIVE */
        @media (max-width: 768px) {
            .booking-info {
                grid-template-columns: 1fr;
            }

            .booking-hero {
                align-items: flex-start;
            }

            .content-card .card-body {
                padding: 15px;
            }

            .app-content-header h3 {
                font-size: 1.3rem;
            }

            .user-name {
                display: none;
            }

            .submit-btn {
                width: 100%;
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
                        <a href="book_appointment.php" class="nav-link active">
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

                <h3>Book Consultation</h3>

                <p class="page-description">
                    Select an available instructor schedule and submit your request.
                </p>

            </div>

        </div>

        <div class="app-content">

            <div class="container-fluid">

                <div class="card content-card">

                    <div class="card-header d-flex align-items-center justify-content-between">

                        <h3 class="card-title">
                            <span class="me-2">📅</span>
                            Book a Consultation
                        </h3>

                        <span class="badge bg-primary">
                            Student Portal
                        </span>

                    </div>

                    <div class="card-body">

                        <!-- BOOKING HERO -->
                        <div class="booking-hero">

                            <div class="booking-hero-icon">
                                <span class="booking-emoji">📅</span>
                            </div>

                            <div>
                                <h4>Schedule Your Consultation</h4>

                                <p>
                                    Choose an available instructor schedule and provide your consultation purpose.
                                </p>
                            </div>

                        </div>

                        <!-- BOOKING INFORMATION -->
                        <div class="booking-info">

                            <div class="booking-rule">

                                <div class="booking-rule-label">
                                    🕒 Consultation Hours
                                </div>

                                <div class="booking-rule-value">
                                    <?= date("h:i A", strtotime($settings["consultation_start_time"])) ?>
                                    -
                                    <?= date("h:i A", strtotime($settings["consultation_end_time"])) ?>
                                </div>

                            </div>

                            <div class="booking-rule">

                                <div class="booking-rule-label">
                                    📋 Maximum Active Bookings
                                </div>

                                <div class="booking-rule-value">
                                    <?= (int) $settings["max_active_bookings_per_student"] ?>
                                </div>

                            </div>

                            <div class="booking-rule">

                                <div class="booking-rule-label">
                                    👨‍🏫 Instructor Approval
                                </div>

                                <div class="booking-rule-value">
                                    <?= (int) $settings["instructor_approval_required"] === 1
                                        ? "Required"
                                        : "Automatic Approval" ?>
                                </div>

                            </div>

                        </div>

                        <!-- ERROR MESSAGE -->
                        <?php if ($error !== ""): ?>

                            <div class="alert alert-danger mt-3">
                                ⚠️ <?= h($error) ?>
                            </div>

                        <?php endif; ?>

                        <!-- SUCCESS MESSAGE -->
                        <?php if ($success !== ""): ?>

                            <div class="alert alert-success mt-3">
                                ✅ <?= h($success) ?>
                            </div>

                        <?php endif; ?>

                        <?php if ($schedules): ?>

                            <div class="booking-form-section">

                                <h5>Appointment Details</h5>

                                <p class="booking-form-description">
                                    Complete the form below to submit your consultation request.
                                </p>

                                <form method="POST">

                                    <div class="mb-4">

                                        <label class="form-label">
                                            👨‍🏫 Select Instructor Schedule
                                        </label>

                                        <select
                                            name="availability_id"
                                            class="form-select schedule-select"
                                            required
                                        >

                                            <option value="">
                                                Choose an available schedule
                                            </option>

                                            <?php foreach ($schedules as $schedule): ?>

                                                <option
                                                    value="<?= (int) $schedule["id"] ?>"
                                                    <?= isset($_POST["availability_id"]) &&
                                                        (int) $_POST["availability_id"] === (int) $schedule["id"]
                                                        ? "selected"
                                                        : "" ?>
                                                >

                                                    <?= h($schedule["instructor_name"]) ?>

                                                    |

                                                    <?= date(
                                                        "M d, Y",
                                                        strtotime($schedule["available_date"])
                                                    ) ?>

                                                    |

                                                    <?= date(
                                                        "h:i A",
                                                        strtotime($schedule["start_time"])
                                                    ) ?>

                                                    -

                                                    <?= date(
                                                        "h:i A",
                                                        strtotime($schedule["end_time"])
                                                    ) ?>

                                                    |

                                                    <?= (int) $schedule["capacity"] -
                                                        (int) $schedule["booked"] ?>
                                                    slots left

                                                </option>

                                            <?php endforeach; ?>

                                        </select>

                                        <div class="form-hint">
                                            Select a schedule published by an instructor. Only schedules with available capacity are displayed.
                                        </div>

                                    </div>

                                    <div class="mb-4">

                                        <label class="form-label">
                                            💬 Consultation Purpose
                                        </label>

                                        <textarea
                                            name="purpose"
                                            class="form-control"
                                            rows="5"
                                            maxlength="5000"
                                            placeholder="Briefly explain why you need a consultation..."
                                            required
                                        ><?= h($_POST["purpose"] ?? "") ?></textarea>

                                        <div class="form-hint">
                                            Maximum of 5,000 characters. Please provide a clear explanation of your concern.
                                        </div>

                                    </div>

                                    <button
                                        type="submit"
                                        class="btn btn-primary submit-btn"
                                    >
                                        📩 Submit Appointment Request
                                    </button>

                                </form>

                            </div>

                        <?php else: ?>

                            <div class="booking-form-section">

                                <div class="empty-schedules">

                                    <div class="empty-icon">
                                        📅
                                    </div>

                                    <h5>No Available Schedules</h5>

                                    <p>
                                        There are currently no available consultation schedules.
                                        Please check again later.
                                    </p>

                                </div>

                            </div>

                        <?php endif; ?>

                    </div>

                </div>

            </div>

        </div>

    </main>

    <!-- FOOTER -->
    <footer class="app-footer">

        <strong>Campus Consultation System</strong>

        <span class="float-end">
            © 2026
        </span>

    </footer>

</div>

<script src="../../dist/js/adminlte.min.js"></script>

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

</body>
</html>
