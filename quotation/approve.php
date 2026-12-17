<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/quotation_helper.php';

requireLogin();
requireAccess('quotation', 'edit');

$id = (int) ($_REQUEST['id'] ?? 0);
if ($id > 0) {
    $conn = getDBConnection();
    $cols = function_exists('dbTableColumns') ? dbTableColumns($conn, 'quotation') : [];
    if (!in_array('is_approved', $cols, true)) {
        @$conn->query("ALTER TABLE quotation ADD COLUMN is_approved TINYINT(1) DEFAULT 0");
    }
    if (!in_array('sales_status_id', $cols, true)) {
        @$conn->query("ALTER TABLE quotation ADD COLUMN sales_status_id INT DEFAULT 0");
    }
    $appSid = function_exists('quotationResolveStatusId') ? quotationResolveStatusId($conn, 'approv') : 0;
    $sidSql = $appSid > 0 ? (", sales_status_id = " . (int) $appSid) : '';
    @$conn->query("UPDATE quotation SET is_approved = 1{$sidSql}, updated_by = " . (int) ($_SESSION['user_id'] ?? 0) . " WHERE id = {$id}");
}

if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    jsonResponse(['ok' => true, 'message' => 'Quotation approved.']);
}
header('Location: ' . app_url('quotation/index.php'));
exit;
