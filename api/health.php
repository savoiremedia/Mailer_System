<?php
// api/health.php
// Health check — used by Render cron ping & cron.org monitoring
// URL: https://yourdomain.com/api/health.php

require_once __DIR__ . '/../includes/config.php';

if (ob_get_level()) ob_end_clean();
header('Content-Type: application/json');

$db_ok    = false;
$db_error = null;

if ($pdo) {
    try {
        $pdo->query("SELECT 1");
        $db_ok = true;
    } catch (PDOException $e) {
        $db_error = $e->getMessage();
    }
} else {
    $db_error = 'PDO not initialized';
}

http_response_code($db_ok ? 200 : 503);

echo json_encode([
    'status'     => $db_ok ? 'ok' : 'error',
    'app'        => 'AADi Mailer',
    'db'         => $db_ok ? 'connected' : 'failed',
    'db_error'   => $db_error,
    'checked_at' => date('Y-m-d H:i:s'),
    'timezone'   => date_default_timezone_get(),
]);
