<?php
/**
 * Ocean CRM — Product Category / Subcategory API helpers
 * (add_edit cascade flow: category → subcategory)
 */
require_once __DIR__ . '/dbsync.php';

/**
 * Product category list
 * @return array{ok:bool,error:string,http:int,items:array}
 */
function productApiCategoryList(array $input = [])
{
    $conn = getDBConnection();
    if (function_exists('ensureMasterTables')) {
        ensureMasterTables($conn);
    }

    $search = trim((string) ($input['search'] ?? ($input['q'] ?? '')));
    $status = apiNormalizeRecordStatusFilter($input['status'] ?? 'active');

    $where = [];

    if ($status === 'active') {
        $where[] = "c.status = 'active'";
    } elseif ($status === 'inactive') {
        $where[] = "c.status = 'inactive'";
    }
    if ($search !== '') {
        $likeEsc = $conn->real_escape_string('%' . $search . '%');
        $where[] = "c.name LIKE '{$likeEsc}'";
    }
    if ($where === []) {
        $where[] = '1=1';
    }
    $whereSql = implode(' AND ', $where);

    $sql = 'SELECT c.id, c.name, c.status, c.platform, c.created_at, c.updated_at
            FROM master_product_categories c
            WHERE ' . $whereSql . '
            ORDER BY c.sort_order ASC, c.name ASC';

    $res = $conn->query($sql);

    $items = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $items[] = [
                'id'         => (string) ((int) ($row['id'] ?? 0)),
                'name'       => (string) ($row['name'] ?? ''),
                'status'     => apiRecordStatusLabel($row['status'] ?? 0),
                'platform'   => normalizeApiPlatform($row['platform'] ?? 'web'),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'updated_at' => (string) ($row['updated_at'] ?? ''),
            ];
        }
    }

    return [
        'ok'    => true,
        'error' => '',
        'http'  => 200,
        'items' => $items,
    ];
}

/**
 * Product subcategory list
 * Filter: product_category_id (add_edit cascade)
 * @return array{ok:bool,error:string,http:int,items:array}
 */
function productApiSubcategoryList(array $input = [])
{
    $conn = getDBConnection();
    if (function_exists('ensureMasterTables')) {
        ensureMasterTables($conn);
    }

    $search = trim((string) ($input['search'] ?? ($input['q'] ?? '')));
    $categoryId = (int) ($input['product_category_id'] ?? ($input['category_id'] ?? 0));
    $status = apiNormalizeRecordStatusFilter($input['status'] ?? 'active');

    $where = [];

    if ($status === 'active') {
        $where[] = "s.status = 'active'";
    } elseif ($status === 'inactive') {
        $where[] = "s.status = 'inactive'";
    }
    if ($categoryId > 0) {
        $where[] = 's.product_category_id = ' . (int) $categoryId;
    }
    if ($search !== '') {
        $likeEsc = $conn->real_escape_string('%' . $search . '%');
        $where[] = "s.name LIKE '{$likeEsc}'";
    }
    if ($where === []) {
        $where[] = '1=1';
    }
    $whereSql = implode(' AND ', $where);

    $sql = 'SELECT s.id, s.name, s.status, s.platform, s.product_category_id, s.created_at, s.updated_at,
                   c.name AS product_category_name
            FROM master_product_subcategories s
            LEFT JOIN master_product_categories c ON c.id = s.product_category_id
            WHERE ' . $whereSql . '
            ORDER BY s.sort_order ASC, s.name ASC';

    $res = $conn->query($sql);

    $items = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $items[] = [
                'id'                     => (string) ((int) ($row['id'] ?? 0)),
                'product_category_id'    => (string) ((int) ($row['product_category_id'] ?? 0)),
                'product_category_name'  => (string) ($row['product_category_name'] ?? ''),
                'name'                   => (string) ($row['name'] ?? ''),
                'status'                 => apiRecordStatusLabel($row['status'] ?? 0),
                'platform'               => normalizeApiPlatform($row['platform'] ?? 'web'),
                'created_at'             => (string) ($row['created_at'] ?? ''),
                'updated_at'             => (string) ($row['updated_at'] ?? ''),
            ];
        }
    }

    return [
        'ok'    => true,
        'error' => '',
        'http'  => 200,
        'items' => $items,
    ];
}

/**
 * Product list with category/subcategory names, search, cascade filters, and variants.
 * Filters: product_category_id, product_subcategory_id, search/q, status
 * @return array{ok:bool,error:string,http:int,items:array}
 */
function productApiList(array $input = [])
{
    $conn = getDBConnection();
    if (function_exists('ensureMasterTables')) {
        ensureMasterTables($conn);
    }

    $search = trim((string) ($input['search'] ?? ($input['q'] ?? '')));
    $categoryId = (int) ($input['product_category_id'] ?? ($input['category_id'] ?? 0));
    $subcategoryId = (int) ($input['product_subcategory_id'] ?? ($input['subcategory_id'] ?? 0));
    $status = apiNormalizeRecordStatusFilter($input['status'] ?? 'active');

    $where = [];

    if ($status === 'active') {
        $where[] = "p.status = 'active'";
    } elseif ($status === 'inactive') {
        $where[] = "p.status = 'inactive'";
    }
    if ($categoryId > 0) {
        $where[] = 'p.product_category_id = ' . (int) $categoryId;
    }
    if ($subcategoryId > 0) {
        $where[] = 'p.product_subcategory_id = ' . (int) $subcategoryId;
    }
    if ($search !== '') {
        $likeEsc = $conn->real_escape_string('%' . $search . '%');
        $where[] = "(p.name LIKE '{$likeEsc}' OR p.code LIKE '{$likeEsc}' OR p.description LIKE '{$likeEsc}')";
    }
    if ($where === []) {
        $where[] = '1=1';
    }
    $whereSql = implode(' AND ', $where);

    $hasVideoLink = in_array('video_link', dbTableColumns($conn, 'master_products'), true);
    $videoSelect = $hasVideoLink ? ', p.video_link' : ', \'\' AS video_link';
    $sql = 'SELECT p.id, p.product_category_id, p.product_subcategory_id,
                   p.name, p.code, p.hsn, p.unit, p.price, p.description' . $videoSelect . ', p.status,
                   p.created_at, p.updated_at,
                   c.name AS product_category_name,
                   s.name AS product_subcategory_name
            FROM master_products p
            LEFT JOIN master_product_categories c ON c.id = p.product_category_id
            LEFT JOIN master_product_subcategories s ON s.id = p.product_subcategory_id
            WHERE ' . $whereSql . '
            ORDER BY p.sort_order ASC, p.name ASC';

    $res = $conn->query($sql);

    $items = [];
    $productIds = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $pid = (int) ($row['id'] ?? 0);
            $productIds[] = $pid;
            $items[] = [
                'id'                       => $pid,
                'product_category_id'      => (int) ($row['product_category_id'] ?? 0),
                'product_category_name'    => (string) ($row['product_category_name'] ?? ''),
                'product_subcategory_id'   => (int) ($row['product_subcategory_id'] ?? 0),
                'product_subcategory_name' => (string) ($row['product_subcategory_name'] ?? ''),
                'name'                     => (string) ($row['name'] ?? ''),
                'code'                     => (string) ($row['code'] ?? ''),
                'hsn'                      => (string) ($row['hsn'] ?? ''),
                'unit'                     => (string) ($row['unit'] ?? ''),
                'price'                    => (float) ($row['price'] ?? 0),
                'description'              => (string) ($row['description'] ?? ''),
                'video_link'               => (string) ($row['video_link'] ?? ''),
                'status'                   => apiRecordStatusLabel($row['status'] ?? 'active'),
                'variants'                 => [],
                'created_at'               => (string) ($row['created_at'] ?? ''),
                'updated_at'               => (string) ($row['updated_at'] ?? ''),
            ];
        }
    }

    // Attach active variants in a single query
    if ($productIds !== [] && dbTableExists($conn, 'master_product_variants')) {
        $idList = implode(',', array_map('intval', $productIds));
        $vRes = $conn->query(
            "SELECT id, product_id, name, code, price
             FROM master_product_variants
             WHERE status = 'active' AND product_id IN ({$idList})
             ORDER BY sort_order ASC, name ASC"
        );
        $variantMap = [];
        if ($vRes) {
            while ($vr = $vRes->fetch_assoc()) {
                $vpid = (int) ($vr['product_id'] ?? 0);
                $variantMap[$vpid][] = [
                    'id'    => (int) ($vr['id'] ?? 0),
                    'name'  => (string) ($vr['name'] ?? ''),
                    'code'  => (string) ($vr['code'] ?? ''),
                    'price' => (float) ($vr['price'] ?? 0),
                ];
            }
        }
        foreach ($items as &$it) {
            $it['variants'] = $variantMap[$it['id']] ?? [];
        }
        unset($it);
    }

    return [
        'ok'    => true,
        'error' => '',
        'http'  => 200,
        'items' => $items,
    ];
}