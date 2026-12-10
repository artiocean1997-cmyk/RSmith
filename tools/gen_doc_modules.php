<?php
$base = dirname(__DIR__);
$modules = [
    'price_list' => [
        'perm' => 'price_list', 'helper' => 'price_list_helper.php', 'ensure' => 'ensurePriceListTables',
        'title' => 'Price List', 'icon' => 'fa-tags', 'ajax' => 'priceListAjaxListJson',
        'tableId' => 'priceListTable', 'js' => 'price_list_list.js', 'sidebar' => 'price_list',
    ],
    'dispatch' => [
        'perm' => 'dispatch', 'helper' => 'dispatch_helper.php', 'ensure' => 'ensureDispatchTables',
        'title' => 'Dispatch', 'icon' => 'fa-truck', 'ajax' => 'dispatchAjaxListJson',
        'tableId' => 'dispatchTable', 'js' => 'dispatch_list.js', 'sidebar' => 'dispatch',
    ],
    'packing_slips' => [
        'perm' => 'packing_slips', 'helper' => 'packing_slip_helper.php', 'ensure' => 'ensurePackingSlipTables',
        'title' => 'Packing Slip', 'icon' => 'fa-box-open', 'ajax' => 'packingSlipAjaxListJson',
        'tableId' => 'packingSlipTable', 'js' => 'packing_slip_list.js', 'sidebar' => 'packing_slips',
    ],
];

foreach ($modules as $folder => $m) {
    $dir = $base . '/' . $folder;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $p = $m['perm'];
    $ajaxList = "<?php\nrequire_once __DIR__ . '/../config/app.php';\nrequire_once __DIR__ . '/../includes/auth.php';\nrequire_once __DIR__ . '/../includes/permission_helper.php';\nrequire_once __DIR__ . '/../includes/{$m['helper']}';\n\nrequireLogin();\nrequireAccess('{$p}', 'view');\n{$m['ensure']}();\njsonResponse({$m['ajax']}());\n";
    file_put_contents($dir . '/ajax_list.php', $ajaxList);

    foreach (['delete' => 'softDelete', 'restore' => 'restore'] as $action => $fnPrefix) {
        $fn = $fnPrefix . str_replace(' ', '', ucwords(str_replace('_', ' ', $folder)));
        if ($folder === 'price_list') {
            $fn = $action === 'delete' ? 'softDeletePriceList' : 'restorePriceList';
        } elseif ($folder === 'dispatch') {
            $fn = $action === 'delete' ? 'softDeleteDispatch' : 'restoreDispatch';
        } else {
            $fn = $action === 'delete' ? 'softDeletePackingSlip' : 'restorePackingSlip';
        }
        $getRow = $folder === 'price_list' ? 'getPriceListRow' : ($folder === 'dispatch' ? 'getDispatchRow' : 'getPackingSlipRow');
        $can = $folder === 'price_list' ? 'canAccessPriceListRecord' : ($folder === 'dispatch' ? 'canAccessDispatchRecord' : 'canAccessPackingSlipRecord');
        $php = "<?php\nrequire_once __DIR__ . '/../config/app.php';\nrequire_once __DIR__ . '/../includes/auth.php';\nrequire_once __DIR__ . '/../includes/permission_helper.php';\nrequire_once __DIR__ . '/../includes/{$m['helper']}';\n\nrequireLogin();\nrequireAccess('{$p}', 'delete');\n{$m['ensure']}();\n\n\$id = (int) (\$_GET['id'] ?? 0);\n\$ajax = isset(\$_GET['ajax']) && (string) \$_GET['ajax'] === '1';\n\$row = \$id > 0 ? {$getRow}(\$id) : null;\n\$ok = (\$row && {$can}(\$row)) ? {$fn}(\$id) : false;\n\nif (\$ajax) {\n    jsonResponse(['ok' => \$ok, 'message' => \$ok ? '{$m['title']} {$action}d.' : 'Action failed.'], \$ok ? 200 : 500);\n}\ndbRedirect(app_url('{$folder}/index.php?msg=' . (\$ok ? '{$action}d' : 'error')));\n";
        file_put_contents($dir . '/' . $action . '.php', $php);
    }

    $saveFn = $folder === 'price_list' ? 'savePriceList' : ($folder === 'dispatch' ? 'saveDispatch' : 'savePackingSlip');
    $getRow = $folder === 'price_list' ? 'getPriceListRow' : ($folder === 'dispatch' ? 'getDispatchRow' : 'getPackingSlipRow');
    $can = $folder === 'price_list' ? 'canAccessPriceListRecord' : ($folder === 'dispatch' ? 'canAccessDispatchRecord' : 'canAccessPackingSlipRecord');
    $save = "<?php\nrequire_once __DIR__ . '/../config/app.php';\nrequire_once __DIR__ . '/../includes/auth.php';\nrequire_once __DIR__ . '/../includes/permission_helper.php';\nrequire_once __DIR__ . '/../includes/{$m['helper']}';\n\nrequireLogin();\n{$m['ensure']}();\nif (\$_SERVER['REQUEST_METHOD'] !== 'POST') {\n    header('Location: ' . app_url('{$folder}/index.php'));\n    exit;\n}\n\$id = (int) (\$_POST['id'] ?? 0);\nif (\$id > 0) {\n    requireAccess('{$p}', 'edit');\n    \$existing = {$getRow}(\$id);\n    if (!\$existing || !{$can}(\$existing) || !dbIsStatusActive(\$existing['status'] ?? 0)) {\n        header('Location: ' . app_url('{$folder}/index.php'));\n        exit;\n    }\n} else {\n    requireAccess('{$p}', 'add');\n}\n\$result = {$saveFn}(\$_POST, \$id, (int) (\$_SESSION['user_id'] ?? 0));\nif (!\$result['ok']) {\n    \$_SESSION['{$folder}_form_error'] = (string) (\$result['error'] ?? 'Save failed.');\n    \$_SESSION['{$folder}_form_flash'] = \$_POST;\n    \$redir = \$id > 0 ? app_url('{$folder}/edit.php?id=' . \$id) : app_url('{$folder}/add.php');\n    header('Location: ' . \$redir);\n    exit;\n}\n\$msg = \$id > 0 ? 'updated' : 'added';\nheader('Location: ' . app_url('{$folder}/index.php?msg=' . \$msg));\nexit;\n";
    file_put_contents($dir . '/save.php', $save);
}
echo "crud stubs ok\n";