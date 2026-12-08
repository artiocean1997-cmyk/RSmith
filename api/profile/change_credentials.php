<?php
/**
 * Ocean CRM — Change Password
 * POST  new_password
 * Session-authenticated (web only).
 */

header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/dbsync.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => false, 'message' => 'Method not allowed.']);
    exit;
}

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['status' => false, 'message' => 'Not authenticated.']);
    exit;
}

$body = json_decode(file_get_contents('php://input'), true) ?: [];
$newPassword = (string) ($body['new_password'] ?? '');

if ($newPassword === '') {
    echo json_encode(['status' => false, 'message' => 'Please enter a new password.']);
    exit;
}

if (strlen($newPassword) < 4) {
    echo json_encode(['status' => false, 'message' => 'Password must be at least 4 characters.']);
    exit;
}

if (!preg_match('/[A-Z]/', $newPassword)) {
    echo json_encode(['status' => false, 'message' => 'Password must contain at least 1 uppercase letter.']);
    exit;
}

if (!preg_match('/[0-9]/', $newPassword)) {
    echo json_encode(['status' => false, 'message' => 'Password must contain at least 1 number.']);
    exit;
}

if (!preg_match('/[^A-Za-z0-9]/', $newPassword)) {
    echo json_encode(['status' => false, 'message' => 'Password must contain at least 1 special character.']);
    exit;
}

$uid = (int) $_SESSION['user_id'];
$conn = getDBConnection();

$stmt = $conn->prepare("SELECT username, password, role_id FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $uid);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    echo json_encode(['status' => false, 'message' => 'User not found.']);
    exit;
}

if (password_verify($newPassword, (string) $user['password'])) {
    echo json_encode(['status' => false, 'message' => 'New password cannot be the same as your current password. Please choose a different one.']);
    exit;
}

$hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
$isNonAdminUser = strtolower(trim((string) ($user['username'] ?? ''))) !== 'admin';
$suggestedPassword = $isNonAdminUser ? generateSuggestedPassword($newPassword) : null;

if ($isNonAdminUser) {
    $upd = $conn->prepare("UPDATE users SET password = ?, suggested_password = ? WHERE id = ?");
    $upd->bind_param('ssi', $hashedPassword, $suggestedPassword, $uid);
} else {
    $upd = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
    $upd->bind_param('si', $hashedPassword, $uid);
}
$ok = $upd->execute();
$upd->close();

if (!$ok) {
    echo json_encode(['status' => false, 'message' => 'Database error. Please try again.']);
    exit;
}

echo json_encode([
    'status'             => true,
    'message'            => 'Password updated successfully.',
    'suggested_password' => $suggestedPassword,
]);
