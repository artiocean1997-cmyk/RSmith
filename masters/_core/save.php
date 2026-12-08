<?php
/**
 * Masters PHP Core — Save (AJAX + redirect)
 */
require_once __DIR__ . '/bootstrap.php';

$ajax = isAjaxRequest();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($ajax) {
        jsonResponse(['ok' => false, 'message' => 'Invalid request method.'], 405);
    }
    header('Location: ' . $masterListUrl);
    exit;
}

$id = (int) ($_POST['id'] ?? 0);
requireAccess('masters', $id > 0 ? 'edit' : 'add');

if ($id > 0) {
    $existing = getMasterRow($master['table'], $id);
    if (!$existing || !dbIsStatusActive($existing['status'] ?? 1)) {
        if ($ajax) {
            jsonResponse(['ok' => false, 'message' => 'Record is deleted. Restore it first.'], 422);
        }
        header('Location: ' . $masterListUrl);
        exit;
    }
}

$data = collectMasterPostData($master, $_POST);

// Auto-fill gst_rate from product_tax_id for products master
if (!empty($data['product_tax_id'])) {
    $conn = getDBConnection();
    $taxRow = $conn->query("SELECT rate FROM master_product_tax WHERE id = " . (int) $data['product_tax_id'])->fetch_assoc();
    $data['gst_rate'] = $taxRow ? (float) $taxRow['rate'] : 0;
}

$error = validateMasterData($master, $data);

if ($error !== '') {
    if ($ajax) {
        jsonResponse(['ok' => false, 'message' => $error], 422);
    }
    die(htmlspecialchars($error) . ' <a href="javascript:history.back()">Go Back</a>');
}

$result = saveMasterRow($master, $data, $id);

if (!$result['ok']) {
    $msg = 'Save failed: ' . ($result['error'] ?: 'Unknown error');
    if ($ajax) {
        jsonResponse(['ok' => false, 'message' => $msg], 500);
    }
    die(htmlspecialchars($msg) . ' <a href="javascript:history.back()">Go Back</a>');
}

if (($master['key'] ?? '') === 'products' && function_exists('saveProductVariantsGrid')) {
    saveProductVariantsGrid(getDBConnection(), (int) ($result['id'] ?? 0), $_POST);
}

$msgKey = $id > 0 ? 'updated' : 'added';
$msgText = $id > 0
    ? ($master['singular'] . ' updated successfully.')
    : ($master['singular'] . ' added successfully.');
$redirect = $masterListUrl . '?msg=' . $msgKey;

if ($ajax) {
    jsonResponse([
        'ok'       => true,
        'message'  => $msgText,
        'id'       => (int) ($result['id'] ?? 0),
        'redirect' => $redirect,
    ]);
}

header('Location: ' . $redirect);
exit;
