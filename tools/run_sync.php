<?php
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/dbsync.php';
$conn = getDBConnection();
syncDatabase($conn, true);
echo "sync ok\n";