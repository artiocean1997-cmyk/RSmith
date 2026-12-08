<?php
require __DIR__ . '/../config/config.php';
$conn = getDBConnection();
$res = $conn->query(
    "SELECT id, username, full_name, role_id, status,
            IFNULL(suggested_password, '') AS suggested_password
     FROM users
     WHERE (role_id IS NULL OR role_id = 0)
        OR LOWER(username) = 'admin'
     ORDER BY id ASC
     LIMIT 10"
);
if (!$res) {
    echo 'query_error=' . $conn->error . PHP_EOL;
    exit(1);
}
$n = 0;
while ($row = $res->fetch_assoc()) {
    $n++;
    echo 'id=' . $row['id']
        . ' username=' . $row['username']
        . ' name=' . $row['full_name']
        . ' role_id=' . ($row['role_id'] ?? 'NULL')
        . ' status=' . $row['status']
        . ' suggested=' . ($row['suggested_password'] !== '' ? $row['suggested_password'] : '(none)')
        . PHP_EOL;
}
if ($n === 0) {
    echo "NO_ADMIN_FOUND\n";
}
