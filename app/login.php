
<?php
session_start();
require_once "config/database.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST["username"]);
    $password = $_POST["password"];

    $sql = "SELECT * FROM users
            WHERE username = :username
            AND status = 'active'
            LIMIT 1";

    $stmt = $conn->prepare($sql);
    $stmt->execute([":username" => $username]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user["password"])) {

        session_regenerate_id(true);

        $_SESSION["user_id"] = $user["id"];
        $_SESSION["full_name"] = $user["full_name"];
        $_SESSION["username"] = $user["username"];
        $_SESSION["role"] = $user["role"];

        if ($user["role"] === "admin") {
            header("Location: admin/dashboard.php");
            exit;
        } elseif ($user["role"] === "instructor") {
            header("Location: instructor/dashboard.php");
            exit;
        } elseif ($user["role"] === "student") {
            header("Location: student/dashboard.php");
            exit;
        }

        session_unset();
        session_destroy();
        $error = "Invalid account role.";

    } else {
        $error = "Invalid username or password.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Campus Consultation System</title>

    <link rel="stylesheet" href="../dist/css/adminlte.min.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            margin: 0;
            background:
                radial-gradient(circle at top left, rgba(255,255,255,0.12), transparent 35%),
                linear-gradient(135deg, #0f2f50, #174f7d, #1e6091);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            font-family: Arial, Helvetica, sans-serif;
        }

        .login-container {
            width: 100%;
            max-width: 440px;
        }

        .brand-section {
            text-align: center;
            color: white;
            margin-bottom: 28px;
        }

        .brand-icon {
            width: 70px;
            height: 70px;
            margin: 0 auto 16px;
            border-radius: 20px;
            background: rgba(255,255,255,0.13);
            border: 1px solid rgba(255,255,255,0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            backdrop-filter: blur(10px);
        }

        .brand-icon svg {
            width: 38px;
            height: 38px;
            color: white;
        }

        .brand-section h2 {
            font-size: 30px;
            font-weight: 700;
            margin-bottom: 8px;
            letter-spacing: -0.5px;
        }

        .brand-section p {
            color: rgba(255,255,255,0.85);
            margin-bottom: 0;
            font-size: 15px;
        }

        .login-card {
            background: white;
            border: none;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(0,0,0,0.25);
        }

        .login-card-body {
            padding: 38px 35px;
        }

        .welcome-title {
            color: #123c69;
            font-size: 25px;
            font-weight: 700;
            text-align: center;
            margin-bottom: 8px;
        }

        .welcome-subtitle {
            text-align: center;
            color: #6c757d;
            margin-bottom: 30px;
            font-size: 14px;
        }

        .form-label {
            font-weight: 600;
            color: #344054;
            font-size: 14px;
            margin-bottom: 8px;
        }

        .form-control {
            height: 48px;
            border-radius: 10px;
            border: 1px solid #d0d5dd;
            padding: 12px 14px;
            transition: all 0.2s ease;
        }

        .form-control:focus {
            border-color: #1e6091;
            box-shadow: 0 0 0 3px rgba(30,96,145,0.12);
        }

        .password-wrapper {
            position: relative;
        }

        .password-wrapper .form-control {
            padding-right: 48px;
        }

        .password-toggle {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #667085;
            cursor: pointer;
            padding: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .password-toggle:hover {
            color: #123c69;
        }

        .password-toggle svg {
            width: 21px;
            height: 21px;
        }

        .login-button {
            height: 48px;
            border-radius: 10px;
            background: #123c69;
            border: none;
            color: white;
            font-weight: 600;
            font-size: 15px;
            transition: all 0.2s ease;
        }

        .login-button:hover {
            background: #0b2948;
            color: white;
            transform: translateY(-1px);
            box-shadow: 0 5px 15px rgba(18,60,105,0.2);
        }

        .login-button:active {
            transform: translateY(0);
        }

        .login-divider {
            border-top: 1px solid #e4e7ec;
            margin: 25px 0 20px;
        }

        .system-footer {
            text-align: center;
            color: #667085;
            font-size: 13px;
        }

        .page-footer {
            text-align: center;
            color: rgba(255,255,255,0.8);
            margin-top: 22px;
            font-size: 13px;
        }

        .alert {
            border-radius: 10px;
            font-size: 14px;
        }

        @media (max-width: 480px) {
            body {
                padding: 18px;
            }

            .brand-section h2 {
                font-size: 25px;
            }

            .login-card-body {
                padding: 28px 24px;
            }

            .welcome-title {
                font-size: 23px;
            }
        }
    </style>
</head>

<body>

<div class="login-container">

    <!-- Brand -->
    <div class="brand-section">

        <div class="brand-icon">

            <svg xmlns="http://www.w3.org/2000/svg"
                 viewBox="0 0 24 24"
                 fill="none"
                 stroke="currentColor"
                 stroke-width="1.7"
                 stroke-linecap="round"
                 stroke-linejoin="round">

                <path d="M3 10h18"/>
                <path d="M5 10v9"/>
                <path d="M9 10v9"/>
                <path d="M15 10v9"/>
                <path d="M19 10v9"/>
                <path d="M2 19h20"/>
                <path d="M12 3 2 8h20L12 3z"/>
            </svg>

        </div>

        <h2>Campus Consultation</h2>

        <p>Scheduling and Queue Management System</p>

    </div>

    <!-- Login Card -->
    <div class="card login-card">

        <div class="login-card-body">

            <h4 class="welcome-title">
                Welcome Back!
            </h4>

            <p class="welcome-subtitle">
                Sign in to access your account
            </p>

            <?php if (!empty($error)): ?>

                <div class="alert alert-danger">
                    <?= htmlspecialchars($error) ?>
                </div>

            <?php endif; ?>

            <form method="POST">

                <!-- Username -->
                <div class="mb-3">

                    <label for="username" class="form-label">
                        Username
                    </label>

                    <input type="text"
                           name="username"
                           id="username"
                           class="form-control"
                           placeholder="Enter your username"
                           required
                           autocomplete="username">

                </div>

                <!-- Password -->
                <div class="mb-3">

                    <label for="password" class="form-label">
                        Password
                    </label>

                    <div class="password-wrapper">

                        <input type="password"
                               name="password"
                               id="password"
                               class="form-control"
                               placeholder="Enter your password"
                               required
                               autocomplete="current-password">

                        <button type="button"
                                class="password-toggle"
                                id="togglePassword"
                                aria-label="Show password"
                                title="Show password">

                            <svg id="eyeIcon"
                                 xmlns="http://www.w3.org/2000/svg"
                                 viewBox="0 0 24 24"
                                 fill="none"
                                 stroke="currentColor"
                                 stroke-width="2"
                                 stroke-linecap="round"
                                 stroke-linejoin="round">

                                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/>
                                <circle cx="12" cy="12" r="3"/>

                            </svg>

                        </button>

                    </div>

                </div>

                <!-- Sign In -->
                <div class="d-grid mt-4">

                    <button type="submit" class="btn login-button">
                        Sign In
                    </button>

                </div>

            </form>

            <hr class="login-divider">

            <div class="system-footer">
                Campus Academic Consultation System
            </div>

        </div>

    </div>

    <div class="page-footer">
        © 2026 Campus Consultation System
    </div>

</div>

<!-- Password Visibility -->
<script>

    const passwordInput = document.getElementById("password");
    const togglePassword = document.getElementById("togglePassword");
    const eyeIcon = document.getElementById("eyeIcon");

    togglePassword.addEventListener("click", function () {

        if (passwordInput.type === "password") {

            passwordInput.type = "text";

            eyeIcon.innerHTML = `
                <path d="M3 3l18 18"/>
                <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/>
                <path d="M9.9 5.2A10.7 10.7 0 0 1 12 5c6.5 0 10 7 10 7a13.7 13.7 0 0 1-3.2 4.1"/>
                <path d="M6.2 6.2A14 14 0 0 0 2 12s3.5 7 10 7a10.7 10.7 0 0 0 4.2-.9"/>
            `;

            togglePassword.setAttribute("aria-label", "Hide password");
            togglePassword.setAttribute("title", "Hide password");

        } else {

            passwordInput.type = "password";

            eyeIcon.innerHTML = `
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/>
                <circle cx="12" cy="12" r="3"/>
            `;

            togglePassword.setAttribute("aria-label", "Show password");
            togglePassword.setAttribute("title", "Show password");

        }

    });

</script>

</body>
</html>
