<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/permission_modules.php';
require_once __DIR__ . '/../includes/tracking_dashboard_helper.php';

requireLogin();
if (!canAccessMenu('tracking_dashboard', 'view')) {
    jsonResponse(['success' => false, 'message' => 'Access denied.']);
}

$allowed = trackingAllowedUsers();
$mode = (string) ($_GET['mode'] ?? 'route');
$userId = (int) ($_GET['user_id'] ?? 0);
if (!array_key_exists($userId, $allowed)) {
    jsonResponse(['success' => false, 'message' => 'Sales person not found.']);
}

jsonResponse(['success' => true] + trackingModeData($mode, $userId, $_GET['date'] ?? '', array_keys($allowed)));
