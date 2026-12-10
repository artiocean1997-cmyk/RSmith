<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/_disabled_guard.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/packing_slip_helper.php';

requireLogin();
ensurePackingSlipTables();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . app_url('packing_slips/index.php'));
    exit;
}
$id = (int) ($_POST['id'] ?? 0);
if ($id > 0) {
    requireAccess('packing_slips', 'edit');
    $existing = getPackingSlipRow($id);
    if (!$existing || !canAccessPackingSlipRecord($existing) || !dbIsStatusActive($existing['status'] ?? 0)) {
        header('Location: ' . app_url('packing_slips/index.php'));
        exit;
    }
} else {
    requireAccess('packing_slips', 'add');
}
$result = savePackingSlip($_POST, $id, (int) ($_SESSION['user_id'] ?? 0));
if (!$result['ok']) {
    $_SESSION['packing_slips_form_error'] = (string) ($result['error'] ?? 'Save failed.');
    $_SESSION['packing_slips_form_flash'] = $_POST;
    if ($id > 0) {
        $redir = app_url('packing_slips/edit.php?id=' . $id);
    } else {
        $dispatchId = (int) ($_POST['dispatch_id'] ?? 0);
        $redir = app_url('packing_slips/add.php' . ($dispatchId > 0 ? ('?dispatch_id=' . $dispatchId) : ''));
    }
    header('Location: ' . $redir);
    exit;
}
// Multi-dispatch queue (different sales orders): continue next packing slip
if ($id <= 0 && !empty($_SESSION['ps_dispatch_queue']) && is_array($_SESSION['ps_dispatch_queue'])) {
    $queue = array_values(array_filter(array_map('intval', $_SESSION['ps_dispatch_queue'])));
    if ($queue !== []) {
        $next = array_shift($queue);
        $_SESSION['ps_dispatch_queue'] = $queue;
        $_SESSION['packing_slips_form_notice'] = 'Packing slip saved. Continue next dispatch.';
        header('Location: ' . app_url('packing_slips/add.php?dispatch_id=' . (int) $next));
        exit;
    }
    unset($_SESSION['ps_dispatch_queue']);
}
$msg = $id > 0 ? 'updated' : 'added';
header('Location: ' . app_url('packing_slips/index.php?msg=' . $msg));
exit;
