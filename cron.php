<?php
// cron.php - WhatsApp notification checker (call via cron job every 30 seconds or 1 minute)
// Usage: php cron.php
// Or via web: curl https://yourdomain.com/cron.php (setup in hosting cron job)

require_once __DIR__ . '/lib/functions.php';

// Prevent web access if not from cron (optional security)
$isCli = php_sapi_name() === 'cli';
$isCronHeader = isset($_SERVER['HTTP_X_CRON']) || isset($_GET['cron_key']);

if (!$isCli && !$isCronHeader) {
    http_response_code(403);
    echo "Forbidden: CLI or cron access only";
    exit;
}

checkConnectionChanges();

if ($isCli) {
    echo "[" . date('Y-m-d H:i:s') . "] WhatsApp check completed\n";
} else {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'ok', 'time' => date('Y-m-d H:i:s')]);
}