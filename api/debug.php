<?php
// TEMPORARY DEBUG — delete after fixing
$envFile = __DIR__ . '/../.env';
echo "env_exists: " . (file_exists($envFile) ? 'yes' : 'no') . "\n";
echo "env_contents: " . (file_exists($envFile) ? file_get_contents($envFile) : 'N/A') . "\n";
echo "DB_HOST_getenv: " . getenv('DB_HOST') . "\n";
echo "DB_HOST_SERVER: " . ($_SERVER['DB_HOST'] ?? 'not set') . "\n";
echo "DB_HOST_ENV: " . ($_ENV['DB_HOST'] ?? 'not set') . "\n";
