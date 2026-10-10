<?php
require_once __DIR__ . '/../includes/config.php';
$tenantId     = $_ENV['GRAPH_TENANT_ID']     ?? '';
$clientId     = $_ENV['GRAPH_CLIENT_ID']     ?? '';
$clientSecret = $_ENV['GRAPH_CLIENT_SECRET'] ?? '';

echo "TENANT_ID: $tenantId\n";
echo "CLIENT_ID: $clientId\n";
echo "SECRET_LEN: " . strlen($clientSecret) . "\n\n";

$ch = curl_init("https://login.microsoftonline.com/{$tenantId}/oauth2/v2.0/token");
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query([
        'grant_type'    => 'client_credentials',
        'client_id'     => $clientId,
        'client_secret' => $clientSecret,
        'scope'         => 'https://graph.microsoft.com/.default',
    ]),
    CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
    CURLOPT_TIMEOUT    => 10,
]);
$response = curl_exec($ch);
curl_close($ch);
echo "RESPONSE: $response\n";
