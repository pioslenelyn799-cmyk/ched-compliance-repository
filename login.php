<?php
// Security headers
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");
header("Referrer-Policy: strict-origin-when-cross-origin");

if (!defined('CHED_APP')) {
    define('CHED_APP', true);
}
require_once 'config.php';

// Redirect if already logged in
if (isset($_SESSION['role'])) {
    switch ($_SESSION['role']) {
        case 'admin':
            header('Location: admin_dashboard.php');
            exit;
        case 'department':
            header('Location: program_head_dashboard.php');
            exit;
        case 'teacher':
            header('Location: teacher_dashboard.php');
            exit;
    }
}

// Rate limiting
$ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$max_attempts = 5;
$lockout_time = 600; // 10 minutes

if (!isset($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = [];
}

$current_time = time();
if (isset($_SESSION['login_attempts'][$ip_address])) {
    $_SESSION['login_attempts'][$ip_address] = array_filter(
        $_SESSION['login_attempts'][$ip_address],
        function ($timestamp) use ($current_time, $lockout_time) {
            return ($current_time - $timestamp) < $lockout_time;
        }
    );
}

$attempt_count = isset($_SESSION['login_attempts'][$ip_address]) ? count($_SESSION['login_attempts'][$ip_address]) : 0;
$is_locked_out = $attempt_count >= $max_attempts;

$remaining_lockout = 0;
if ($is_locked_out && !empty($_SESSION['login_attempts'][$ip_address])) {
    $oldest_attempt = min($_SESSION['login_attempts'][$ip_address]);
    $remaining_lockout = $lockout_time - ($current_time - $oldest_attempt);
}

// CSRF token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($is_locked_out) {
        $minutes = ceil($remaining_lockout / 60);
        $error = "Too many failed login attempts. Please try again in $minutes minute(s).";
    } else {
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            $error = 'Invalid security token. Please refresh the page and try again.';
        } else {
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';

            if (empty($email) || empty($password)) {
                $error = 'Please enter both email and password.';
            } else {
                $stmt = $pdo->prepare('SELECT id, name, email, password, role, department_id FROM users WHERE email = ?');
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password'])) {
                    unset($_SESSION['login_attempts'][$ip_address]);
                    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                        $updateStmt = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
                        $updateStmt->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
                    }
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_name'] = $user['name'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['department_id'] = $user['department_id'];
                    if ($user['role'] === 'admin') { $_SESSION['admin_id'] = $user['id']; }
                    elseif ($user['role'] === 'department') { $_SESSION['department_user_id'] = $user['id']; }
                    logAudit($pdo, 'login', 'User logged in: ' . $user['email']);
                    switch ($user['role']) {
                        case 'admin': header('Location: admin_dashboard.php'); break;
                        case 'department': header('Location: program_head_dashboard.php'); break;
                        case 'teacher': header('Location: teacher_dashboard.php'); break;
                        default: header('Location: login.php');
                    }
                    exit;
                } else {
                    if (!isset($_SESSION['login_attempts'][$ip_address])) { $_SESSION['login_attempts'][$ip_address] = []; }
                    $_SESSION['login_attempts'][$ip_address][] = time();
                    $error = 'Invalid email or password.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - CHED Compliance</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #2563eb;
            --primary-dark: #1e40af;
            --text-main: #0f172a;
            --text-dim: #64748b;
            /* Updated to a neutral fallback color since the image will cover it */
            --bg-fallback: #f1f5f9; 
            --glass-bg: rgba(255, 255, 255, 0.95);
            --radius: 16px;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: var(--bg-fallback);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            color: var(--text-main);
            position: relative;
            overflow: hidden;
        }

        /* Replicated Blurred Logo Background Design */
        body::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url('picture/love.png');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            filter: blur(8px); /* Matches the original design's aesthetic */
            z-index: -1;
            transform: scale(1.1); /* Prevents white edges caused by blur */
        }

        /* Added a slight dark overlay to ensure the login card pops */
        body::after {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(15, 23, 42, 0.15);
            z-index: -1;
        }

        .login-card {
            background: var(--glass-bg);
            width: 100%;
            max-width: 440px;
            border-radius: var(--radius);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            padding: 40px;
            position: relative;
            z-index: 10;
            backdrop-filter: blur(10px);
        }

        .header { text-align: center; margin-bottom: 32px; }
        .logo { width: 80px; height: 80px; margin-bottom: 20px; object-fit: contain; }
        .header h1 { font-size: 1.5rem; font-weight: 800; color: var(--text-main); margin-bottom: 8px; letter-spacing: -0.025em; }
        .header p { color: var(--text-dim); font-size: 0.875rem; }

        .alert {
            background: #fef2f2;
            border-left: 4px solid #ef4444;
            color: #b91c1c;
            padding: 12px 16px;
            border-radius: 8px;
            font-size: 0.875rem;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-group { margin-bottom: 20px; }
        label { display: block; font-size: 0.8125rem; font-weight: 600; margin-bottom: 8px; color: var(--text-main); }
        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            font-size: 0.9375rem;
            font-family: inherit;
            transition: all 0.2s;
            background: #f8fafc;
        }
        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            background: #fff;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1);
        }

        .btn-submit {
            width: 100%;
            padding: 14px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 0.9375rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
            margin-top: 12px;
        }
        .btn-submit:hover:not(:disabled) { background: var(--primary-dark); transform: translateY(-1px); }
        .btn-submit:disabled { opacity: 0.5; cursor: not-allowed; }

        .footer-note { text-align: center; margin-top: 24px; font-size: 0.75rem; color: var(--text-dim); line-height: 1.6; }
        .role-pills { display: flex; justify-content: center; gap: 8px; margin-top: 20px; }
        .pill { background: #f1f5f9; padding: 4px 10px; border-radius: 20px; font-size: 0.7rem; color: var(--text-dim); font-weight: 600; }

        @media (max-width: 440px) {
            .login-card { padding: 30px 24px; border-radius: 0; position: fixed; inset: 0; max-width: none; overflow-y: auto; }
            body { padding: 0; }
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="header">
            <img src="picture/love.png" alt="Logo" class="logo">
            <h1>CHED Compliance</h1>
            <p>Institutional Document Repository</p>
        </div>

        <?php if ($error): ?>
            <div class="alert">
                <svg width="20" height="20" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                </svg>
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

            <div class="form-group">
                <label>Email Address</label>
                <input type="email" class="form-control" name="email"
                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                       placeholder="name@institution.edu"
                       <?= $is_locked_out ? 'disabled' : '' ?>
                       required autofocus>
            </div>

            <div class="form-group">
                <label>Password</label>
                <input type="password" class="form-control" name="password"
                       placeholder="••••••••"
                       <?= $is_locked_out ? 'disabled' : '' ?>
                       required>
            </div>

            <button type="submit" class="btn-submit" <?= $is_locked_out ? 'disabled' : '' ?>>
                Sign Into System
            </button>
        </form>

        <div class="footer-note">
            <p>Authorized access only. All activities are monitored.<br>Contact System Administrator for credentials.</p>
            <div class="role-pills">
                <span class="pill">ADMIN</span>
                <span class="pill">PROGRAM HEAD</span>
                <span class="pill">FACULTY</span>
            </div>
        </div>
    </div>

    <script>
        if (window.history.replaceState) { window.history.replaceState(null, null, window.location.href); }
    </script>
</body>
</html>