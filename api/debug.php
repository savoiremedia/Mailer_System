<?php
require_once __DIR__ . '/../includes/config.php';
$envFile = __DIR__ . '/../.env';
$lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$env = [];
foreach ($lines as $line) {
    if (!str_contains($line, '=')) continue;
    [$k, $v] = explode('=', $line, 2);
    $env[trim($k)] = trim($v);
}

$dsn = 'pgsql:host=' . $env['DB_HOST'] . ';port=' . $env['DB_PORT'] . ';dbname=' . $env['DB_NAME'];
echo "DSN: $dsn\n";
echo "USER: " . $env['DB_USER'] . "\n";

try {
    $test = new PDO($dsn, $env['DB_USER'], $env['DB_PASS'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    echo "PDO: connected\n";
} catch (PDOException $e) {
    echo "PDO ERROR: " . $e->getMessage() . "\n";
}

// Try with sslmode
try {
    $dsn2 = $dsn . ';sslmode=require';
    $test2 = new PDO($dsn2, $env['DB_USER'], $env['DB_PASS'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    echo "PDO sslmode=require: connected\n";
} catch (PDOException $e) {
    echo "PDO sslmode=require ERROR: " . $e->getMessage() . "\n";
}
