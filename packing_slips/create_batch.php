<?php
/**
 * Start packing-slip create queue for multiple dispatches (different sales orders).
 * Same-order multi-select is rejected.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/_disabled_guard.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/dispatch_helper.php';
require_once __DIR__ . '/../includes/packing_slip_helper.php';

requireLogin();
requireAccess('packing_slips', 'add');
ensurePackingSlipTables();
ensureDispatchTables();

$ids = [];
if (!empty($_POST['dispatch_ids']) && is_array($_POST['dispatch_ids'])) {
    foreach ($_POST['dispatch_ids'] as $raw) {
        $id = (int) $raw;
        if ($id > 0) {
            $ids[] = $id;
        }
    }
} elseif (!empty($_GET['dispatch_ids'])) {
    foreach (explode(',', (string) $_GET['dispatch_ids']) as $raw) {
        $id = (int) trim($raw);
        if ($id > 0) {
            $ids[] = $id;
        }
    }
}
$ids = array_values(array_unique($ids));

if ($ids === []) {
    $_SESSION['dispatch_toast_error'] = 'Please select at least one dispatch.';
    header('Location: ' . app_url('dispatch/index.php'));
    exit;
}

$conn = getDBConnection();
$rows = [];
$soIds = [];
foreach ($ids as $id) {
    $row = getDispatchRow($id);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0) || !canAccessDispatchRecord($row)) {
        continue;
    }
    $psRes = $conn->query(
        "SELECT id FROM packing_slips WHERE dispatch_id = {$id} AND status = 'active' LIMIT 1"
    );
    if ($psRes && $psRes->num_rows > 0) {
        continue; // already has packing slip
    }
    $soId = (int) ($row['sales_order_id'] ?? 0);
    $rows[] = ['id' => $id, 'so_id' => $soId];
    $soIds[$soId] = true;
}

if ($rows === []) {
    $_SESSION['dispatch_toast_error'] = 'No valid dispatch selected for packing slip.';
    header('Location: ' . app_url('dispatch/index.php'));
    exit;
}

$uniqueSo = array_keys($soIds);
if (count($rows) > 1 && count($uniqueSo) === 1) {
    // Same order, multiple dispatches → do not create
    $_SESSION['dispatch_toast_error'] = 'Please select only one dispatch.';
    header('Location: ' . app_url('dispatch/index.php'));
    exit;
}

// One dispatch → normal create form
if (count($rows) === 1) {
    unset($_SESSION['ps_dispatch_queue']);
    header('Location: ' . app_url('packing_slips/add.php?dispatch_id=' . (int) $rows[0]['id']));
    exit;
}

// Different orders → queue: create slip one-by-one (multiple slips)
$queue = array_map(static function ($r) {
    return (int) $r['id'];
}, $rows);
$first = array_shift($queue);
$_SESSION['ps_dispatch_queue'] = $queue;
$_SESSION['dispatch_toast_success'] = 'Creating packing slips for ' . (count($queue) + 1) . ' dispatches (different orders).';
header('Location: ' . app_url('packing_slips/add.php?dispatch_id=' . (int) $first));
exit;
