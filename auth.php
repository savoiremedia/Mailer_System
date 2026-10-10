<?php
require_once __DIR__ . '/includes/config.php';

// ── Logout ────────────────────────────────────────────────────────────────────
if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Location: login.php');
    exit;
}

// ── Only accept POST ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.php');
    exit;
}

// ── CSRF check ────────────────────────────────────────────────────────────────
if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
    header('Location: login.php?error=invalid_request');
    exit;
}

// ── Rate limiting — max 5 attempts per 15 minutes per IP ─────────────────────
$ip       = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$key      = 'login_attempts_' . md5($ip);
$attempts = $_SESSION[$key]['count'] ?? 0;
$window   = $_SESSION[$key]['window'] ?? 0;

if (time() > $window + 900) {
    // Reset window
    $_SESSION[$key] = ['count' => 0, 'window' => time()];
    $attempts = 0;
}

if ($attempts >= 5) {
    $wait = ceil(($window + 900 - time()) / 60);
    header("Location: login.php?error=rate_limited&wait={$wait}");
    exit;
}

// ── Validate input ────────────────────────────────────────────────────────────
$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

if (empty($username) || empty($password)) {
    header('Location: login.php?error=empty_fields');
    exit;
}

// ── Lookup user ───────────────────────────────────────────────────────────────
if (!$pdo) {
    header('Location: login.php?error=db_error');
    exit;
}

$stmt = $pdo->prepare("SELECT id, username, password_hash FROM users WHERE username = :username LIMIT 1");
$stmt->execute([':username' => $username]);
$user = $stmt->fetch();

// ── Verify: pepper + bcrypt ───────────────────────────────────────────────────
$pepper   = $_ENV['APP_PEPPER'] ?? '';
$peppered = hash_hmac('sha256', $password, $pepper);
$valid    = $user && password_verify($peppered, $user['password_hash']);

if (!$valid) {
    // Increment attempt counter
    $_SESSION[$key]['count'] = $attempts + 1;
    if (!isset($_SESSION[$key]['window'])) $_SESSION[$key]['window'] = time();
    header('Location: login.php?error=invalid_credentials');
    exit;
}

// ── Success — reset rate limit, regenerate session ───────────────────────────
unset($_SESSION[$key]);
session_regenerate_id(true);

$_SESSION['user_id']   = $user['id'];
$_SESSION['username']  = $user['username'];
$_SESSION['logged_in'] = true;

// Update last_login
$pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = :id")->execute([':id' => $user['id']]);

// Redirect to originally requested page or index
$redirect = $_SESSION['redirect_after_login'] ?? 'index.php';
unset($_SESSION['redirect_after_login']);
header("Location: {$redirect}");
exit;
