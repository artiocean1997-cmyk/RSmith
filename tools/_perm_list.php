<?php
require __DIR__ . '/../config/app.php';
require __DIR__ . '/../includes/permission_modules.php';
echo 'modules=' . count(getPermissionModules()) . PHP_EOL;
$g = 0;
$m = 0;
foreach (getPermissionMatrixRows() as $x) {
    if (($x['type'] ?? '') === 'group') {
        $g++;
        echo '## ' . $x['label'] . PHP_EOL;
    } else {
        $m++;
        echo '  - ' . ($x['module']['label'] ?? '') . PHP_EOL;
    }
}
echo "groups={$g} modules={$m}\n";
