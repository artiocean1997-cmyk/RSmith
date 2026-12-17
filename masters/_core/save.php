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
requireAccessMenu($masterKey, $id > 0 ? 'edit' : 'add');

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

$conn = getDBConnection();

// Expense subcategory — normalize type-specific amounts
if (($master['key'] ?? '') === 'expense_subcategories') {
    $etype = strtolower(trim((string) ($data['expense_type'] ?? 'general')));
    if (!in_array($etype, ['general', 'kilometer', 'food'], true)) {
        $etype = 'general';
    }
    $data['expense_type'] = $etype;
    $data['is_image_required'] = !empty($data['is_image_required']) ? 1 : 0;
    if ($etype === 'general') {
        $data['per_km_rate'] = 0;
        $data['fix_amount'] = 0;
    } elseif ($etype === 'kilometer') {
        $data['min_amount'] = 0;
        $data['max_amount'] = 0;
        $data['fix_amount'] = 0;
    } else { // food
        $data['min_amount'] = 0;
        $data['max_amount'] = 0;
        $data['per_km_rate'] = 0;
    }
}

if (($master['key'] ?? '') === 'sales_statuses') {
    $ssCols = function_exists('dbTableColumns') ? dbTableColumns($conn, $master['table']) : [];
    if (!in_array('sales_type', $ssCols, true)) {
        @$conn->query("ALTER TABLE `{$master['table']}` ADD COLUMN sales_type VARCHAR(30) DEFAULT 'order'");
    }
}

// Auto-fill gst_rate from product_tax_id for products master
if (!empty($data['product_tax_id'])) {
    $taxRow = $conn->query("SELECT rate FROM master_product_tax WHERE id = " . (int) $data['product_tax_id'])->fetch_assoc();
    $data['gst_rate'] = $taxRow ? (float) $taxRow['rate'] : 0;
}

// Sync order unit → display_unit_id + legacy `unit` text (SO/quotation use this)
if (($master['key'] ?? '') === 'products' && !empty($data['order_unit_id'])) {
    $orderUnitId = (int) $data['order_unit_id'];
    $data['display_unit_id'] = $orderUnitId;
    $uRes = $conn->query('SELECT name FROM master_units WHERE id = ' . $orderUnitId . " AND status = 'active' LIMIT 1");
    if ($uRes && ($uRow = $uRes->fetch_assoc())) {
        $data['unit'] = trim((string) ($uRow['name'] ?? ''));
    }
}

// Product attachment upload (no company field)
foreach ($master['fields'] as $field) {
    if (($field['type'] ?? '') !== 'file') {
        continue;
    }
    $fname = (string) ($field['name'] ?? '');
    if ($fname === '' || empty($_FILES[$fname]) || !is_array($_FILES[$fname])) {
        continue;
    }
    $file = $_FILES[$fname];
    if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        continue;
    }
    if ((int) ($file['error'] ?? 0) !== UPLOAD_ERR_OK) {
        $error = 'Attachment upload failed.';
        if ($ajax) {
            jsonResponse(['ok' => false, 'message' => $error], 422);
        }
        die(htmlspecialchars($error));
    }
    $orig = (string) ($file['name'] ?? '');
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
    if (!empty($field['allowed_ext']) && is_array($field['allowed_ext'])) {
        $allowed = array_values(array_filter(array_map(static function ($e) {
            return strtolower(ltrim((string) $e, '.'));
        }, $field['allowed_ext'])));
    }
    if ($allowed === []) {
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    }
    if ($ext === '' || !in_array($ext, $allowed, true)) {
        $error = 'Only image files allowed. Use: ' . strtoupper(implode(', ', $allowed));
        if ($ajax) {
            jsonResponse(['ok' => false, 'message' => $error], 422);
        }
        die(htmlspecialchars($error));
    }
    $uploadMod = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($master['upload_module'] ?? ($master['key'] ?? 'products'))));
    if ($uploadMod === '') {
        $uploadMod = 'products';
    }
    $dirRel = function_exists('crmModuleUploadRel') ? crmModuleUploadRel($uploadMod) : ('uploads/' . $uploadMod);
    $dirAbs = function_exists('crmModuleUploadDir')
        ? rtrim(crmModuleUploadDir($uploadMod), '/\\')
        : (__DIR__ . '/../../' . $dirRel);
    if (!is_dir($dirAbs)) {
        @mkdir($dirAbs, 0775, true);
    }
    $prefix = substr($uploadMod, 0, 12);
    $baseName = $prefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4));
    $savedExt = crmSaveUploadedFileAsWebp((string) $file['tmp_name'], $dirAbs . '/' . $baseName, $ext);
    if ($savedExt === false) {
        $error = 'Could not save attachment.';
        if ($ajax) {
            jsonResponse(['ok' => false, 'message' => $error], 500);
        }
        die(htmlspecialchars($error));
    }
    if ($id > 0) {
        $connTmp = function_exists('getDBConnection') ? getDBConnection() : null;
        if ($connTmp) {
            $oldCol = preg_replace('/[^a-z0-9_]/', '', $fname);
            $oldRes = @$connTmp->query("SELECT `{$oldCol}` FROM `{$master['table']}` WHERE id = " . (int) $id . " LIMIT 1");
            if ($oldRes && ($oldRow = $oldRes->fetch_assoc())) {
                $oldRel = ltrim(trim((string) ($oldRow[$oldCol] ?? '')), '/');
                if ($oldRel !== '' && $oldRel !== ($dirRel . '/' . $baseName . $savedExt)) {
                    $oldAbs = __DIR__ . '/../../' . $oldRel;
                    if (is_file($oldAbs)) {
                        @unlink($oldAbs);
                    }
                }
            }
        }
    }
    $data[$fname] = $dirRel . '/' . $baseName . $savedExt;
}

$error = validateMasterData($master, $data, $id);
if ($error === '' && ($master['key'] ?? '') === 'products') {
    $error = validateProductVariantsGrid($_POST);
}
if ($error === '' && ($master['key'] ?? '') === 'expense_subcategories') {
    $empIds = $_POST['employee_ids'] ?? [];
    if (!is_array($empIds)) {
        $empIds = $empIds !== '' && $empIds !== null ? [$empIds] : [];
    }
    $error = validateExpenseSubcategoryEmployees($data, $empIds, $id);
}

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

if (($master['key'] ?? '') === 'expense_subcategories' && function_exists('saveExpenseSubcategoryEmployees')) {
    $empIds = $_POST['employee_ids'] ?? [];
    if (!is_array($empIds)) {
        $empIds = $empIds !== '' && $empIds !== null ? [$empIds] : [];
    }
    saveExpenseSubcategoryEmployees((int) ($result['id'] ?? 0), $empIds);
}

if (($master['key'] ?? '') === 'products' && function_exists('saveProductVariantsGrid')) {
    $savedProductId = (int) ($result['id'] ?? 0);
    saveProductVariantsGrid($conn, $savedProductId, $_POST);
    // Sync product code/price from first active variant for SO/quotation fallbacks
    if ($savedProductId > 0) {
        $vFirst = $conn->query(
            'SELECT code, price FROM master_product_variants
             WHERE product_id = ' . $savedProductId . " AND status = 'active'
             ORDER BY sort_order ASC, id ASC LIMIT 1"
        );
        if ($vFirst && ($vr = $vFirst->fetch_assoc())) {
            $codeEsc = $conn->real_escape_string(trim((string) ($vr['code'] ?? '')));
            $priceSql = number_format((float) ($vr['price'] ?? 0), 2, '.', '');
            $conn->query(
                "UPDATE master_products SET code = '{$codeEsc}', price = {$priceSql}, updated_by = " . (int) auditUserId()
                . ' WHERE id = ' . $savedProductId
            );
        }
    }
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
