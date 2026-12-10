<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/expense_helper.php';

requireLogin();
requireAccess('expenses', 'delete');
ensureExpenseTables();

$id = (int) ($_GET['id'] ?? 0);
$ajax = isset($_GET['ajax']) && (string) $_GET['ajax'] === '1';
$ok = $id > 0 ? restoreExpense($id) : false;

if ($ajax) {
    jsonResponse(['ok' => $ok, 'message' => $ok ? 'Expense restored.' : 'Action failed.'], $ok ? 200 : 500);
}
header('Location: ' . app_url('expenses/index.php?msg=' . ($ok ? 'restored' : 'error')));
exit;