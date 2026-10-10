<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/mail/GraphMailer.php';
require_once __DIR__ . '/mail/email_template.php';

require_login();

$flash_success = '';
$flash_error   = '';

// ── AJAX: Start Job ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'start_job') {
    $subject     = trim($_POST['subject'] ?? '');
    $body         = trim($_POST['body']    ?? '');
    $logo_url     = trim($_POST['logo']    ?? LOGO_URL);
    $sender_name  = trim($_POST['sender_name'] ?? 'AADi Team');
    $targets      = json_decode($_POST['targets'] ?? '[]', true);

    if (empty($subject) || empty($body) || empty($targets)) {
        json_response('error', 'Subject, body and recipients are required.');
    }

    $job_id   = bin2hex(random_bytes(8));
    $job_file = sys_get_temp_dir() . '/aadi_mailer_' . $job_id . '.json';
    file_put_contents($job_file, json_encode(['sent' => 0, 'total' => count($targets), 'failed' => [], 'done' => false, 'cancelled' => false, 'error' => '']));

    $payload = base64_encode(json_encode(['subject' => $subject, 'body' => $body, 'logo' => $logo_url, 'sender_name' => $sender_name, 'targets' => $targets]));
    $cmd = sprintf('php %s %s %s > /dev/null 2>&1 &',
        escapeshellarg(realpath(__DIR__ . '/send_job.php')),
        escapeshellarg($job_id),
        escapeshellarg($payload)
    );
    exec($cmd);
    json_response('success', 'Job started.', ['job_id' => $job_id, 'total' => count($targets)]);
}

// ── AJAX: Job Progress ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'job_progress') {
    $job_id   = preg_replace('/[^a-zA-Z0-9]/', '', $_POST['job_id'] ?? '');
    $job_file = sys_get_temp_dir() . '/aadi_mailer_' . $job_id . '.json';
    $job      = file_exists($job_file) ? json_decode(file_get_contents($job_file), true) : [];
    if (!empty($job['done'])) @unlink($job_file);
    json_response('success', '', $job ?: ['sent' => 0, 'total' => 0, 'failed' => [], 'done' => false]);
}

// ── AJAX: Cancel Job ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel_job') {
    $job_id   = preg_replace('/[^a-zA-Z0-9]/', '', $_POST['job_id'] ?? '');
    $job_file = sys_get_temp_dir() . '/aadi_mailer_' . $job_id . '.json';
    if (file_exists($job_file)) {
        $job = json_decode(file_get_contents($job_file), true) ?: [];
        $job['cancelled'] = true;
        file_put_contents($job_file, json_encode($job));
    }
    json_response('success', 'Cancelled.');
}

// ── AJAX: Save Settings ──────────────────────────────────────────────────────
$settings_file = __DIR__ . '/mailer_settings.json';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_settings') {
    $settings = [
        'sender_name' => trim($_POST['sender_name'] ?? 'AADi Team'),
        'logo_url'    => trim($_POST['logo_url']    ?? LOGO_URL),
        'subject'     => trim($_POST['subject']     ?? ''),
        'body'        => $_POST['body']             ?? '',
        'sheet_url'   => trim($_POST['sheet_url']   ?? ''),
    ];
    file_put_contents($settings_file, json_encode($settings, JSON_PRETTY_PRINT));
    json_response('success', 'Settings saved.');
}

// ── AJAX: Load Settings ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'load_settings') {
    if (!file_exists($settings_file)) json_response('success', 'No saved settings.', ['settings' => null]);
    $settings = json_decode(file_get_contents($settings_file), true) ?: [];
    json_response('success', 'Settings loaded.', ['settings' => $settings]);
}

// ── AJAX: Preview ────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'preview') {
    $body        = $_POST['body']    ?? '';
    $logo_url    = $_POST['logo']    ?? LOGO_URL;
    $sample      = json_decode($_POST['sample'] ?? '{}', true) ?: [];
    // Replace all {{placeholders}} with sample values
    preg_match_all('/\{\{([^}]+)\}\}/', $body, $matches);
    foreach ($matches[1] as $key) {
        $val  = $sample[$key] ?? ('Sample ' . ucwords(str_replace('_', ' ', $key)));
        $body = str_replace('{{' . $key . '}}', htmlspecialchars($val), $body);
    }
    json_response('success', '', ['html' => build_email_html($body, $logo_url)]);
}

// ── Helper: fetch & parse sheet CSV ──────────────────────────────────────────
function _fetch_sheet_csv(string $sheet_url): array {
    $parsed = parse_url($sheet_url);
    if (($parsed['host'] ?? '') !== 'docs.google.com') return ['error' => 'Only Google Sheets URLs are allowed.'];
    if (!preg_match('#/spreadsheets/d/([a-zA-Z0-9_-]+)#', $sheet_url, $m)) return ['error' => 'Could not parse Google Sheet ID from URL.'];
    $gid     = preg_match('/[?&]gid=(\d+)/', $sheet_url, $gm) ? '&gid=' . $gm[1] : '';
    $csv_url = 'https://docs.google.com/spreadsheets/d/' . $m[1] . '/export?format=csv' . $gid;

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $csv_url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT      => 'AADi-Mailer/1.0',
    ]);
    $data = curl_exec($ch);
    $err  = curl_error($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($data === false || !empty($err)) return ['error' => 'Could not fetch sheet: ' . $err];
    if ($http !== 200) return ['error' => 'Sheet returned HTTP ' . $http . '. Make sure it is shared as "Anyone with the link can view".'];
    if (empty($data) || str_starts_with(ltrim($data), '<')) return ['error' => 'Could not fetch sheet. Make sure it is shared as "Anyone with the link can view".'];

    $rows = []; $errors = []; $headers = null; $line_num = 0;
    $tmp  = tmpfile(); fwrite($tmp, $data); rewind($tmp);
    while (($row = fgetcsv($tmp)) !== false) {
        $line_num++;
        if ($line_num === 1) { $headers = array_map(fn($h) => strtolower(preg_replace('/\s+/', '_', trim($h))), $row); continue; }
        if (empty(array_filter($row))) continue;
        $mapped = array_combine($headers, array_pad($row, count($headers), ''));
        $email  = trim($mapped['email'] ?? $mapped['email_address'] ?? '');
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Row $line_num: invalid or missing email";
            continue;
        }
        // Store ALL columns
        $entry = [];
        foreach ($headers as $h) $entry[$h] = trim($mapped[$h] ?? '');
        $rows[] = $entry;
    }
    fclose($tmp);
    return ['rows' => $rows, 'headers' => $headers ?? [], 'errors' => $errors];
}

// ── AJAX: Load from Google Sheet ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'load_sheet') {
    $sheet_url = trim($_POST['sheet_url'] ?? '');
    if (empty($sheet_url)) json_response('error', 'No Google Sheet URL provided.');
    $result = _fetch_sheet_csv($sheet_url);
    if (isset($result['error'])) json_response('error', $result['error']);
    json_response('success', count($result['rows']) . ' recipients loaded.', [
        'recipients' => $result['rows'],
        'columns'    => $result['headers'],
        'errors'     => $result['errors'],
    ]);
}

// ── AJAX: Load AADi Members sheet ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'load_aadi_sheet') {
    $result = _fetch_sheet_csv('https://docs.google.com/spreadsheets/d/1r4V1EbF2aYiZMaZlvgMh5miI5TeFIZW7innWzJo7h0o/edit?gid=0#gid=0');
    if (isset($result['error'])) json_response('error', $result['error']);
    json_response('success', count($result['rows']) . ' members loaded from AADi sheet.', [
        'recipients' => $result['rows'],
        'columns'    => $result['headers'],
        'errors'     => $result['errors'],
    ]);
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e(APP_NAME); ?></title>
    <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/img/favicon-16.png">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/img/favicon-180.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<nav class="navbar navbar-expand navbar-light">
    <div class="d-flex align-items-center gap-3">
        <img src="<?php echo e(LOGO_URL); ?>" alt="AADi" class="navbar-logo">
        <span class="navbar-brand-text"><?php echo e(APP_NAME); ?></span>
    </div>
    <div class="ms-auto d-flex align-items-center gap-3">
        <span class="badge badge-hidden" id="recipientBadge">
            <i class="fas fa-users" aria-hidden="true"></i> <span id="recipientCount">0</span> Recipients
        </span>
        <div class="d-flex align-items-center gap-2" style="border-left:1px solid var(--border);padding-left:16px;">
            <span style="font-size:0.8rem;color:var(--text-muted);"><?php echo e($_SESSION['username'] ?? ''); ?></span>
            <a href="auth.php?logout=1" class="btn btn-sm btn-outline-secondary" style="font-size:0.78rem;padding:4px 12px;border-radius:6px;" title="Sign out">
                <i class="fas fa-sign-out-alt me-1" aria-hidden="true"></i>Sign out
            </a>
        </div>
    </div>
</nav>

<div class="page-wrap">

    <!-- Flash messages -->
    <?php if ($flash_success): ?>
    <div class="alert alert-success alert-dismissible fade show rounded-3 mb-4" role="alert">
        <i class="fas fa-check-circle me-2"></i><?php echo e($flash_success); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>
    <?php if ($flash_error): ?>
    <div class="alert alert-danger alert-dismissible fade show rounded-3 mb-4" role="alert">
        <i class="fas fa-exclamation-circle me-2"></i><?php echo e($flash_error); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- LEFT: Compose -->
        <div class="col-lg-7">

            <!-- Step 1: Recipients -->
            <div class="card-custom mb-4">
                <div class="card-custom-header">
                    <span class="step-badge" aria-label="Step 1">1</span>
                    <h5 class="mb-0 fw-bold">Import Recipients</h5>
                </div>
                <div class="card-custom-body">
                    <!-- Tabs -->
                    <ul class="nav nav-tabs mb-3" id="recipientTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link active" id="tab-aadi" onclick="switchTab('aadi')" role="tab" aria-selected="true" aria-controls="panel-aadi">
                                <i class="fas fa-star me-1" aria-hidden="true"></i> AADi Members
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link" id="tab-sheet" onclick="switchTab('sheet')" role="tab" aria-selected="false" aria-controls="panel-sheet">
                                <i class="fab fa-google me-1" aria-hidden="true"></i> Custom Sheet
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link" id="tab-single" onclick="switchTab('single')" role="tab" aria-selected="false" aria-controls="panel-single">
                                <i class="fas fa-user-plus me-1" aria-hidden="true"></i> Add Single
                            </button>
                        </li>
                    </ul>

                    <!-- AADi Members Tab -->
                    <div id="panel-aadi" role="tabpanel" aria-labelledby="tab-aadi">
                        <div class="d-flex align-items-start justify-content-between gap-3">
                            <div>
                                <p class="text-muted small mb-1">Loads directly from the <strong>AADi Members Google Sheet</strong> — no URL needed.</p>
                                <p class="text-muted small mb-1">All columns become available as <code>{{placeholders}}</code> in your email body.</p>
                                <p class="text-muted small mb-0">
                                    <i class="fas fa-table me-1" aria-hidden="true"></i>
                                    <a href="https://docs.google.com/spreadsheets/d/1r4V1EbF2aYiZMaZlvgMh5miI5TeFIZW7innWzJo7h0o/edit?gid=0#gid=0" target="_blank" rel="noopener noreferrer" style="color:var(--primary);font-weight:600;">View sheet in Google Sheets</a>
                                </p>
                            </div>
                            <button type="button" class="btn btn-custom-primary btn-sm" id="btnLoadAadi" onclick="loadAadiSheet()" style="white-space:nowrap;">
                                <i class="fas fa-sync-alt me-1"></i> Load Members
                            </button>
                        </div>
                        <div id="aadiLoadingMsg" class="text-muted small mt-2" style="display:none;" aria-live="polite">
                            <i class="fas fa-spinner fa-spin me-1"></i> Fetching AADi Members sheet...
                        </div>
                    </div>

                    <!-- Custom Sheet Tab -->
                    <div id="panel-sheet" style="display:none;" role="tabpanel" aria-labelledby="tab-sheet">
                        <p class="text-muted small mb-1">Paste any Google Sheet URL below.</p>
                        <p class="text-muted small mb-3">The sheet must be shared as <strong>"Anyone with the link can view"</strong>. Column headers (e.g. <code>full_name</code>, <code>email</code>, <code>membership_id</code>, <code>phone</code>) automatically become <code>{{placeholders}}</code> in the email body.</p>
                        <label for="sheetUrl" class="form-label">Google Sheet URL</label>
                        <div class="d-flex gap-2">
                            <input type="url" id="sheetUrl" class="form-control" placeholder="https://docs.google.com/spreadsheets/d/..." aria-label="Google Sheet URL">
                            <button type="button" class="btn btn-custom-primary" id="btnLoadSheet" onclick="loadSheetRecipients()" style="white-space:nowrap;">
                                <i class="fas fa-sync-alt me-1"></i> Load
                            </button>
                        </div>
                        <div id="sheetLoadingMsg" class="text-muted small mt-2" style="display:none;" aria-live="polite">
                            <i class="fas fa-spinner fa-spin me-1"></i> Fetching sheet...
                        </div>
                    </div>

                    <!-- Single Recipient Tab -->
                    <div id="panel-single" style="display:none;" role="tabpanel" aria-labelledby="tab-single">
                        <p class="text-muted small mb-3">Manually add one recipient. Only <code>full_name</code> and <code>email</code> are available for single entries.</p>
                        <div class="row g-2">
                            <div class="col-md-5">
                                <label for="singleName" class="visually-hidden">Full Name</label>
                                <input type="text" id="singleName" class="form-control" placeholder="Full Name (e.g. Dr. Rajesh Sharma)" autocomplete="off">
                            </div>
                            <div class="col-md-5">
                                <label for="singleEmail" class="visually-hidden">Email address</label>
                                <input type="email" id="singleEmail" class="form-control" placeholder="Email address" autocomplete="off">
                            </div>
                            <div class="col-md-2">
                                <button type="button" class="btn btn-custom-primary w-100" id="btnAddSingle" onclick="addSingleRecipient()" aria-label="Add recipient">
                                    <i class="fas fa-plus" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Recipient list (shared) -->
                    <div id="recipientTable" class="mt-3" style="display:none;">
                        <div class="recipient-list-header">
                            <span class="recipient-count-label">
                                <i class="fas fa-users" aria-hidden="true"></i>
                                Recipients <span class="count-pill" id="recipientTableCount">0</span>
                            </span>
                            <div class="d-flex gap-2 align-items-center">
                                <label for="recipientSearch" class="visually-hidden">Search recipients</label>
                                <input type="search" id="recipientSearch" class="form-control form-control-sm" placeholder="Search..." oninput="filterRecipients()" aria-label="Search recipients">
                                <button type="button" class="btn btn-sm btn-outline-danger" onclick="clearRecipients()" aria-label="Clear all recipients">
                                    <i class="fas fa-times me-1" aria-hidden="true"></i>Clear
                                </button>
                            </div>
                        </div>
                        <div class="recipient-table-wrap">
                            <table class="table table-sm table-hover mb-0" style="font-size:0.82rem;">
                                <thead class="table-light sticky-top"><tr id="recipientTableHead"><th>#</th><th>Full Name</th><th>Email</th><th></th></tr></thead>
                                <tbody id="recipientTableBody"></tbody>
                            </table>
                        </div>
                        <div id="recipientSearchEmpty" style="display:none;">No recipients match your search. <button type="button" class="btn btn-link btn-sm p-0" onclick="clearSearch()">Clear search</button></div>
                    </div>
                </div>
            </div>

            <!-- Step 2: Subject -->
            <div class="card-custom mb-4">
                <div class="card-custom-header">
                    <span class="step-badge" aria-label="Step 2">2</span>
                    <h5 class="mb-0 fw-bold">Email Subject</h5>
                </div>
                <div class="card-custom-body">
                    <label for="emailSubject" class="visually-hidden">Email Subject</label>
                    <input type="text" id="emailSubject" class="form-control form-control-lg"
                        placeholder="e.g. Invitation | 2026"
                        value="Invitation | 2026">
                    <div class="text-muted small mt-2"><i class="fas fa-info-circle me-1" aria-hidden="true"></i> Use <code>{{full_name}}</code> or any loaded column placeholder to personalize the subject.</div>
                </div>
            </div>

            <!-- Step 3: Body -->
            <div class="card-custom mb-4">
                <div class="card-custom-header">
                    <span class="step-badge" aria-label="Step 3">3</span>
                    <h5 class="mb-0 fw-bold">Email Body</h5>
                </div>
                <div class="card-custom-body">
                    <div class="chip-area" id="chipArea">
                        <div class="chip-area-label"><i class="fas fa-tags me-1" aria-hidden="true"></i> Placeholders — click to insert at cursor</div>
                        <div id="placeholderChips" class="d-flex flex-wrap gap-1" role="group" aria-label="Available placeholders">
                            <button type="button" class="placeholder-chip" onclick="insertPlaceholder('full_name')">{{full_name}}</button>
                            <button type="button" class="placeholder-chip" onclick="insertPlaceholder('email')">{{email}}</button>
                        </div>
                    </div>
                    <div id="quillEditor"></div>
                    <input type="hidden" id="emailBody">
                </div>
            </div>

        </div>

        <!-- RIGHT: Preview + Send -->
        <div class="col-lg-5">

            <!-- Logo -->
            <div class="card-custom mb-4">
                <div class="card-custom-header">
                    <span class="section-icon"><i class="fas fa-cog" aria-hidden="true"></i></span>
                    <h5 class="mb-0 fw-bold">Email Settings</h5>
                    <div class="ms-auto d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="loadSettings()" title="Load saved settings">
                            <i class="fas fa-download me-1" aria-hidden="true"></i> Load
                        </button>
                        <button type="button" class="btn btn-sm btn-custom-primary" onclick="saveSettings()" title="Save current settings">
                            <i class="fas fa-save me-1" aria-hidden="true"></i> Save
                        </button>
                    </div>
                </div>
                <div class="card-custom-body">
                    <div class="mb-3">
                        <label for="senderName" class="form-label">Sender Name</label>
                        <input type="text" id="senderName" class="form-control" value="AADi Digital Team" placeholder="e.g. AADi Digital Team">
                        <div class="text-muted mt-1" style="font-size:0.75rem;">Shown as the sender name in recipients' inboxes</div>
                    </div>
                    <div class="mb-0">
                        <label for="logoUrl" class="form-label">Email Logo</label>
                        <div class="d-flex align-items-center gap-3 mb-2">
                            <img id="logoPreviewImg" src="<?php echo e(LOGO_URL); ?>" alt="Logo" style="height:50px;object-fit:contain;border-radius:8px;border:1px solid #e2e8f0;padding:4px;">
                        </div>
                        <input type="text" id="logoUrl" class="form-control form-control-sm" value="<?php echo e(LOGO_URL); ?>" placeholder="Logo URL">
                        <div class="text-muted mt-1" style="font-size:0.75rem;">Paste a different logo URL to override</div>
                    </div>
                </div>
            </div>

            <!-- Preview -->
            <div class="card-custom mb-4">
                <div class="card-custom-header">
                    <span class="section-icon"><i class="fas fa-eye" aria-hidden="true"></i></span>
                    <h5 class="mb-0 fw-bold">Preview</h5>
                </div>
                <div class="card-custom-body p-0">
                    <div class="p-3 border-bottom d-flex gap-2">
                        <button type="button" class="btn btn-outline-primary btn-sm w-100" onclick="previewEmail()">
                            <i class="fas fa-eye me-1" aria-hidden="true"></i> Generate Preview
                        </button>
                    </div>
                    <div id="previewContainer" style="height:400px;overflow:auto;background:#f4f6f9;">
                        <div class="d-flex align-items-center justify-content-center h-100 text-muted">
                            <div class="text-center">
                                <i class="fas fa-envelope-open fs-2 mb-2 d-block"></i>
                                <span class="small">Click "Generate Preview" to see the email</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Send -->
            <div class="card-custom">
                <div class="card-custom-header">
                    <span class="section-icon"><i class="fas fa-paper-plane" aria-hidden="true"></i></span>
                    <h5 class="mb-0 fw-bold">Send Campaign</h5>
                </div>
                <div class="card-custom-body">
                    <div id="sendReadyInfo" class="alert alert-info small py-2 mb-3" style="display:none;">
                        <i class="fas fa-info-circle me-1"></i>
                        Ready to send to <strong id="sendCount">0</strong> recipients via Microsoft Graph API.
                    </div>
                    <div id="progressSection" style="display:none;">
                        <div class="d-flex justify-content-between small fw-semibold mb-1">
                            <span>Sending...</span>
                            <span id="progressText">0 / 0</span>
                        </div>
                        <div class="progress mb-3" style="height:10px;border-radius:8px;">
                            <div id="progressBar" class="progress-bar bg-success progress-bar-striped progress-bar-animated" style="width:0%;"></div>
                        </div>
                        <div id="progressStatus" class="text-muted small mb-3"></div>
                        <button type="button" class="btn btn-outline-danger btn-sm w-100" onclick="cancelJob()">
                            <i class="fas fa-stop me-1" aria-hidden="true"></i> Cancel
                        </button>
                    </div>
                    <div id="sendDoneSection" style="display:none;">
                        <div class="alert alert-success mb-3">
                            <i class="fas fa-check-circle me-2"></i>
                            <strong id="sentCount">0</strong> emails sent successfully!
                        </div>
                        <div id="failedSection" style="display:none;">
                            <div class="alert alert-warning small">
                                <i class="fas fa-exclamation-triangle me-1"></i>
                                <strong id="failedCount">0</strong> failed — <a href="#" onclick="showFailed()">view details</a>
                            </div>
                        </div>
                        <button type="button" class="btn btn-outline-secondary w-100 btn-sm" onclick="resetForm()">
                            <i class="fas fa-redo me-1" aria-hidden="true"></i> Send Another Campaign
                        </button>
                    </div>
                    <button type="button" id="sendBtn" class="btn btn-send w-100 py-3" onclick="startCampaign()">
                        <i class="fas fa-paper-plane me-2" aria-hidden="true"></i> Send to All Recipients
                    </button>
                </div>
            </div>

        </div>
    </div>
</div> <!-- .page-wrap -->

<footer style="text-align:center;padding:20px 24px 28px;font-size:0.75rem;color:#94a3b8;">
    &copy; <?php echo date('Y'); ?> Association of Aesthetic Doctors of India &mdash; Internal Tool &nbsp;&middot;&nbsp;
    Designed &amp; Developed by
    <a href="https://s-sensemedia.com/" target="_blank" rel="noopener noreferrer" style="color:#0d9488;font-weight:600;text-decoration:none;" onmouseover="this.style.textDecoration='underline'" onmouseout="this.style.textDecoration='none'">S-Sense Media</a>
</footer>
<div class="modal fade" id="failedModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold text-danger"><i class="fas fa-exclamation-triangle me-2"></i>Failed Sends</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead class="table-light"><tr><th>Email</th><th>Error</th></tr></thead>
                        <tbody id="failedTableBody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>
<script>
// ── Quill Editor ─────────────────────────────────────────────────────────────
const quill = new Quill('#quillEditor', {
    theme: 'snow',
    placeholder: 'Write your email body here...',
    modules: {
        toolbar: [
            [{ header: [1, 2, 3, false] }],
            ['bold', 'italic', 'underline'],
            [{ color: [] }, { background: [] }],
            [{ list: 'ordered' }, { list: 'bullet' }],
            [{ align: [] }],
            ['link'],
            ['clean']
        ]
    }
});

// Pre-fill with CME invite
quill.clipboard.dangerouslyPasteHTML(`<p>Dear Dr. {{full_name}},</p>
<p><br></p>
<p><br></p>
<p>Please feel free to reach out to us at <a href="mailto:info@theaadi.org">info@theaadi.org</a>.</p>
<p><br></p>
<p>Warm regards,</p>
<p><strong>AADI Digital Team</strong></p>
<p>Association of Aesthetic Doctors of India (AADI)</p>
<p><a href="http://www.theaadi.org">www.theaadi.org</a></p>`);

// ── State ────────────────────────────────────────────────────────────────────
let recipients   = [];
let sheetColumns = [];
let currentJobId = null;
let pollInterval = null;

// ── Sheet Loaders ─────────────────────────────────────────────────────────────
function _handleSheetResponse(d) {
    if (d.status !== 'success') { showToast(d.message, 'error'); return; }
    recipients   = d.recipients;
    sheetColumns = d.columns || [];
    renderRecipientTable();
    renderPlaceholderChips();
    if (d.errors && d.errors.length) showToast(d.errors.length + ' rows skipped (invalid email)', 'warning');
    else showToast(d.message, 'success');
}

function loadAadiSheet() {
    const btn = document.getElementById('btnLoadAadi');
    btn.disabled = true;
    document.getElementById('aadiLoadingMsg').style.display = 'block';
    const fd = new FormData();
    fd.append('action', 'load_aadi_sheet');
    fetch('', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => { _handleSheetResponse(d); })
        .catch(() => { showToast('Failed to fetch AADi sheet.', 'error'); })
        .finally(() => { btn.disabled = false; document.getElementById('aadiLoadingMsg').style.display = 'none'; });
}

function loadSheetRecipients() {
    const url = document.getElementById('sheetUrl').value.trim();
    if (!url) { showToast('Please enter a Google Sheet URL.', 'error'); return; }
    const btn = document.getElementById('btnLoadSheet');
    btn.disabled = true;
    document.getElementById('sheetLoadingMsg').style.display = 'block';
    const fd = new FormData();
    fd.append('action', 'load_sheet');
    fd.append('sheet_url', url);
    fetch('', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => { _handleSheetResponse(d); })
        .catch(() => { showToast('Failed to fetch sheet.', 'error'); })
        .finally(() => { btn.disabled = false; document.getElementById('sheetLoadingMsg').style.display = 'none'; });
}

// ── Placeholder Chips ─────────────────────────────────────────────────────────
function renderPlaceholderChips() {
    const cols = sheetColumns.length ? sheetColumns : ['full_name', 'email'];
    const container = document.getElementById('placeholderChips');
    container.innerHTML = cols.map(c =>
        `<button type="button" class="placeholder-chip" onclick="insertPlaceholder('${c}')">{{${c}}}</button>`
    ).join('');
    container.querySelectorAll('.placeholder-chip').forEach(chip => {
        chip.classList.add('chip-new');
        setTimeout(() => chip.classList.remove('chip-new'), 600);
    });
}

function insertPlaceholder(key) {
    const range = quill.getSelection(true);
    quill.insertText(range.index, `{{${key}}}`);
    quill.setSelection(range.index + key.length + 4);
}

// ── Recipient Table ───────────────────────────────────────────────────────────
function renderRecipientTable() {
    const cols  = sheetColumns.length ? sheetColumns : ['full_name', 'email'];
    const head  = document.getElementById('recipientTableHead');
    head.innerHTML = '<th>#</th>' + cols.map(c => `<th>${c.replace(/_/g,' ')}</th>`).join('') + '<th></th>';

    const tbody = document.getElementById('recipientTableBody');
    tbody.innerHTML = recipients.map((r, i) =>
        `<tr><td class="text-muted" style="width:32px;">${i+1}</td>` +
        cols.map(c => `<td><input type="text" class="form-control form-control-sm border-0 bg-transparent" value="${(r[c]||'').replace(/"/g,'&quot;')}" onchange="recipients[${i}]['${c}']=this.value" placeholder="${c}"></td>`).join('') +
        `<td style="width:40px;"><button class="btn btn-sm btn-link text-danger p-0" onclick="removeRecipient(${i})"><i class="fas fa-times"></i></button></td></tr>`
    ).join('');

    document.getElementById('recipientTableCount').textContent = recipients.length;
    document.getElementById('recipientTable').style.display    = recipients.length ? 'block' : 'none';
    document.getElementById('recipientCount').textContent  = recipients.length;
    document.getElementById('sendCount').textContent       = recipients.length;
    document.getElementById('sendReadyInfo').style.display = recipients.length ? 'block' : 'none';
    document.getElementById('recipientBadge').classList.toggle('badge-hidden', !recipients.length);
}

function removeRecipient(idx) { recipients.splice(idx, 1); renderRecipientTable(); }

function clearRecipients() {
    recipients = []; sheetColumns = [];
    document.getElementById('recipientTable').style.display = 'none';
    document.getElementById('recipientBadge').classList.add('badge-hidden');
    document.getElementById('sendReadyInfo').style.display  = 'none';
    renderPlaceholderChips();
}

function filterRecipients() {
    const q = document.getElementById('recipientSearch').value.toLowerCase();
    const rows = document.getElementById('recipientTableBody').querySelectorAll('tr');
    let visible = 0;
    rows.forEach(row => {
        const match = [...row.querySelectorAll('input')].map(i => i.value).join(' ').toLowerCase().includes(q);
        row.style.display = match ? '' : 'none';
        if (match) visible++;
    });
    document.getElementById('recipientSearchEmpty').style.display = (!q || visible) ? 'none' : 'block';
}

function clearSearch() {
    document.getElementById('recipientSearch').value = '';
    filterRecipients();
}

// ── Preview ──────────────────────────────────────────────────────────────────
function previewEmail() {
    const body   = quill.root.innerHTML;
    const logo   = document.getElementById('logoUrl').value;
    const sample = recipients.length ? recipients[0] : { full_name: 'Dr. Rajesh Sharma', email: 'sample@example.com' };
    const fd     = new FormData();
    fd.append('action', 'preview');
    fd.append('body', body);
    fd.append('logo', logo);
    fd.append('sample', JSON.stringify(sample));
    fetch('', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.status !== 'success') { showToast('Preview failed.', 'error'); return; }
            const iframe = document.createElement('iframe');
            iframe.style.cssText = 'width:100%;height:400px;border:none;';
            const container = document.getElementById('previewContainer');
            container.innerHTML = '';
            container.appendChild(iframe);
            iframe.contentDocument.open();
            iframe.contentDocument.write(d.html);
            iframe.contentDocument.close();
        });
}

// ── Send Campaign ────────────────────────────────────────────────────────────
function startCampaign() {
    if (!recipients.length) { showToast('Please import recipients first.', 'error'); return; }
    const subject = document.getElementById('emailSubject').value.trim();
    if (!subject) { showToast('Please enter a subject.', 'error'); return; }
    const body = quill.root.innerHTML.trim();
    if (!body || body === '<p><br></p>') { showToast('Please write the email body.', 'error'); return; }

    Swal.fire({
        title: 'Send Campaign?',
        text: `This will send emails to ${recipients.length} recipients. This cannot be undone.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#0d9488',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Yes, Send!'
    }).then(result => {
        if (!result.isConfirmed) return;
        const fd = new FormData();
        fd.append('action', 'start_job');
        fd.append('subject', subject);
        fd.append('body', body);
        fd.append('logo', document.getElementById('logoUrl').value);
        fd.append('sender_name', document.getElementById('senderName').value.trim() || 'AADi Digital Team');
        fd.append('targets', JSON.stringify(recipients));
        fetch('', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                if (d.status !== 'success') { showToast(d.message, 'error'); return; }
                currentJobId = d.job_id;
                document.getElementById('sendBtn').style.display = 'none';
                document.getElementById('progressSection').style.display = 'block';
                document.getElementById('sendReadyInfo').style.display = 'none';
                pollProgress(d.total);
            });
    });
}

function pollProgress(total) {
    // Guard: clear any existing interval before starting a new one
    clearInterval(pollInterval);
    pollInterval = null;

    let consecutiveErrors = 0;
    const MAX_ERRORS = 5;

    pollInterval = setInterval(() => {
        const fd = new FormData();
        fd.append('action', 'job_progress');
        fd.append('job_id', currentJobId);
        fetch('', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                consecutiveErrors = 0; // reset on any successful response
                const sent = d.sent  || 0;
                const tot  = d.total || total;
                const pct  = tot > 0 ? Math.round((sent / tot) * 100) : 0;
                document.getElementById('progressBar').style.width = pct + '%';
                document.getElementById('progressText').textContent = sent + ' / ' + tot;
                document.getElementById('progressStatus').textContent = d.cancelled ? 'Cancelled.' : `Sending\u2026 ${pct}% complete`;
                if (d.done || d.cancelled) {
                    clearInterval(pollInterval);
                    pollInterval = null;
                    document.getElementById('progressSection').style.display = 'none';
                    document.getElementById('sendDoneSection').style.display = 'block';
                    document.getElementById('sentCount').textContent = sent;
                    if (d.failed && d.failed.length) {
                        document.getElementById('failedSection').style.display = 'block';
                        document.getElementById('failedCount').textContent = d.failed.length;
                        window._failedList = d.failed;
                    }
                }
            })
            .catch(() => {
                consecutiveErrors++;
                document.getElementById('progressStatus').textContent =
                    `Connection issue \u2014 retrying\u2026 (${consecutiveErrors}/${MAX_ERRORS})`;
                if (consecutiveErrors >= MAX_ERRORS) {
                    clearInterval(pollInterval);
                    pollInterval = null;
                    _showPollingStuck();
                }
            });
    }, 1000);
}

function _showPollingStuck() {
    const status = document.getElementById('progressStatus');
    status.innerHTML =
        'Could not confirm campaign status after several attempts. ' +
        'The campaign may still be running in the background. ' +
        '<button type="button" class="btn btn-sm btn-outline-primary ms-2" id="btnResumeMonitor" onclick="_resumeMonitoring()">Resume Monitoring</button>';
}

function _resumeMonitoring() {
    const btn = document.getElementById('btnResumeMonitor');
    if (btn) btn.remove();
    const total = parseInt(document.getElementById('progressText').textContent.split('/')[1]) || 0;
    pollProgress(total);
}

function cancelJob() {
    if (!currentJobId) return;
    const fd = new FormData();
    fd.append('action', 'cancel_job');
    fd.append('job_id', currentJobId);
    fetch('', { method: 'POST', body: fd });
}

function showFailed() {
    const tbody = document.getElementById('failedTableBody');
    tbody.innerHTML = (window._failedList || []).map(f =>
        `<tr><td>${f.email}</td><td class="text-danger small">${f.error}</td></tr>`
    ).join('');
    new bootstrap.Modal(document.getElementById('failedModal')).show();
}

function resetForm() {
    currentJobId = null;
    document.getElementById('sendBtn').style.display = 'block';
    document.getElementById('sendDoneSection').style.display = 'none';
    document.getElementById('failedSection').style.display = 'none';
    document.getElementById('progressBar').style.width = '0%';
}

// ── Tab Switching ─────────────────────────────────────────────────────────────
function switchTab(tab) {
    ['aadi','sheet','single'].forEach(t => {
        document.getElementById('panel-' + t).style.display = tab === t ? 'block' : 'none';
        const btn = document.getElementById('tab-' + t);
        btn.classList.toggle('active', tab === t);
        btn.setAttribute('aria-selected', tab === t ? 'true' : 'false');
    });
}

function addSingleRecipient() {
    const name  = document.getElementById('singleName').value.trim();
    const email = document.getElementById('singleEmail').value.trim();
    if (!email || !email.includes('@')) { showToast('Enter a valid email address.', 'error'); return; }
    if (recipients.find(r => r.email === email)) { showToast('This email is already in the list.', 'warning'); return; }
    recipients.push({ full_name: name, email });
    if (!sheetColumns.length) sheetColumns = ['full_name', 'email'];
    renderRecipientTable();
    renderPlaceholderChips();
    document.getElementById('singleName').value  = '';
    document.getElementById('singleEmail').value = '';
    showToast('Recipient added.', 'success');
}

// Enter key on Add Single inputs
['singleName','singleEmail'].forEach(id =>
    document.getElementById(id)?.addEventListener('keydown', e => { if (e.key === 'Enter') addSingleRecipient(); })
);


// ── Save / Load Settings ───────────────────────────────────────────────────────────────
function saveSettings() {
    const fd = new FormData();
    fd.append('action',      'save_settings');
    fd.append('sender_name', document.getElementById('senderName').value.trim());
    fd.append('logo_url',    document.getElementById('logoUrl').value.trim());
    fd.append('subject',     document.getElementById('emailSubject').value.trim());
    fd.append('body',        quill.root.innerHTML);
    fd.append('sheet_url',   document.getElementById('sheetUrl').value.trim());
    fetch('', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => showToast(d.status === 'success' ? 'Settings saved!' : d.message, d.status === 'success' ? 'success' : 'error'));
}

function loadSettings() {
    const fd = new FormData();
    fd.append('action', 'load_settings');
    fetch('', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (!d.settings) { showToast('No saved settings found.', 'warning'); return; }
            const s = d.settings;
            if (s.sender_name) document.getElementById('senderName').value      = s.sender_name;
            if (s.logo_url)    document.getElementById('logoUrl').value         = s.logo_url;
            if (s.subject)     document.getElementById('emailSubject').value    = s.subject;
            if (s.body)        quill.clipboard.dangerouslyPasteHTML(s.body);
            if (s.sheet_url)   document.getElementById('sheetUrl').value        = s.sheet_url;
            showToast('Settings loaded.', 'success');
        });
}

// Auto-load saved settings on page start
document.addEventListener('DOMContentLoaded', () => {
    const fd = new FormData();
    fd.append('action', 'load_settings');
    fetch('', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (!d.settings) return;
            const s = d.settings;
            if (s.sender_name) document.getElementById('senderName').value      = s.sender_name;
            if (s.logo_url)    document.getElementById('logoUrl').value         = s.logo_url;
            if (s.subject)     document.getElementById('emailSubject').value    = s.subject;
            if (s.body)        quill.clipboard.dangerouslyPasteHTML(s.body);
            if (s.sheet_url)   document.getElementById('sheetUrl').value        = s.sheet_url;
        });
});

// ── Toast ────────────────────────────────────────────────────────────────────
function showToast(msg, type = 'info') {
    const colors = { success: '#0d9488', error: '#ef4444', warning: '#f59e0b', info: '#3b82f6' };
    const icons  = { success: 'check-circle', error: 'times-circle', warning: 'exclamation-triangle', info: 'info-circle' };
    const toast  = document.createElement('div');
    toast.className = 'toast-notification';
    toast.style.cssText = `position:fixed;bottom:24px;right:24px;background:${colors[type]};color:#fff;padding:12px 20px;border-radius:10px;font-size:0.875rem;font-weight:500;z-index:9999;display:flex;align-items:center;gap:10px;box-shadow:0 4px 20px rgba(0,0,0,0.15);animation:slideIn .3s ease;max-width:360px;`;
    toast.innerHTML = `<i class="fas fa-${icons[type]}"></i><span>${msg}</span>`;
    document.body.appendChild(toast);
    setTimeout(() => { toast.style.opacity = '0'; toast.style.transition = 'opacity .3s'; setTimeout(() => toast.remove(), 300); }, 3500);
}
</script>
</body>
</html>
