<?php
/**
 * CLI / browser runner for Country-State-City-Area seeder.
 *
 * CLI:
 *   php seeders/location_seeder.php
 *   php seeders/location_seeder.php --force
 *
 * Browser (admin login session recommended via DB Sync):
 *   /seeders/location_seeder.php?force=1
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/dbsync.php';
require_once __DIR__ . '/../includes/location_seeder.php';

$isCli = (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg');
$force = false;

if ($isCli) {
    foreach (($argv ?? []) as $arg) {
        if ($arg === '--force' || $arg === '-f') {
            $force = true;
        }
    }
} else {
    require_once __DIR__ . '/../includes/auth.php';
    requireLogin();
    if (!isAdmin()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Admin access required.\n";
        exit;
    }
    $force = !empty($_GET['force']);
    header('Content-Type: text/plain; charset=utf-8');
}

$conn = getDBConnection();
syncDatabase($conn, false);
$result = seedLocationMasters($conn, ['force' => $force]);

echo (!empty($result['ok']) ? 'OK' : 'ERROR') . ': ' . (string) ($result['message'] ?? '') . PHP_EOL;
if (!empty($result['counts']) && is_array($result['counts'])) {
    foreach ($result['counts'] as $k => $v) {
        echo " - {$k}: {$v}" . PHP_EOL;
    }
}
exit(!empty($result['ok']) ? 0 : 1);
