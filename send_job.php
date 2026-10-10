<?php
if (php_sapi_name() !== 'cli') exit('CLI only.');

$job_id  = $argv[1] ?? '';
$encoded = $argv[2] ?? '';

if (empty($job_id) || empty($encoded)) exit('Missing arguments.');

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/mail/GraphMailer.php';
require_once __DIR__ . '/mail/email_template.php';

$data     = json_decode(base64_decode($encoded), true);
$subject     = $data['subject']     ?? '';
$body_raw    = $data['body']        ?? '';
$logo_url    = $data['logo']        ?? LOGO_URL;
$sender_name = $data['sender_name'] ?? 'AADi Team';
$targets     = $data['targets']     ?? [];

// Override sender name in env so GraphMailer picks it up
if (!empty($sender_name)) $_ENV['GRAPH_SENDER_NAME'] = $sender_name;

$job_file = sys_get_temp_dir() . '/aadi_mailer_' . preg_replace('/[^a-zA-Z0-9]/', '', $job_id) . '.json';

if (empty($targets) || empty($subject)) {
    file_put_contents($job_file, json_encode(['done' => true, 'error' => 'No targets or subject.', 'sent' => 0, 'total' => 0, 'failed' => []]));
    exit;
}

$total  = count($targets);
$sent   = 0;
$failed = [];

$job = ['sent' => 0, 'total' => $total, 'failed' => [], 'done' => false, 'cancelled' => false, 'error' => ''];
file_put_contents($job_file, json_encode($job));

$html_template = build_email_html($body_raw, $logo_url);

foreach ($targets as $i => $recipient) {
    $current = json_decode(file_get_contents($job_file), true);
    if (!empty($current['cancelled'])) {
        $job['cancelled'] = true; $job['done'] = true;
        file_put_contents($job_file, json_encode($job));
        exit;
    }

    $email     = trim($recipient['email'] ?? '');
    $full_name = trim($recipient['full_name'] ?? '');

    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $failed[] = ['email' => $email ?: 'unknown', 'error' => 'Invalid email'];
        $job['failed'] = $failed;
        file_put_contents($job_file, json_encode($job));
        continue;
    }

    // Replace all {{placeholders}} dynamically from recipient data
    $personalized_html = $html_template;
    $personalized_subj = $subject;
    foreach ($recipient as $key => $val) {
        $personalized_html = str_replace('{{' . $key . '}}', htmlspecialchars((string)$val), $personalized_html);
        $personalized_subj = str_replace('{{' . $key . '}}', (string)$val, $personalized_subj);
    }

    $res = send_mail_graph($email, $full_name, $personalized_subj, $personalized_html, $sender_name);

    if ($res === true) {
        $sent++;
        _mailer_log("SUCCESS | To: $email | $full_name");
    } else {
        $failed[] = ['email' => $email, 'error' => $res];
        _mailer_log("FAIL | To: $email | $res");
    }

    $job['sent']   = $sent;
    $job['failed'] = $failed;
    file_put_contents($job_file, json_encode($job));

    // Small delay to avoid rate limiting
    if (($i + 1) % 20 === 0 && ($i + 1) < $total) sleep(2);
}

$job['done'] = true;
file_put_contents($job_file, json_encode($job));
