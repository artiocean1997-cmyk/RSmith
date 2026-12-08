<?php
/**
 * Follow-Up — Restore soft-deleted (redirect + optional AJAX)
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/followup_helper.php';
require_once __DIR__ . '/../includes/inquiry_helper.php';

requireLogin();
requireAccess('inquiry', 'delete');
ensureInquiryTables();

$ajax = isset($_GET['ajax']) && (string) $_GET['ajax'] === '1';
$id = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($_POST['id'] ?? 0);

if ($id <= 0) {
    if ($ajax) {
        jsonResponse(['ok' => false, 'message' => 'Invalid follow-up.'], 400);
    }
    header('Location: ' . app_url('inquiry/followups.php?record_status=inactive&msg=error'));
    exit;
}

$conn = getDBConnection();
$res = $conn->query(
    'SELECT id, inquiry_id, status FROM inquiry_follow_ups WHERE id = ' . (int) $id . ' LIMIT 1'
);
$fu = $res ? $res->fetch_assoc() : null;

$ok = false;
if ($fu) {
    $inq = getInquiryRow((int) ($fu['inquiry_id'] ?? 0));
    if ($inq && canAccessInquiryRecord($inq)) {
        $ok = restoreFollowUp($id, (int) ($_SESSION['user_id'] ?? 0));
    }
}

if ($ajax) {
    jsonResponse([
        'ok' => $ok,
        'message' => $ok ? 'Follow-up restored.' : 'Restore failed.',
    ], $ok ? 200 : 500);
}

header('Location: ' . app_url(
    'inquiry/followups.php?record_status=' . ($ok ? 'active' : 'inactive')
    . '&msg=' . ($ok ? 'restored' : 'error')
));
exit;
