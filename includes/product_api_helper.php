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

    $total = 0;
    $cntRes = $conn->query('SELECT COUNT(*) AS c FROM master_product_categories c WHERE ' . $whereSql);
    if ($cntRes && ($cnt = $cntRes->fetch_assoc())) {
        $total = (int) ($cnt['c'] ?? 0);
    }
    // Without page / per_page the full list is returned (dropdowns).
    $paginate = isset($input['page']) || isset($input['per_page']) || isset($input['limit']);
    $page = max(1, (int) ($input['page'] ?? 1));
    $perPage = (int) ($input['per_page'] ?? ($input['limit'] ?? 10));
    if ($perPage <= 0) {
        $perPage = 10;
    }
    $perPage = min(100, $perPage);
    $limitSql = $paginate ? (' LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage)) : '';
    if (!$paginate) {
        $page = 1;
        $perPage = max(1, $total);
    }

    $sql = 'SELECT c.id, c.name, c.status, c.platform, c.created_at, c.updated_at
            FROM master_product_categories c
            WHERE ' . $whereSql . '
            ORDER BY c.sort_order ASC, c.name ASC' . $limitSql;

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
        'ok'         => true,
        'error'      => '',
        'http'       => 200,
        'items'      => $items,
        'pagination' => [
            'total'       => (string) $total,
            'perPage'     => (string) $perPage,
            'currentPage' => (string) $page,
            'totalPage'   => (string) ($total > 0 ? (int) ceil($total / $perPage) : 0),
        ],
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

    $total = 0;
    $cntRes = $conn->query('SELECT COUNT(*) AS c FROM master_product_subcategories s WHERE ' . $whereSql);
    if ($cntRes && ($cnt = $cntRes->fetch_assoc())) {
        $total = (int) ($cnt['c'] ?? 0);
    }
    // Without page / per_page the full list is returned (dropdowns).
    $paginate = isset($input['page']) || isset($input['per_page']) || isset($input['limit']);
    $page = max(1, (int) ($input['page'] ?? 1));
    $perPage = (int) ($input['per_page'] ?? ($input['limit'] ?? 10));
    if ($perPage <= 0) {
        $perPage = 10;
    }
    $perPage = min(100, $perPage);
    $limitSql = $paginate ? (' LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage)) : '';
    if (!$paginate) {
        $page = 1;
        $perPage = max(1, $total);
    }

    $sql = 'SELECT s.id, s.name, s.status, s.platform, s.product_category_id, s.created_at, s.updated_at,
                   c.name AS product_category_name
            FROM master_product_subcategories s
            LEFT JOIN master_product_categories c ON c.id = s.product_category_id
            WHERE ' . $whereSql . '
            ORDER BY s.sort_order ASC, s.name ASC' . $limitSql;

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
        'ok'         => true,
        'error'      => '',
        'http'       => 200,
        'items'      => $items,
        'pagination' => [
            'total'       => (string) $total,
            'perPage'     => (string) $perPage,
            'currentPage' => (string) $page,
            'totalPage'   => (string) ($total > 0 ? (int) ceil($total / $perPage) : 0),
        ],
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
    $subcategoryId = (int) ($input['product_sub_category_id'] ?? ($input['product_subcategory_id'] ?? ($input['subcategory_id'] ?? 0)));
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
        $where[] = "(p.name LIKE '{$likeEsc}' OR p.code LIKE '{$likeEsc}' OR p.hsn LIKE '{$likeEsc}')";
    }
    if ($where === []) {
        $where[] = '1=1';
    }
    $whereSql = implode(' AND ', $where);

    $total = 0;
    $cntRes = $conn->query('SELECT COUNT(*) AS c FROM master_products p WHERE ' . $whereSql);
    if ($cntRes && ($cnt = $cntRes->fetch_assoc())) {
        $total = (int) ($cnt['c'] ?? 0);
    }
    // Without page / per_page the full list is returned (dropdowns).
    $paginate = isset($input['page']) || isset($input['per_page']) || isset($input['limit']);
    $page = max(1, (int) ($input['page'] ?? 1));
    $perPage = (int) ($input['per_page'] ?? ($input['limit'] ?? 10));
    if ($perPage <= 0) {
        $perPage = 10;
    }
    $perPage = min(100, $perPage);
    $limitSql = $paginate ? (' LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage)) : '';
    if (!$paginate) {
        $page = 1;
        $perPage = max(1, $total);
    }

    $sql = 'SELECT p.*,
                   c.name AS product_category_name,
                   s.name AS product_sub_category_name,
                   t.name AS product_tax_name,
                   ou.name AS unit_name,
                   du.name AS display_unit_name
            FROM master_products p
            LEFT JOIN master_product_categories c ON c.id = p.product_category_id
            LEFT JOIN master_product_subcategories s ON s.id = p.product_subcategory_id
            LEFT JOIN master_product_tax t ON t.id = p.product_tax_id
            LEFT JOIN master_units ou ON ou.id = p.order_unit_id
            LEFT JOIN master_units du ON du.id = p.display_unit_id
            WHERE ' . $whereSql . '
            ORDER BY p.sort_order ASC, p.name ASC' . $limitSql;

    $res = $conn->query($sql);

    $items = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $attachment = trim(str_replace('\\', '/', (string) ($row['attachment'] ?? '')));
            $items[] = [
                'id'                        => (string) (int) ($row['id'] ?? 0),
                'name'                      => (string) ($row['name'] ?? ''),
                'product_category_id'       => (string) (int) ($row['product_category_id'] ?? 0),
                'product_category_name'     => (string) ($row['product_category_name'] ?? ''),
                'product_sub_category_id'   => (string) (int) ($row['product_subcategory_id'] ?? 0),
                'product_sub_category_name' => (string) ($row['product_sub_category_name'] ?? ''),
                'product_tax_id'            => (string) (int) ($row['product_tax_id'] ?? 0),
                'product_tax_name'          => (string) ($row['product_tax_name'] ?? ''),
                'unit_id'                   => (string) (int) ($row['order_unit_id'] ?? 0),
                'unit_name'                 => (string) ($row['unit_name'] ?? ''),
                'display_unit_id'           => (string) (int) ($row['display_unit_id'] ?? 0),
                'display_unit_name'         => (string) ($row['display_unit_name'] ?? ''),
                'hsn_code'                  => (string) ($row['hsn'] ?? ''),
                'attachment'                => $attachment,
                'attachment_url'            => $attachment === ''
                    ? ''
                    : (function_exists('app_full_url') ? app_full_url($attachment) : ('/' . ltrim($attachment, '/'))),
                'status'                    => apiRecordStatusLabel($row['status'] ?? 'active'),
                'platform'                  => (string) ($row['platform'] ?? ''),
                'created_at'                => (string) ($row['created_at'] ?? ''),
                'updated_at'                => (string) ($row['updated_at'] ?? ''),
            ];
        }
    }

    return [
        'ok'         => true,
        'error'      => '',
        'http'       => 200,
        'items'      => $items,
        'pagination' => [
            'total'       => (string) $total,
            'perPage'     => (string) $perPage,
            'currentPage' => (string) $page,
            'totalPage'   => (string) ($total > 0 ? (int) ceil($total / $perPage) : 0),
        ],
    ];
}