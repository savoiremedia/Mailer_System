<?php
$envFile = __DIR__ . '/../.env';
foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    if (!str_contains($line, '=')) continue;
    [$k, $v] = explode('=', $line, 2);
    $env[trim($k)] = trim($v);
}
echo "PASS_LENGTH: " . strlen($env['DB_PASS']) . "\n";
echo "PASS_HEX: " . bin2hex($env['DB_PASS']) . "\n";
try {
    $dsn = 'pgsql:host='.$env['DB_HOST'].';port='.$env['DB_PORT'].';dbname='.$env['DB_NAME'];
    new PDO($dsn, $env['DB_USER'], $env['DB_PASS'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    echo "OK\n";
} catch (PDOException $e) {
    echo "ERR: " . $e->getMessage() . "\n";
}
