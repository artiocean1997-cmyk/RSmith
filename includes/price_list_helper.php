<?php
/**
 * Price List helper
 */

function ensurePriceListTables($conn = null)
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $ready = true;
    if ($conn === null) {
        $conn = getDBConnection();
    }
    if (!function_exists('syncDatabase')) {
        require_once __DIR__ . '/dbsync.php';
    }
    syncDatabase($conn, false);
}

function generatePriceListNo($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensurePriceListTables($conn);
    if (!function_exists('getPriceListNoPrefix')) {
        require_once __DIR__ . '/settings.php';
    }
    $code = getPriceListNoPrefix();
    $year = date('Y');
    $prefix = $code . '-' . $year . '-';
    $likeEsc = $conn->real_escape_string($prefix . '%');
    $res = $conn->query(
        "SELECT price_list_no FROM price_list WHERE price_list_no LIKE '{$likeEsc}' ORDER BY id DESC LIMIT 1"
    );
    $last = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    $next = 1;
    if ($last && preg_match('/(\d+)$/', (string) ($last['price_list_no'] ?? ''), $m)) {
        $next = ((int) $m[1]) + 1;
    }
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

function getPriceListRow($id)
{
    $conn = getDBConnection();
    ensurePriceListTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM price_list WHERE id = ' . $id . ' LIMIT 1');
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

function getPriceListItems($priceListId)
{
    $conn = getDBConnection();
    ensurePriceListTables($conn);
    $priceListId = (int) $priceListId;
    $rows = [];
    if ($priceListId <= 0) {
        return $rows;
    }
    $cols = dbTableColumns($conn, 'master_products');
    $hasGst = in_array('gst_rate', $cols, true);
    $hasCode = in_array('code', $cols, true);
    $gstSelect = $hasGst ? 'p.gst_rate AS product_gst_rate' : '0 AS product_gst_rate';
    $codeSelect = $hasCode ? 'p.code AS product_code' : "'' AS product_code";
    $sql = 'SELECT i.*,
                   ' . $codeSelect . ',
                   ' . $gstSelect . ',
                   p.price AS product_master_price,
                   p.product_category_id,
                   p.product_subcategory_id,
                   c.name AS category_name,
                   s.name AS subcategory_name
            FROM price_list_items i
            LEFT JOIN master_products p ON p.id = i.product_id
            LEFT JOIN master_product_categories c ON c.id = p.product_category_id
            LEFT JOIN master_product_subcategories s ON s.id = p.product_subcategory_id
            WHERE i.price_list_id = ' . $priceListId . '
            ORDER BY i.sort_order ASC, i.id ASC';
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $base = (float) ($row['base_price'] ?? 0);
            if ($base <= 0) {
                $base = (float) ($row['product_master_price'] ?? 0);
            }
            $gst = (float) ($row['gst_rate'] ?? 0);
            if ($gst <= 0) {
                $gst = (float) ($row['product_gst_rate'] ?? 0);
            }
            $rate = (float) ($row['rate'] ?? 0);
            $disc = (float) ($row['discount_percent'] ?? 0);
            if ($disc <= 0 && $base > 0 && $rate > 0 && $rate < $base) {
                $disc = round((($base - $rate) / $base) * 100, 2);
            }
            $row['base_price'] = $base;
            $row['gst_rate'] = $gst;
            $row['discount_percent'] = $disc;
            $row['product_code'] = (string) ($row['product_code'] ?? '');
            $row['category_name'] = (string) ($row['category_name'] ?? '');
            $row['subcategory_name'] = (string) ($row['subcategory_name'] ?? '');
            $rows[] = $row;
        }
    }
    return $rows;
}

function getPriceListProductOptions()
{
    if (!function_exists('getQuotationProductOptions')) {
        require_once __DIR__ . '/quotation_helper.php';
    }
    return getQuotationProductOptions();
}

function getPriceListCategoryOptions()
{
    if (!function_exists('getMasterSelectOptions')) {
        require_once __DIR__ . '/master_helper.php';
    }
    return getMasterSelectOptions('product_categories');
}

/**
 * Active price lists for dropdowns: [id => "TITLE (PL-NO)"]
 */
function getPriceListSelectOptions()
{
    $conn = getDBConnection();
    ensurePriceListTables($conn);
    $out = [];
    $res = $conn->query(
        "SELECT id, price_list_no, title
         FROM price_list
         WHERE status = 'active'
         ORDER BY title ASC, id DESC
         LIMIT 2000"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $title = trim((string) ($row['title'] ?? ''));
            $no = trim((string) ($row['price_list_no'] ?? ''));
            $label = $title !== '' ? $title : ('#' . $id);
            if ($no !== '') {
                $label .= ' (' . $no . ')';
            }
            $out[$id] = $label;
        }
    }
    return $out;
}

/**
 * Product options shaped like getSalesOrderProductOptions(), limited to a price list.
 * Rates / GST come from price_list_items.
 *
 * @return array<int, array>
 */
function getPriceListProductOptionsForSales($priceListId)
{
    $priceListId = (int) $priceListId;
    if ($priceListId <= 0) {
        return [];
    }
    if (!function_exists('getQuotationProductOptions')) {
        require_once __DIR__ . '/quotation_helper.php';
    }
    // Always use quotation helper (master catalog) — avoid recursion with SO options
    $master = getQuotationProductOptions();
    $items = getPriceListItems($priceListId);
    if ($items === []) {
        return [];
    }
    $out = [];
    foreach ($items as $it) {
        $pid = (int) ($it['product_id'] ?? 0);
        $vid = (int) ($it['variant_id'] ?? 0);
        if ($pid <= 0 || !isset($master[$pid])) {
            // Still allow PL products even if master missing name
            if ($pid <= 0) {
                continue;
            }
            $name = trim((string) ($it['product_name'] ?? ''));
            if ($name === '') {
                $name = 'Product #' . $pid;
            }
            $master[$pid] = [
                'label' => $name,
                'name' => $name,
                'hsn' => '',
                'unit' => (string) ($it['unit'] ?? ''),
                'price' => (float) ($it['rate'] ?? 0),
                'gst_rate' => (float) ($it['gst_rate'] ?? 0),
                'description' => '',
                'variants' => [],
            ];
        }
        if (!isset($out[$pid])) {
            $base = $master[$pid];
            $out[$pid] = [
                'label' => (string) ($base['label'] ?? $base['name'] ?? ''),
                'name' => (string) ($base['name'] ?? ''),
                'hsn' => (string) ($base['hsn'] ?? ''),
                'unit' => trim((string) ($it['unit'] ?? '')) !== ''
                    ? trim((string) $it['unit'])
                    : (string) ($base['unit'] ?? ''),
                'price' => (float) ($it['rate'] ?? 0),
                'gst_rate' => (float) (($it['gst_rate'] ?? 0) > 0 ? $it['gst_rate'] : ($base['gst_rate'] ?? 0)),
                'description' => (string) ($base['description'] ?? ''),
                'variants' => [],
                'from_price_list' => true,
            ];
        }
        if ($vid > 0) {
            $vName = '';
            $vCode = '';
            foreach ((array) ($master[$pid]['variants'] ?? []) as $vr) {
                if ((int) ($vr['id'] ?? 0) === $vid) {
                    $vName = (string) ($vr['name'] ?? '');
                    $vCode = (string) ($vr['code'] ?? '');
                    break;
                }
            }
            $variant = [
                'id' => $vid,
                'name' => $vName !== '' ? $vName : ('Variant #' . $vid),
                'code' => $vCode,
                'price' => (float) ($it['rate'] ?? 0),
            ];
            if (!function_exists('crmProductOptionLabel')) {
                require_once __DIR__ . '/quotation_helper.php';
            }
            $variant['label'] = crmProductOptionLabel($out[$pid], $variant);
            $out[$pid]['variants'][] = $variant;
            // Keep product-level price as first PL rate if unset
            if ((float) $out[$pid]['price'] <= 0) {
                $out[$pid]['price'] = (float) ($it['rate'] ?? 0);
            }
        } else {
            $out[$pid]['price'] = (float) ($it['rate'] ?? 0);
            if ((float) ($it['gst_rate'] ?? 0) > 0) {
                $out[$pid]['gst_rate'] = (float) $it['gst_rate'];
            }
        }
    }
    return $out;
}

function getCustomerPriceListId($customerId)
{
    $customerId = (int) $customerId;
    if ($customerId <= 0) {
        return 0;
    }
    $conn = getDBConnection();
    if (!function_exists('ensureCustomerTables')) {
        require_once __DIR__ . '/customer_helper.php';
    }
    ensureCustomerTables($conn);
    $cols = dbTableColumns($conn, 'customers');
    if (!in_array('price_list_id', $cols, true)) {
        return 0;
    }
    $res = $conn->query('SELECT price_list_id FROM customers WHERE id = ' . $customerId . ' LIMIT 1');
    if ($res && ($row = $res->fetch_assoc())) {
        return (int) ($row['price_list_id'] ?? 0);
    }
    return 0;
}

function getPriceListSubcategoryTree()
{
    $conn = getDBConnection();
    if (!function_exists('ensureMasterTables')) {
        require_once __DIR__ . '/master_helper.php';
    }
    ensureMasterTables($conn);
    $tree = [];
    $res = $conn->query(
        "SELECT id, product_category_id, name
         FROM master_product_subcategories
         WHERE status = 'active'
         ORDER BY name ASC"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $cid = (int) ($row['product_category_id'] ?? 0);
            if (!isset($tree[$cid])) {
                $tree[$cid] = [];
            }
            $tree[$cid][] = [
                'id' => (int) $row['id'],
                'name' => (string) ($row['name'] ?? ''),
            ];
        }
    }
    return $tree;
}

/**
 * AJAX: products for Set Price List grid (category / subcategory filters).
 */
function priceListProductsAjaxJson()
{
    $conn = getDBConnection();
    ensurePriceListTables($conn);
    if (!function_exists('ensureMasterTables')) {
        require_once __DIR__ . '/master_helper.php';
    }
    ensureMasterTables($conn);

    $categoryId = (int) ($_POST['product_category_id'] ?? ($_GET['product_category_id'] ?? 0));
    $subcategoryId = (int) ($_POST['product_subcategory_id'] ?? ($_GET['product_subcategory_id'] ?? 0));
    $q = trim((string) ($_POST['q'] ?? ($_GET['q'] ?? '')));

    if ($categoryId <= 0 || $subcategoryId <= 0) {
        return ['ok' => false, 'error' => 'Select category and sub category.', 'data' => []];
    }

    $cols = dbTableColumns($conn, 'master_products');
    $hasGst = in_array('gst_rate', $cols, true);
    $hasCode = in_array('code', $cols, true);
    $gstSelect = $hasGst ? 'p.gst_rate' : '0 AS gst_rate';
    $codeSelect = $hasCode ? 'p.code' : "'' AS code";

    $where = [
        "p.status = 'active'",
        'p.product_category_id = ' . $categoryId,
        'p.product_subcategory_id = ' . $subcategoryId,
    ];
    if ($q !== '') {
        $like = $conn->real_escape_string('%' . $q . '%');
        $where[] = "(p.name LIKE '{$like}'" . ($hasCode ? " OR p.code LIKE '{$like}'" : '') . ')';
    }

    $sql = 'SELECT p.id, p.name, p.unit, p.price, p.product_category_id, p.product_subcategory_id,
                   ' . $codeSelect . ',
                   ' . $gstSelect . ',
                   c.name AS category_name,
                   s.name AS subcategory_name,
                   v.id AS variant_id,
                   v.name AS variant_name,
                   v.code AS variant_code,
                   v.price AS variant_price
            FROM master_products p
            LEFT JOIN master_product_categories c ON c.id = p.product_category_id
            LEFT JOIN master_product_subcategories s ON s.id = p.product_subcategory_id
            LEFT JOIN master_product_variants v ON v.product_id = p.id AND v.status = \'active\'
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY c.name ASC, s.name ASC, p.name ASC, v.id ASC
            LIMIT 2000';
    $res = $conn->query($sql);
    $data = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $vid = (int) ($row['variant_id'] ?? 0);
            $base = round((float) ($vid > 0 ? ($row['variant_price'] ?? 0) : ($row['price'] ?? 0)), 2);
            $gst = round((float) ($row['gst_rate'] ?? 0), 2);
            $code = trim((string) ($vid > 0 && ($row['variant_code'] ?? '') !== '' ? $row['variant_code'] : ($row['code'] ?? '')));
            $data[] = [
                'id'               => (int) $row['id'],
                'variant_id'       => $vid,
                'variant_name'     => (string) ($row['variant_name'] ?? ''),
                'code'             => $code,
                'product_id' => (int) $row['id'],
                'name' => (string) ($row['name'] ?? ''),
                'code' => (string) ($row['code'] ?? ''),
                'unit' => (string) ($row['unit'] ?? ''),
                'base_price' => $base,
                'gst_rate' => $gst,
                'inclusive_price' => round($base * (1 + ($gst / 100)), 2),
                'category_id' => (int) ($row['product_category_id'] ?? 0),
                'subcategory_id' => (int) ($row['product_subcategory_id'] ?? 0),
                'category_name' => (string) ($row['category_name'] ?? ''),
                'subcategory_name' => (string) ($row['subcategory_name'] ?? ''),
            ];
        }
    }
    return ['ok' => true, 'data' => $data];
}

function canAccessPriceListRecord(array $row)
{
    if (!function_exists('canAccessTeamOwnedRecord')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return canAccessTeamOwnedRecord($row, 'price_list', ['created_by']);
}

function savePriceListItems($priceListId, array $data, $userId = 0)
{
    $conn = getDBConnection();
    $priceListId = (int) $priceListId;
    $userId = (int) $userId;
    if ($priceListId <= 0) {
        return;
    }
    $conn->query('DELETE FROM price_list_items WHERE price_list_id = ' . $priceListId);
    $productMap = getPriceListProductOptions();
    $itemCols = dbTableColumns($conn, 'price_list_items');
    if (!in_array('variant_id', $itemCols, true)) {
        @$conn->query("ALTER TABLE price_list_items ADD COLUMN variant_id INT DEFAULT 0");
    }
    if (!in_array('product_variant_id', $itemCols, true)) {
        @$conn->query("ALTER TABLE price_list_items ADD COLUMN product_variant_id INT DEFAULT 0");
    }
    $hasBase = in_array('base_price', $itemCols, true);
    $hasGstCol = in_array('gst_rate', $itemCols, true);
    $hasDisc = in_array('discount_percent', $itemCols, true);

    $pids = $data['product_id'] ?? [];
    if (!is_array($pids)) {
        $pids = [];
    }
    $rates = $data['rate'] ?? [];
    $units = $data['unit'] ?? [];
    $vids = $data['variant_id'] ?? [];
    $bases = $data['base_price'] ?? [];
    $gsts = $data['gst_rate'] ?? [];
    $discs = $data['discount_percent'] ?? [];
    $names = $data['product_name'] ?? [];
    $sort = 0;
    foreach ($pids as $i => $pid) {
        $pid = (int) $pid;
        if ($pid <= 0) {
            continue;
        }
        $vid = isset($vids[$i]) ? (int) $vids[$i] : 0;
        $rate = isset($rates[$i]) ? round((float) $rates[$i], 2) : 0;
        $unit = isset($units[$i]) ? trim((string) $units[$i]) : '';
        $base = isset($bases[$i]) ? round((float) $bases[$i], 2) : 0;
        $gst = isset($gsts[$i]) ? round((float) $gsts[$i], 2) : 0;
        $disc = isset($discs[$i]) ? round((float) $discs[$i], 2) : 0;
        $pName = isset($names[$i]) ? trim((string) $names[$i]) : '';
        if ($pName === '') {
            $pName = (string) ($productMap[$pid]['name'] ?? '');
        }
        if ($unit === '' && isset($productMap[$pid]['unit'])) {
            $unit = (string) $productMap[$pid]['unit'];
        }
        if ($base <= 0 && isset($productMap[$pid]['price'])) {
            $base = round((float) $productMap[$pid]['price'], 2);
        }
        if ($gst <= 0 && isset($productMap[$pid]['gst_rate'])) {
            $gst = round((float) $productMap[$pid]['gst_rate'], 2);
        }
        if ($rate <= 0 && $base > 0) {
            $rate = $disc > 0 ? round($base * (1 - ($disc / 100)), 2) : $base;
        }
        if ($disc <= 0 && $base > 0 && $rate > 0 && $rate < $base) {
            $disc = round((($base - $rate) / $base) * 100, 2);
        }

        $cols = ['price_list_id', 'product_id', 'variant_id', 'product_variant_id', 'product_name', 'unit', 'rate', 'sort_order', 'created_by', 'updated_by'];
        $vals = [
            (string) $priceListId,
            (string) $pid,
            (string) $vid,
            (string) $vid,
            "'" . $conn->real_escape_string($pName) . "'",
            "'" . $conn->real_escape_string($unit) . "'",
            number_format($rate, 2, '.', ''),
            (string) (++$sort),
            (string) $userId,
            (string) $userId,
        ];
        if ($hasBase) {
            array_splice($cols, 5, 0, ['base_price']);
            array_splice($vals, 5, 0, [number_format($base, 2, '.', '')]);
        }
        if ($hasGstCol) {
            $pos = array_search('base_price', $cols, true);
            $insertAt = $pos === false ? 5 : $pos + 1;
            array_splice($cols, $insertAt, 0, ['gst_rate']);
            array_splice($vals, $insertAt, 0, [number_format($gst, 2, '.', '')]);
        }
        if ($hasDisc) {
            $pos = array_search('rate', $cols, true);
            $insertAt = $pos === false ? count($cols) - 3 : $pos + 1;
            array_splice($cols, $insertAt, 0, ['discount_percent']);
            array_splice($vals, $insertAt, 0, [number_format($disc, 2, '.', '')]);
        }
        $conn->query(
            'INSERT INTO price_list_items (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ')'
        );
    }
}

function savePriceList(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensurePriceListTables($conn);
    if (!function_exists('isPriceListNoAuto')) {
        require_once __DIR__ . '/settings.php';
    }
    $id = (int) $id;
    $userId = (int) ($userId > 0 ? $userId : auditUserId());
    $no = trim((string) ($data['price_list_no'] ?? ''));
    $title = trim((string) ($data['title'] ?? ''));
    // Effective dates / remarks / list-no UI removed — auto no + DB defaults
    $effFrom = date('Y-m-d');
    $effToSql = 'NULL';
    $remarks = '';
    if ($title === '') {
        return ['ok' => false, 'error' => 'Title is required.', 'id' => $id];
    }
    if ($id > 0 && $no === '') {
        $existing = getPriceListRow($id);
        $no = trim((string) ($existing['price_list_no'] ?? ''));
    }
    if ($id <= 0 || $no === '') {
        $no = generatePriceListNo($conn);
    }
    $dup = $conn->query(
        "SELECT id FROM price_list WHERE price_list_no = '" . $conn->real_escape_string($no) . "'"
        . ($id > 0 ? ' AND id <> ' . $id : '') . ' LIMIT 1'
    );
    if ($dup && $dup->fetch_assoc()) {
        return ['ok' => false, 'error' => 'Price List No already exists.', 'id' => $id];
    }
    $hasItem = false;
    foreach ((array) ($data['product_id'] ?? []) as $pid) {
        if ((int) $pid > 0) {
            $hasItem = true;
            break;
        }
    }
    if (!$hasItem) {
        return ['ok' => false, 'error' => 'Please add at least one product rate.', 'id' => $id];
    }
    if ($id > 0) {
        $ok = $conn->query(
            "UPDATE price_list SET
                price_list_no = '" . $conn->real_escape_string($no) . "',
                title = '" . $conn->real_escape_string($title) . "',
                updated_by = " . $userId . "
             WHERE id = " . $id
        );
    } else {
        $ok = $conn->query(
            "INSERT INTO price_list
             (price_list_no, title, effective_from, effective_to, remarks, status, created_by, updated_by)
             VALUES (
                '" . $conn->real_escape_string($no) . "',
                '" . $conn->real_escape_string($title) . "',
                '" . $conn->real_escape_string($effFrom) . "',
                " . $effToSql . ",
                '" . $conn->real_escape_string($remarks) . "',
                'active', " . $userId . ", " . $userId . "
             )"
        );
        $id = (int) $conn->insert_id;
    }
    if (!$ok) {
        return ['ok' => false, 'error' => 'Save failed.', 'id' => $id];
    }
    savePriceListItems($id, $data, $userId);
    return ['ok' => true, 'id' => $id, 'price_list_no' => $no];
}

function softDeletePriceList($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE price_list SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy
        . " WHERE id = " . $id . " AND status = 'active'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function restorePriceList($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE price_list SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy
        . " WHERE id = " . $id . " AND status = 'inactive'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function priceListAjaxListJson()
{
    $conn = getDBConnection();
    ensurePriceListTables($conn);
    $dt = crmDtParams(100);
    $q = $dt['search'];
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');
    $canDelete = canAccess('price_list', 'delete');
    $canEdit = canAccess('price_list', 'edit');
    $canView = canAccess('price_list', 'view');
    if (!$canDelete && $recordStatus !== 'active') {
        $recordStatus = 'active';
    }
    $where = [];
    if ($recordStatus === 'active') {
        $where[] = "p.status = 'active'";
    } elseif ($recordStatus === 'inactive') {
        $where[] = "p.status = 'inactive'";
    }
    if (!isAdmin()) {
        if (!canAccess('price_list', 'all_data')) {
            if (canAccess('price_list', 'personal_data')) {
                if (!function_exists('teamScopeSql')) {
                    require_once __DIR__ . '/permission_helper.php';
                }
                $where[] = teamScopeSql('p.created_by');
            } else {
                $where[] = '1=0';
            }
        }
    }
    $whereBase = $where;
    if ($q !== '') {
        $like = $conn->real_escape_string('%' . $q . '%');
        $where[] = "(p.price_list_no LIKE '{$like}' OR p.title LIKE '{$like}')";
    }
    if ($where === []) {
        $where[] = '1=1';
    }
    $whereSql = implode(' AND ', $where);
    $whereBaseSql = implode(' AND ', $whereBase !== [] ? $whereBase : ['1=1']);
    [$recordsTotal, $recordsFiltered, $res] = crmDtQuery(
        $conn,
        'p.*, (SELECT COUNT(*) FROM price_list_items i WHERE i.price_list_id = p.id) AS item_count',
        'price_list p WHERE ' . $whereSql,
        'p.id DESC',
        $dt,
        'price_list p WHERE ' . $whereBaseSql
    );
    $data = [];
    $sr = $dt['start'] + 1;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $isActive = dbIsStatusActive($row['status'] ?? 1);
            $label = (string) ($row['price_list_no'] ?? ('#' . $id));
            $actions = _priceListActionMenu($id, $label, $isActive, $canView, $canEdit, $canDelete);
            if (!function_exists('crmRecordStatusToggleHtml')) {
                require_once __DIR__ . '/record_status_helper.php';
            }
            $recordStatusCell = crmRecordStatusToggleHtml($id, $isActive, [
                'can_toggle' => $canDelete,
                'activate_url' => app_url('price_list/restore.php?id=' . $id),
                'deactivate_url' => app_url('price_list/delete.php?id=' . $id),
            ]);
            $data[] = [
                '<span class="crm-sr">' . ($sr++) . '</span>',
                '<span class="code-badge">' . htmlspecialchars($label) . '</span>',
                htmlspecialchars((string) ($row['title'] ?? '')),
                '<span class="crm-badge">' . (int) ($row['item_count'] ?? 0) . '</span>',
                $recordStatusCell,
                $actions,
            ];
        }
    }
    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}

function _priceListActionMenu($id, $label, $isActive, $canView, $canEdit, $canDelete)
{
    $esc = htmlspecialchars($label);
    $items = '';
    if ($isActive && $canEdit) {
        $items .= '<a href="' . htmlspecialchars(app_url('price_list/edit.php?id=' . $id)) . '" class="crm-action-item"><i class="fa-solid fa-pen"></i><span>Edit</span></a>';
    }
    if ($canView) {
        $items .= '<a href="' . htmlspecialchars(app_url('price_list/view.php?id=' . $id)) . '" class="crm-action-item"><i class="fa-solid fa-eye"></i><span>View</span></a>';
    }
    if ($isActive && $canDelete) {
        $items .= '<a href="' . htmlspecialchars(app_url('price_list/delete.php?id=' . $id)) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . $esc . '"><i class="fa-solid fa-trash"></i><span>Delete</span></a>';
    }
    if ($items === '') {
        return '<span class="crm-cell-empty">—</span>';
    }
    return '<div class="crm-action-menu"><button type="button" class="crm-action-dots" aria-expanded="false"><i class="fa-solid fa-ellipsis-vertical"></i></button><div class="crm-action-dropdown" role="menu" hidden>' . $items . '</div></div>';
}