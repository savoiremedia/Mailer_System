<?php
function send_mail_graph(string $to, string $toName, string $subject, string $body, string $senderName = ''): bool|string {
    $tenantId     = $_ENV['GRAPH_TENANT_ID']     ?? '';
    $clientId     = $_ENV['GRAPH_CLIENT_ID']     ?? '';
    $clientSecret = $_ENV['GRAPH_CLIENT_SECRET'] ?? '';
    $senderEmail  = $_ENV['GRAPH_SENDER_EMAIL']  ?? '';
    $senderName   = $senderName ?: ($_ENV['GRAPH_SENDER_NAME'] ?? 'AADi Team');

    if (empty($tenantId) || empty($clientId) || empty($clientSecret) || empty($senderEmail)) {
        return 'Graph credentials not configured in .env';
    }

    $lastError  = '';
    $maxRetries = 3;

    for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
        $token = _graph_get_token($tenantId, $clientId, $clientSecret);
        if (!$token) {
            $lastError = 'Failed to obtain Graph access token';
            if ($attempt < $maxRetries) { sleep($attempt * 2); _graph_clear_token_cache(); }
            continue;
        }

        $payload = json_encode([
            'message' => [
                'subject' => $subject,
                'body'    => ['contentType' => 'HTML', 'content' => $body],
                'toRecipients' => [['emailAddress' => ['address' => $to, 'name' => $toName]]],
                'from' => ['emailAddress' => ['address' => $senderEmail, 'name' => $senderName]],
            ],
            'saveToSentItems' => true,
        ]);

        $ch = curl_init("https://graph.microsoft.com/v1.0/users/{$senderEmail}/sendMail");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => ["Authorization: Bearer {$token}", 'Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 15,
        ]);
        $response   = curl_exec($ch);
        $httpStatus = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError  = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            $lastError = "cURL error: $curlError";
            if ($attempt < $maxRetries) { sleep($attempt * 2); _graph_clear_token_cache(); continue; }
            break;
        }

        if ($httpStatus === 202) return true;

        $decoded  = json_decode($response, true);
        $errMsg   = $decoded['error']['message'] ?? $response;
        $lastError = "Graph API error ($httpStatus): $errMsg";

        if (in_array($httpStatus, [429, 500, 503]) && $attempt < $maxRetries) {
            sleep($attempt * 3); _graph_clear_token_cache(); continue;
        }
        return $lastError;
    }
    return $lastError;
}

function _graph_get_token(string $tenantId, string $clientId, string $clientSecret): ?string {
    static $cached_token = null;
    static $cached_expiry = 0;
    if ($cached_token && time() < $cached_expiry) return $cached_token;

    $ch = curl_init("https://login.microsoftonline.com/{$tenantId}/oauth2/v2.0/token");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'grant_type' => 'client_credentials', 'client_id' => $clientId,
            'client_secret' => $clientSecret, 'scope' => 'https://graph.microsoft.com/.default',
        ]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_TIMEOUT    => 10,
    ]);
    $data = json_decode(curl_exec($ch), true);
    curl_close($ch);

    if (!empty($data['access_token'])) {
        $cached_token  = $data['access_token'];
        $cached_expiry = time() + (int)($data['expires_in'] ?? 3600) - 60;
        return $cached_token;
    }
    return null;
}

function _graph_clear_token_cache(): void {}

function _mailer_log(string $message): void {
    file_put_contents(__DIR__ . '/../mail.log', date('Y-m-d H:i:s') . " $message\n", FILE_APPEND);
}
