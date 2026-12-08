<?php
/**
 * Location cascade options (session-auth web UI).
 *
 * GET|POST: type=states|cities|areas, parent_id=<int>
 * Optional: q=<search> (name LIKE, max 200 rows when searching areas)
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/master_helper.php';

requireLogin();

$type = strtolower(trim((string) ($_REQUEST['type'] ?? '')));
$parentId = (int) ($_REQUEST['parent_id'] ?? 0);
$q = trim((string) ($_REQUEST['q'] ?? ''));

$map = [
    'states' => ['table' => 'states', 'parent' => 'country_id'],
    'cities' => ['table' => 'cities', 'parent' => 'state_id'],
    'areas' => ['table' => 'areas', 'parent' => 'city_id'],
];

if (!isset($map[$type])) {
    jsonResponse(['ok' => false, 'message' => 'Invalid type.', 'items' => []], 400);
}

if ($parentId <= 0) {
    jsonResponse(['ok' => true, 'items' => []]);
}

$cfg = $map[$type];
$items = getActiveMasterOptionsByParent($cfg['table'], $cfg['parent'], $parentId, 'name ASC');

if ($q !== '') {
    $qLower = strtolower($q);
    $items = array_values(array_filter($items, static function ($it) use ($qLower) {
        return strpos(strtolower((string) ($it['name'] ?? '')), $qLower) !== false;
    }));
}

// Hard cap for safety (areas per city can be ~100; never dump huge payloads)
if (count($items) > 500) {
    $items = array_slice($items, 0, 500);
}

jsonResponse(['ok' => true, 'type' => $type, 'parent_id' => $parentId, 'items' => $items]);
