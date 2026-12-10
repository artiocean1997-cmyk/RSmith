<?php
/**
 * Catch-all API dispatcher for Flutter-style paths.
 * Existing stub files still win when they exist (RewriteCond !-f).
 *
 * Examples:
 *   /api/leave/list            → action=leave/list
 *   /api/v2/sales-order/list   → action=v2/sales-order/list
 *   /api/get-country           → action=get-country
 */
$path = (string) ($_GET['__path'] ?? '');
$path = trim(str_replace('\\', '/', $path), '/');
if ($path === '' && !empty($_SERVER['PATH_INFO'])) {
    $path = trim((string) $_SERVER['PATH_INFO'], '/');
}
if ($path === '') {
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    if (preg_match('#/api/(.+)$#i', $uri, $m)) {
        $path = trim(explode('?', $m[1])[0], '/');
    }
}
$_GET['action'] = $path;
require dirname(__DIR__) . '/api.php';
