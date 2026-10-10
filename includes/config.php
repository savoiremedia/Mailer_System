<?php
ob_start();
// Load .env
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (!str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $_ENV[trim($key)] = trim($val);
    }
}

// Merge system environment (Render injects vars here, not into $_ENV)
foreach ($_SERVER as $k => $v) {
    if (str_starts_with($k, 'DB_') || str_starts_with($k, 'GRAPH_') || in_array($k, ['APP_URL', 'APP_PEPPER'])) {
        $_ENV[$k] = $_ENV[$k] ?? $v;
    }
}
foreach (['DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASS','APP_PEPPER','GRAPH_TENANT_ID','GRAPH_CLIENT_ID','GRAPH_CLIENT_SECRET','GRAPH_SENDER_EMAIL','GRAPH_SENDER_NAME','APP_URL'] as $k) {
    $_ENV[$k] = $_ENV[$k] ?? (getenv($k) ?: '');
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    session_start();
}

date_default_timezone_set('Asia/Kolkata');

function e($value) {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function json_response($status, $message, $data = []) {
    if (ob_get_level()) ob_end_clean();
    header('Content-Type: application/json');
    echo json_encode(array_merge(['status' => $status, 'message' => $message], $data));
    exit;
}

define('APP_NAME', 'AADi Mailer');
define('LOGO_URL', 'https://static.wixstatic.com/media/8b1b6e_c62faab59a5e42f7acf7d526be20bded~mv2.jpg');

// ── Auth guard — call require_login() in protected pages ─────────────────────
function require_login() {
    if (empty($_SESSION['logged_in'])) {
        $_SESSION['redirect_after_login'] = basename($_SERVER['PHP_SELF']);
        header('Location: login.php');
        exit;
    }
}

// DB Connection
$pdo = null;
try {
    $dsn = 'pgsql:host=' . ($_ENV['DB_HOST'] ?? '') . ';port=' . ($_ENV['DB_PORT'] ?? '5432') . ';dbname=' . ($_ENV['DB_NAME'] ?? '') . ";options='--client_encoding=UTF8'";
    $pdo = new PDO($dsn, $_ENV['DB_USER'] ?? '', $_ENV['DB_PASS'] ?? '', [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    error_log('DB connection failed: ' . $e->getMessage());
}
