<?php
require_once __DIR__ . '/includes/config.php';

// Already logged in — go straight to app
if (!empty($_SESSION['logged_in'])) {
    header('Location: index.php');
    exit;
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Error messages
$errors = [
    'invalid_credentials' => 'Incorrect username or password.',
    'empty_fields'        => 'Please enter your username and password.',
    'rate_limited'        => 'Too many failed attempts. Please wait ' . (int)(isset($_GET['wait']) ? $_GET['wait'] : 15) . ' minute(s).',
    'db_error'            => 'Service temporarily unavailable. Please try again.',
    'invalid_request'     => 'Invalid request. Please try again.',
];
$error_msg = $errors[$_GET['error'] ?? ''] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — <?php echo e(APP_NAME); ?></title>
    <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/img/favicon-16.png">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/img/favicon-180.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--bg);
            padding: 24px 16px;
        }

        .login-wrap {
            width: 100%;
            max-width: 420px;
        }

        .login-header {
            text-align: center;
            margin-bottom: 32px;
        }

        .login-logo {
            height: 52px;
            object-fit: contain;
            border-radius: 8px;
            margin-bottom: 16px;
        }

        .login-title {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--text);
            letter-spacing: -0.4px;
            margin-bottom: 4px;
        }

        .login-subtitle {
            font-size: 0.875rem;
            color: var(--text-muted);
        }

        .login-card {
            background: var(--surface);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border);
            padding: 36px 32px;
        }

        .login-card .form-label {
            font-size: 0.78rem;
            font-weight: 700;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 6px;
        }

        .input-icon-wrap {
            position: relative;
        }

        .input-icon-wrap .input-icon {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
            font-size: 0.85rem;
            pointer-events: none;
        }

        .input-icon-wrap .form-control {
            padding-left: 38px;
        }

        .input-icon-wrap .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
            padding: 0;
            font-size: 0.85rem;
            line-height: 1;
            transition: color var(--transition);
        }

        .input-icon-wrap .toggle-password:hover { color: var(--primary); }

        .btn-login {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: #fff;
            border: none;
            border-radius: var(--radius-sm);
            font-weight: 700;
            font-size: 0.95rem;
            padding: 12px;
            width: 100%;
            transition: transform var(--transition), box-shadow var(--transition);
            position: relative;
            overflow: hidden;
            letter-spacing: 0.2px;
        }

        .btn-login::before {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, rgba(255,255,255,0.12) 0%, transparent 60%);
            pointer-events: none;
        }

        .btn-login:hover {
            color: #fff;
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(13,148,136,0.35);
        }

        .btn-login:active { transform: translateY(0); }

        .login-error {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            border-radius: var(--radius-sm);
            padding: 10px 14px;
            font-size: 0.875rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 20px;
        }

        .login-footer {
            text-align: center;
            margin-top: 24px;
            font-size: 0.78rem;
            color: var(--text-muted);
        }

        @media (max-width: 480px) {
            .login-card { padding: 28px 20px; }
        }
    </style>
</head>
<body>

<div class="login-wrap">

    <div class="login-header">
        <img src="<?php echo e(LOGO_URL); ?>" alt="AADi" class="login-logo">
        <div class="login-title">AADi Mailer</div>
        <div class="login-subtitle">Sign in to your account</div>
    </div>

    <div class="login-card">

        <?php if ($error_msg): ?>
        <div class="login-error" role="alert">
            <i class="fas fa-exclamation-circle" aria-hidden="true"></i>
            <?php echo e($error_msg); ?>
        </div>
        <?php endif; ?>

        <form method="POST" action="auth.php" autocomplete="on" novalidate>
            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">

            <div class="mb-4">
                <label for="username" class="form-label">Username</label>
                <div class="input-icon-wrap">
                    <i class="fas fa-user input-icon" aria-hidden="true"></i>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        class="form-control"
                        placeholder="Enter your username"
                        autocomplete="username"
                        autofocus
                        required
                        value=""
                    >
                </div>
            </div>

            <div class="mb-5">
                <label for="password" class="form-label">Password</label>
                <div class="input-icon-wrap">
                    <i class="fas fa-lock input-icon" aria-hidden="true"></i>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="form-control"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >
                    <button type="button" class="toggle-password" onclick="togglePassword()" aria-label="Toggle password visibility">
                        <i class="fas fa-eye" id="toggleIcon" aria-hidden="true"></i>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn-login">
                <i class="fas fa-sign-in-alt me-2" aria-hidden="true"></i> Sign In
            </button>
        </form>

    </div>

    <div class="login-footer">
        Association of Aesthetic Doctors of India &mdash; Internal Tool<br>
        <span style="margin-top:4px;display:inline-block;">
            Designed &amp; Developed by
            <a href="https://s-sensemedia.com/" target="_blank" rel="noopener noreferrer" style="color:var(--primary);font-weight:600;text-decoration:none;transition:color 0.15s;" onmouseover="this.style.textDecoration='underline'" onmouseout="this.style.textDecoration='none'">S-Sense Media</a>
        </span>
    </div>

</div>

<script>
function togglePassword() {
    const input = document.getElementById('password');
    const icon  = document.getElementById('toggleIcon');
    const show  = input.type === 'password';
    input.type  = show ? 'text' : 'password';
    icon.className = show ? 'fas fa-eye-slash' : 'fas fa-eye';
}
</script>

</body>
</html>
