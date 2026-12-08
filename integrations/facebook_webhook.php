<?php
/**
 * Facebook Lead Ads webhook receiver.
 * Meta → Webhooks → Page → leadgen subscribe to this URL.
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/dbsync.php';
require_once __DIR__ . '/../includes/third_party_helper.php';

$conn = getDBConnection();
syncDatabase($conn, false);
$settings = thirdPartyGetSettings('facebook', $conn);
$extra = thirdPartyParseExtra($settings['extra_config'] ?? '');
$verifyToken = trim((string) ($extra['verify_token'] ?? ''));

// Hub verification (GET)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $mode = (string) ($_GET['hub_mode'] ?? $_GET['hub.mode'] ?? '');
    $token = (string) ($_GET['hub_verify_token'] ?? $_GET['hub.verify_token'] ?? '');
    $challenge = (string) ($_GET['hub_challenge'] ?? $_GET['hub.challenge'] ?? '');
    if ($mode === 'subscribe' && $verifyToken !== '' && hash_equals($verifyToken, $token)) {
        header('Content-Type: text/plain; charset=utf-8');
        echo $challenge;
        exit;
    }
    http_response_code(403);
    echo 'Forbidden';
    exit;
}

// Event receive (POST)
$runId = thirdPartyNewRunId();
$raw = file_get_contents('php://input');
$payload = json_decode((string) $raw, true);
if (!is_array($payload)) {
    thirdPartyLog('facebook', 'webhook_receive', 'Invalid JSON payload.', 'error', [], $runId, $conn);
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Invalid JSON']);
    exit;
}

thirdPartyLog('facebook', 'webhook_receive', 'Webhook payload received.', 'info', [
    'object' => (string) ($payload['object'] ?? ''),
    'entries' => is_array($payload['entry'] ?? null) ? count($payload['entry']) : 0,
], $runId, $conn);

if (empty($settings['is_enabled'])) {
    thirdPartyLog('facebook', 'webhook_receive', 'Ignored — Facebook integration disabled.', 'warning', [], $runId, $conn);
    http_response_code(200);
    echo json_encode(['ok' => true, 'message' => 'Ignored — Facebook integration disabled']);
    exit;
}

$imported = 0;
$skipped = 0;
$errors = [];

$entries = is_array($payload['entry'] ?? null) ? $payload['entry'] : [];
foreach ($entries as $entry) {
    $changes = is_array($entry['changes'] ?? null) ? $entry['changes'] : [];
    foreach ($changes as $change) {
        $field = (string) ($change['field'] ?? '');
        if ($field !== 'leadgen') {
            continue;
        }
        $value = is_array($change['value'] ?? null) ? $change['value'] : [];
        $leadgenId = trim((string) ($value['leadgen_id'] ?? ''));
        if ($leadgenId === '') {
            continue;
        }
        $r = thirdPartyImportFacebookLeadgen($leadgenId, $conn, $runId);
        if (!empty($r['skipped'])) {
            $skipped++;
        } elseif (!empty($r['ok'])) {
            $imported++;
        } else {
            $errors[] = (string) ($r['message'] ?? $r['reason'] ?? 'error');
        }
    }
}

thirdPartyLog('facebook', 'webhook_complete', "Webhook done — imported {$imported}, skipped {$skipped}.", empty($errors) ? 'success' : 'warning', [
    'imported' => $imported,
    'skipped' => $skipped,
    'errors' => count($errors),
], $runId, $conn);

http_response_code(200);
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'ok' => true,
    'imported' => $imported,
    'skipped' => $skipped,
    'errors' => $errors,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
