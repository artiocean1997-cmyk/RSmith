<?php
/**
 * Masters PHP Core — shared bootstrap
 * Set $masterKey before requiring this file.
 */

if (!isset($masterKey) || $masterKey === '') {
    http_response_code(500);
    die('Master key not set.');
}

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/master_helper.php';
require_once __DIR__ . '/../../includes/permission_helper.php';

requireLogin();
if (!function_exists('requireAccessMenu')) {
    require_once __DIR__ . '/../../includes/permission_modules.php';
}
// Granular module (e.g. sales_statuses) OR legacy Masters permission
requireAccessMenu($masterKey, 'view');

$master = getMasterConfig($masterKey);
if (!$master) {
    http_response_code(404);
    die('Master not found.');
}

ensureMasterTables();

$masterBase    = 'masters/' . $master['folder'];
$masterListUrl = app_url($masterBase . '/index.php');
$masterAddUrl  = app_url($masterBase . '/edit.php');
$masterSaveUrl = app_url($masterBase . '/save.php');
$masterAjaxUrl = app_url($masterBase . '/ajax_list.php');
$mastersHubUrl = app_url('masters/index.php');
$masterBackUrl = $mastersHubUrl;
$masterBackLabel = 'Back to Masters';
if (!empty($master['back_url'])) {
    $backRaw = trim((string) $master['back_url']);
    $masterBackUrl = (strpos($backRaw, 'http') === 0 || strpos($backRaw, '/') === 0)
        ? $backRaw
        : app_url(ltrim($backRaw, '/'));
}
if (!empty($master['back_label'])) {
    $masterBackLabel = (string) $master['back_label'];
}

$canMasterAdd    = canAccessMaster($masterKey, 'add');
$canMasterEdit   = canAccessMaster($masterKey, 'edit');
$canMasterDelete = canAccessMaster($masterKey, 'delete'); // also used for restore
