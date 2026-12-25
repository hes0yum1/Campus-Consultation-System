
<?php
session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once "../config/database.php";

$error = "";
$success = "";

// Load system settings
function getSystemSettings($conn) {
    $stmt = $conn->prepare(
        "SELECT * FROM system_settings WHERE id = 1 LIMIT 1"
    );
    $stmt->execute();

    $settings = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$settings) {
        throw new Exception(
            "System settings were not found. Please execute the settings SQL first."
        );
    }

    return $settings;
}

try {
    $settings = getSystemSettings($conn);
} catch (Exception $e) {
    die(htmlspecialchars($e->getMessage(), ENT_QUOTES, "UTF-8"));
}

// Save settings
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $startTime = trim($_POST["consultation_start_time"] ?? "");
    $endTime = trim($_POST["consultation_end_time"] ?? "");

    $maxBookings = filter_var(
        $_POST["max_active_bookings_per_student"] ?? "",
        FILTER_VALIDATE_INT
    );

    $cancellationLimit = filter_var(
        $_POST["cancellation_limit_hours"] ?? "",
        FILTER_VALIDATE_INT
    );

    $approvalRequired = isset($_POST["instructor_approval_required"]) ? 1 : 0;

    if (
        !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $startTime) ||
        !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $endTime)
    ) {
        $error = "Please enter valid consultation hours.";

    } elseif ($startTime >= $endTime) {
        $error = "Closing time must be later than opening time.";

    } elseif ($maxBookings === false || $maxBookings < 1 || $maxBookings > 20) {
        $error = "Maximum active bookings must be between 1 and 20.";

    } elseif (
        $cancellationLimit === false ||
        $cancellationLimit < 0 ||
        $cancellationLimit > 168
    ) {
        $error = "Cancellation limit must be between 0 and 168 hours.";

    } else {

        try {
            $update = $conn->prepare(
                "UPDATE system_settings
                 SET consultation_start_time = ?,
                     consultation_end_time = ?,
                     max_active_bookings_per_student = ?,
                     cancellation_limit_hours = ?,
                     instructor_approval_required = ?,
                     updated_by = ?
                 WHERE id = 1"
            );

            $update->execute([
                $startTime . ":00",
                $endTime . ":00",
                $maxBookings,
                $cancellationLimit,
                $approvalRequired,
                $_SESSION["user_id"]
            ]);

            $success = "System settings updated successfully!";
            $settings = getSystemSettings($conn);

        } catch (PDOException $e) {
            $error = "Unable to save settings. Please try again.";
        }
    }
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$adminName = h($_SESSION["full_name"] ?? "Administrator");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>System Settings | Campus Consultation</title>

    <link rel="stylesheet" href="../../dist/css/adminlte.min.css">

    <style>
        body {
            background: #111827 !important;
            color: #f1f5f9;
        }

        .app-header,
        .app-footer {
            background: #1f2937 !important;
            color: #f1f5f9 !important;
            border-color: #374151 !important;
        }

        .app-sidebar {
            background: #111827 !important;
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

        .nav-link {
            color: #cbd5e1 !important;
            border-radius: 7px;
            margin: 3px 8px;
        }

        .nav-link:hover,
        .nav-link.active {
            background: #2563eb !important;
            color: #fff !important;
        }

        .content-card {
            background: #1f2937;
            border: 1px solid #374151;
            border-radius: 10px;
            color: #f1f5f9;
            overflow: hidden;
        }

        .content-card .card-header {
            background: #1f2937;
            border-bottom: 1px solid #374151;
            padding: 16px 20px;
        }

        .content-card .card-body {
            padding: 22px;
        }

        .form-control,
        .form-select {
            background: #111827 !important;
            border: 1px solid #475569 !important;
            color: #f1f5f9 !important;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #3b82f6 !important;
            box-shadow: 0 0 0 .15rem rgba(59,130,246,.2) !important;
        }

        .form-label {
            color: #e5e7eb;
            font-weight: 600;
        }

        .setting-description {
            color: #9ca3af;
            font-size: .85rem;
            margin-top: 5px;
        }

        .setting-section {
            padding: 17px 0;
            border-bottom: 1px solid #374151;
        }

        .setting-section:last-child {
            border-bottom: 0;
        }

        .page-title {
            color: #f8fafc;
            font-weight: 800;
        }

        .form-check-input {
            background-color: #111827;
            border-color: #64748b;
        }

        .form-check-input:checked {
            background-color: #2563eb;
            border-color: #2563eb;
        }

        .form-check-label {
            color: #f1f5f9;
            font-weight: 600;
        }
        /* ===== SYSTEM SETTINGS UI POLISH ===== */

.app-content-header {
    padding: 22px 0 12px;
}

.page-title {
    font-size: 1.65rem;
    letter-spacing: -.4px;
    margin-bottom: 6px;
}

.app-content-header p {
    color: #94a3b8 !important;
    margin-bottom: 0;
}

.content-card {
    border-radius: 14px;
    border: 1px solid #374151;
    box-shadow: 0 8px 24px rgba(0, 0, 0, .14);
}

.content-card .card-header {
    padding: 20px 24px;
}

.content-card .card-header h5 {
    font-size: 1.05rem;
    letter-spacing: .2px;
}

.content-card .card-body {
    padding: 26px;
}

.setting-section {
    padding: 22px 0;
    border-bottom: 1px solid rgba(148, 163, 184, .18);
}

.setting-section h6 {
    font-size: 1rem;
    color: #f8fafc;
    margin-bottom: 18px !important;
}

.form-label {
    font-size: .9rem;
    margin-bottom: 8px;
}

.form-control {
    min-height: 43px;
    border-radius: 8px;
    padding: 9px 12px;
}

.setting-description {
    line-height: 1.55;
    font-size: .82rem;
    color: #94a3b8;
}

.form-check.form-switch {
    display: flex;
    align-items: center;
    gap: 10px;
    padding-left: 2.8em;
    min-height: 28px;
}

.form-check-input {
    cursor: pointer;
    width: 2.3em !important;
    height: 1.2em;
}

.form-check-label {
    cursor: pointer;
    font-size: .9rem;
}

.alert {
    border-radius: 9px;
    padding: 13px 16px;
}

.btn {
    border-radius: 8px;
    padding: 9px 17px;
    font-weight: 600;
    transition: all .2s ease;
}

.btn-primary {
    background: #2563eb;
    border-color: #2563eb;
}

.btn-primary:hover {
    background: #1d4ed8;
    border-color: #1d4ed8;
    transform: translateY(-1px);
}

.btn-secondary:hover {
    transform: translateY(-1px);
}

.app-footer {
    padding: 14px 20px;
    font-size: .85rem;
}

/* Responsive */
@media (max-width: 768px) {
    .content-card .card-body {
        padding: 18px;
    }

    .content-card .card-header {
        padding: 16px 18px;
    }

    .page-title {
        font-size: 1.4rem;
    }

    .setting-section {
        padding: 18px 0;
    }

    .app-content-header {
        padding-top: 16px;
    }

    .setting-section .row > div {
        margin-bottom: 16px;
    }

    .mt-4.d-flex {
        flex-direction: column;
    }

    .mt-4.d-flex .btn {
        width: 100%;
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

    <!-- Header -->
    <nav class="app-header navbar navbar-expand">
        <div class="container-fluid">

            <span class="navbar-brand fw-bold text-white">
                Campus Consultation System
            </span>

            <div class="ms-auto text-white">
                <?= $adminName ?>
                <a href="../logout.php" class="btn btn-danger btn-sm ms-3">
                    Logout
                </a>
            </div>

        </div>
    </nav>

    <!-- Sidebar -->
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
                        <a href="queue.php" class="nav-link">
                            <p>Queue Management</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="reports.php" class="nav-link">
                            <p>Reports</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="settings.php" class="nav-link active">
                            <p>System Settings</p>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="app-main">

        <div class="app-content-header">
            <div class="container-fluid">

                <h3 class="page-title">System Settings</h3>

                <p class="text-secondary">
                    Configure campus consultation hours and booking rules.
                </p>

            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <div class="card content-card">

                    <div class="card-header">
                        <h5 class="mb-0 fw-bold">
                            Consultation Configuration
                        </h5>
                    </div>

                    <div class="card-body">

                        <?php if ($error !== ""): ?>
                            <div class="alert alert-danger">
                                <?= h($error) ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($success !== ""): ?>
                            <div class="alert alert-success">
                                <?= h($success) ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST">

                            <!-- Consultation Hours -->
                            <div class="setting-section">

                                <h6 class="fw-bold mb-3">
                                    Campus Consultation Hours
                                </h6>

                                <div class="row">

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">
                                            Opening Time
                                        </label>

                                        <input
                                            type="time"
                                            name="consultation_start_time"
                                            class="form-control"
                                            value="<?= h(substr($settings["consultation_start_time"], 0, 5)) ?>"
                                            required
                                        >

                                        <div class="setting-description">
                                            Earliest time students may book a consultation.
                                        </div>
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">
                                            Closing Time
                                        </label>

                                        <input
                                            type="time"
                                            name="consultation_end_time"
                                            class="form-control"
                                            value="<?= h(substr($settings["consultation_end_time"], 0, 5)) ?>"
                                            required
                                        >

                                        <div class="setting-description">
                                            Latest time a consultation may end.
                                        </div>
                                    </div>

                                </div>

                            </div>

                            <!-- Booking Limits -->
                            <div class="setting-section">

                                <h6 class="fw-bold mb-3">
                                    Student Booking Limits
                                </h6>

                                <div class="row">

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">
                                            Maximum Active Bookings per Student
                                        </label>

                                        <input
                                            type="number"
                                            name="max_active_bookings_per_student"
                                            class="form-control"
                                            min="1"
                                            max="20"
                                            value="<?= h($settings["max_active_bookings_per_student"]) ?>"
                                            required
                                        >

                                        <div class="setting-description">
                                            Maximum number of pending or approved appointments a student may have at one time.
                                        </div>
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">
                                            Cancellation Limit (Hours)
                                        </label>

                                        <input
                                            type="number"
                                            name="cancellation_limit_hours"
                                            class="form-control"
                                            min="0"
                                            max="168"
                                            value="<?= h($settings["cancellation_limit_hours"]) ?>"
                                            required
                                        >

                                        <div class="setting-description">
                                            Students must cancel at least this many hours before the consultation. Zero means no advance-hour restriction.
                                        </div>
                                    </div>

                                </div>

                            </div>

                            <!-- Instructor Approval -->
                            <div class="setting-section">

                                <h6 class="fw-bold mb-3">
                                    Instructor Approval
                                </h6>

                                <div class="form-check form-switch">

                                    <input
                                        class="form-check-input"
                                        type="checkbox"
                                        role="switch"
                                        id="instructor_approval_required"
                                        name="instructor_approval_required"
                                        value="1"
                                        <?= (int)$settings["instructor_approval_required"] === 1 ? "checked" : "" ?>
                                    >

                                    <label
                                        class="form-check-label"
                                        for="instructor_approval_required"
                                    >
                                        Require instructor approval for booking requests
                                    </label>

                                </div>

                                <div class="setting-description">
                                    When enabled, booking requests remain pending until reviewed by the assigned instructor. When disabled, new booking requests can be automatically approved.
                                </div>

                            </div>

                            <div class="mt-4 d-flex gap-2">

                                <button type="submit" class="btn btn-primary">
                                    Save Settings
                                </button>

                                <a href="dashboard.php" class="btn btn-secondary">
                                    Back to Dashboard
                                </a>

                            </div>

                        </form>

                    </div>
                </div>

            </div>
        </div>

    </main>

    <!-- Footer -->
    <footer class="app-footer">
        <strong>Campus Consultation System</strong>
        <span class="float-end">© 2026</span>
    </footer>

</div>

<script src="../../dist/js/adminlte.min.js"></script>

</body>
</html>
