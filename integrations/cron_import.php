<?php
/**
 * Cron importer for third-party pull integrations.
 *
 * All enabled platforms:
 *   /integrations/cron_import.php?token=CRON_TOKEN
 *
 * One platform:
 *   /integrations/cron_import.php?token=CRON_TOKEN&platform=indiamart
 *
 * CLI:
 *   php integrations/cron_import.php
 *   php integrations/cron_import.php --platform=tradeindia --force
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/dbsync.php';
require_once __DIR__ . '/../includes/third_party_helper.php';

$isCli = (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg');
$force = false;
$platform = '';
$token = '';

if ($isCli) {
    foreach (($argv ?? []) as $arg) {
        if ($arg === '--force' || $arg === '-f') {
            $force = true;
        }
        if (strpos($arg, '--platform=') === 0) {
            $platform = substr($arg, 11);
        }
    }
} else {
    header('Content-Type: application/json; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    $force = !empty($_GET['force']);
    $platform = strtolower(trim((string) ($_GET['platform'] ?? '')));
    $token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
}

$conn = getDBConnection();
syncDatabase($conn, false);
$expected = thirdPartyEnsureCronToken($conn);

if (!$isCli) {
    if ($token === '' || !hash_equals($expected, $token)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Invalid or missing cron token.']);
        exit;
    }
}

$opts = ['force' => $force];
if ($platform !== '' && thirdPartyIsValid($platform)) {
    $result = thirdPartyRunImport($platform, $opts);
} else {
    $result = thirdPartyRunAllEnabled($opts);
}

if (!$isCli && empty($result['ok'])) {
    http_response_code(400);
}

echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
if ($isCli) {
    echo PHP_EOL;
}
exit;
