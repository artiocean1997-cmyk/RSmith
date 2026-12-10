<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/price_list_helper.php';

requireLogin();
requireAccess('price_list', 'delete');
ensurePriceListTables();

$id = (int) ($_GET['id'] ?? 0);
$ajax = isset($_GET['ajax']) && (string) $_GET['ajax'] === '1';
$row = $id > 0 ? getPriceListRow($id) : null;
$ok = ($row && canAccessPriceListRecord($row)) ? softDeletePriceList($id) : false;

if ($ajax) {
    jsonResponse(['ok' => $ok, 'message' => $ok ? 'Price List deleted.' : 'Action failed.'], $ok ? 200 : 500);
}
dbRedirect(app_url('price_list/index.php?msg=' . ($ok ? 'deleted' : 'error')));
