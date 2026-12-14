<?php
/**
 * Product stock & history
 */

function ensureProductStockTables($conn = null)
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

function getWarehouseOptions()
{
    if (!function_exists('getMasterSelectOptions')) {
        require_once __DIR__ . '/master_helper.php';
    }
    ensureProductStockTables();
    return getMasterSelectOptions('warehouses', 'sort_order ASC, name ASC');
}

/**
 * Current on-hand qty for warehouse + product + variant.
 */
function getProductStockQty($warehouseId, $productId, $variantId = 0)
{
    $conn = getDBConnection();
    ensureProductStockTables($conn);
    $warehouseId = (int) $warehouseId;
    $productId = (int) $productId;
    $variantId = (int) $variantId;
    if ($warehouseId <= 0 || $productId <= 0) {
        return 0.0;
    }
    $res = $conn->query(
        'SELECT qty FROM product_stock WHERE warehouse_id = ' . $warehouseId
        . ' AND product_id = ' . $productId . ' AND variant_id = ' . $variantId . ' LIMIT 1'
    );
    if ($res && ($row = $res->fetch_assoc())) {
        return (float) ($row['qty'] ?? 0);
    }
    return 0.0;
}

/**
 * Apply qty delta at warehouse; writes history row.
 *
 * @return array{ok:bool,qty_after:float,error?:string}
 */
function adjustProductStockQty(
    $warehouseId,
    $productId,
    $variantId,
    $qtyChange,
    $refType,
    $refId,
    $notes,
    $userId = 0
) {
    $conn = getDBConnection();
    ensureProductStockTables($conn);
    $warehouseId = (int) $warehouseId;
    $productId = (int) $productId;
    $variantId = (int) $variantId;
    $qtyChange = round((float) $qtyChange, 3);
    $refId = (int) $refId;
    $userId = (int) ($userId > 0 ? $userId : auditUserId());
    $refType = trim((string) $refType);
    $notes = trim((string) $notes);

    if ($warehouseId <= 0 || $productId <= 0 || abs($qtyChange) < 0.0005) {
        return ['ok' => false, 'error' => 'Invalid stock adjustment.'];
    }

    $conn->begin_transaction();
    try {
        $res = $conn->query(
            'SELECT id, qty FROM product_stock WHERE warehouse_id = ' . $warehouseId
            . ' AND product_id = ' . $productId . ' AND variant_id = ' . $variantId . ' LIMIT 1 FOR UPDATE'
        );
        $row = ($res && ($r = $res->fetch_assoc())) ? $r : null;
        $qtyAfter = round((float) ($row['qty'] ?? 0) + $qtyChange, 3);
        if ($qtyAfter < -0.0005) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Insufficient stock for this warehouse/product.'];
        }
        if ($row) {
            $ok = $conn->query(
                'UPDATE product_stock SET qty = ' . number_format($qtyAfter, 3, '.', '')
                . ', updated_by = ' . $userId . ' WHERE id = ' . (int) $row['id']
            );
        } else {
            $ok = $conn->query(
                'INSERT INTO product_stock (warehouse_id, product_id, variant_id, qty, created_by, updated_by)
                 VALUES (' . $warehouseId . ', ' . $productId . ', ' . $variantId . ', '
                . number_format($qtyAfter, 3, '.', '') . ', ' . $userId . ', ' . $userId . ')'
            );
        }
        if (!$ok) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Stock update failed.'];
        }
        $histOk = $conn->query(
            'INSERT INTO product_stock_history
             (warehouse_id, product_id, variant_id, qty_change, qty_after, ref_type, ref_id, notes, created_by)
             VALUES (' . $warehouseId . ', ' . $productId . ', ' . $variantId . ', '
            . number_format($qtyChange, 3, '.', '') . ', ' . number_format($qtyAfter, 3, '.', '') . ', \''
            . $conn->real_escape_string($refType) . '\', ' . $refId . ', \''
            . $conn->real_escape_string($notes) . '\', ' . $userId . ')'
        );
        if (!$histOk) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Stock history failed.'];
        }
        $conn->commit();
        return ['ok' => true, 'qty_after' => $qtyAfter];
    } catch (Throwable $e) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Stock transaction failed.'];
    }
}

function reverseStockHistoryForRef($refType, $refId, $userId = 0)
{
    $conn = getDBConnection();
    ensureProductStockTables($conn);
    $refType = trim((string) $refType);
    $refId = (int) $refId;
    if ($refType === '' || $refId <= 0) {
        return true;
    }
    $likeEsc = $conn->real_escape_string($refType);
    $res = $conn->query(
        "SELECT * FROM product_stock_history WHERE ref_type = '{$likeEsc}' AND ref_id = " . $refId
        . ' ORDER BY id DESC'
    );
  $rows = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    foreach ($rows as $hist) {
        $rev = adjustProductStockQty(
            (int) ($hist['warehouse_id'] ?? 0),
            (int) ($hist['product_id'] ?? 0),
            (int) ($hist['variant_id'] ?? 0),
            -1 * (float) ($hist['qty_change'] ?? 0),
            $refType . '_rev',
            $refId,
            'Reversal',
            $userId
        );
        if (!$rev['ok']) {
            return false;
        }
    }
    return true;
}

function canAccessProductStockRecord(array $row)
{
    if (!function_exists('canAccessTeamOwnedRecord')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return canAccessTeamOwnedRecord($row, 'product_stock', ['created_by']);
}

/**
 * Available qty badge by min/max thresholds.
 * red: avail < min | orange: avail > min (and <= max) | green: avail > max
 */
function productStockQtyBadgeHtml($qty, $minStock, $maxStock)
{
    $qty = (float) $qty;
    $minStock = (float) $minStock;
    $maxStock = (float) $maxStock;
    $disp = rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.');
    if ($disp === '') {
        $disp = '0';
    }
    $cls = '';
    if ($minStock > 0 || $maxStock > 0) {
        if ($minStock > 0 && $qty < $minStock) {
            $cls = 'is-stock-low';
        } elseif ($maxStock > 0 && $qty > $maxStock) {
            $cls = 'is-stock-over';
        } elseif ($minStock > 0 && $qty > $minStock) {
            $cls = 'is-stock-ok';
        } elseif ($minStock > 0 && abs($qty - $minStock) < 0.0005) {
            $cls = 'is-stock-ok';
        }
    }
    if ($cls === '') {
        return htmlspecialchars($disp);
    }
    return '<span class="stock-qty-badge ' . $cls . '">' . htmlspecialchars($disp) . '</span>';
}

function productStockAjaxListJson()
{
    $conn = getDBConnection();
    ensureProductStockTables($conn);
    $dt = crmDtParams(100);
    $q = $dt['search'];
    $warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
    $categoryId = (int) ($_POST['product_category_id'] ?? 0);
    $subcategoryId = (int) ($_POST['product_subcategory_id'] ?? 0);

    $where = ['1=1'];
    if ($warehouseId > 0) {
        $where[] = 's.warehouse_id = ' . $warehouseId;
    }
    if ($categoryId > 0) {
        $where[] = 'p.product_category_id = ' . $categoryId;
    }
    if ($subcategoryId > 0) {
        $where[] = 'p.product_subcategory_id = ' . $subcategoryId;
    }
    $hasVariants = function_exists('dbTableExists') && dbTableExists($conn, 'master_product_variants');
    $whereBase = $where;
    if ($q !== '') {
        $like = $conn->real_escape_string('%' . $q . '%');
        $qSql = "(p.name LIKE '{$like}' OR IFNULL(p.code,'') LIKE '{$like}'";
        if ($hasVariants) {
            $qSql .= " OR IFNULL(v.name,'') LIKE '{$like}' OR IFNULL(v.code,'') LIKE '{$like}'";
        }
        $qSql .= ')';
        $where[] = $qSql;
    }

    if (!function_exists('getMasterNameMap')) {
        require_once __DIR__ . '/master_helper.php';
    }
    $whMap = getMasterNameMap('warehouses');
    $catMap = getMasterNameMap('product_categories');
    $subMap = getMasterNameMap('product_subcategories');

    $pCols = function_exists('dbTableColumns') ? dbTableColumns($conn, 'master_products') : [];
    $hasPMin = in_array('min_stock_qty', $pCols, true);
    $hasPMax = in_array('max_stock_qty', $pCols, true);

    $selectCols = 's.warehouse_id, s.product_id, s.variant_id, s.qty,'
        . ' p.name AS product_label, p.code AS product_code,'
        . ' p.product_category_id, p.product_subcategory_id'
        . ($hasPMin ? ', p.min_stock_qty AS product_min' : ', 0 AS product_min')
        . ($hasPMax ? ', p.max_stock_qty AS product_max' : ', 0 AS product_max')
        . ($hasVariants
            ? ', v.name AS variant_name, v.code AS variant_code, v.min_stock_qty AS variant_min, v.max_stock_qty AS variant_max'
            : ', NULL AS variant_name, NULL AS variant_code, 0 AS variant_min, 0 AS variant_max');
    $fromJoin = 'product_stock s
            LEFT JOIN master_products p ON p.id = s.product_id'
        . ($hasVariants ? ' LEFT JOIN master_product_variants v ON v.id = s.variant_id' : '');
    $whereSql = implode(' AND ', $where);
    $whereBaseSql = implode(' AND ', $whereBase);
    [$recordsTotal, $recordsFiltered, $res] = crmDtQuery(
        $conn,
        $selectCols,
        $fromJoin . ' WHERE ' . $whereSql,
        's.warehouse_id ASC, p.name ASC, s.variant_id ASC',
        $dt,
        $fromJoin . ' WHERE ' . $whereBaseSql
    );

    $data = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $whName = (string) ($whMap[(int) ($row['warehouse_id'] ?? 0)] ?? '—');
            $catName = (string) ($catMap[(int) ($row['product_category_id'] ?? 0)] ?? '—');
            $subName = (string) ($subMap[(int) ($row['product_subcategory_id'] ?? 0)] ?? '—');
            $vid = (int) ($row['variant_id'] ?? 0);
            $pName = trim((string) ($row['product_label'] ?? ''));
            $vName = trim((string) ($row['variant_name'] ?? ''));
            $pCode = trim((string) ($row['product_code'] ?? ''));
            $vCode = trim((string) ($row['variant_code'] ?? ''));

            $displayName = $pName !== '' ? $pName : ('#' . (int) ($row['product_id'] ?? 0));
            if ($vName !== '') {
                $displayName .= ' - ' . $vName;
            }
            $displayCode = $vCode !== '' ? $vCode : ($pCode !== '' ? $pCode : '—');

            $minStock = $vid > 0 ? (float) ($row['variant_min'] ?? 0) : (float) ($row['product_min'] ?? 0);
            $maxStock = $vid > 0 ? (float) ($row['variant_max'] ?? 0) : (float) ($row['product_max'] ?? 0);
            // If variant row has 0/0, fall back to product thresholds
            if ($vid > 0 && $minStock <= 0 && $maxStock <= 0) {
                $minStock = (float) ($row['product_min'] ?? 0);
                $maxStock = (float) ($row['product_max'] ?? 0);
            }

            $qty = (float) ($row['qty'] ?? 0);
            $minDisp = rtrim(rtrim(number_format($minStock, 3, '.', ''), '0'), '.');
            $maxDisp = rtrim(rtrim(number_format($maxStock, 3, '.', ''), '0'), '.');
            if ($minDisp === '') {
                $minDisp = '0';
            }
            if ($maxDisp === '') {
                $maxDisp = '0';
            }

            $data[] = [
                htmlspecialchars($whName),
                htmlspecialchars($catName !== '' ? $catName : '—'),
                htmlspecialchars($subName !== '' ? $subName : '—'),
                '<span class="stock-prod-name">' . htmlspecialchars($displayName) . '</span>',
                htmlspecialchars($displayCode),
                productStockQtyBadgeHtml($qty, $minStock, $maxStock),
                htmlspecialchars($minDisp),
                htmlspecialchars($maxDisp),
            ];
        }
    }
    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}

function saveManualStockAdjust(array $data, $userId = 0)
{
    if (!canAccess('product_stock', 'edit')) {
        return ['ok' => false, 'error' => 'Not allowed.'];
    }
    $warehouseId = (int) ($data['warehouse_id'] ?? 0);
    $productId = (int) ($data['product_id'] ?? 0);
    $variantId = (int) ($data['variant_id'] ?? 0);
    $newQty = round((float) ($data['new_qty'] ?? 0), 3);
    $notes = trim((string) ($data['notes'] ?? 'Manual adjust'));

    $conn = getDBConnection();
    ensureProductStockTables($conn);
    $res = $conn->query(
        'SELECT qty FROM product_stock WHERE warehouse_id = ' . $warehouseId
        . ' AND product_id = ' . $productId . ' AND variant_id = ' . $variantId . ' LIMIT 1'
    );
    $cur = ($res && ($r = $res->fetch_assoc())) ? (float) ($r['qty'] ?? 0) : 0.0;
    $delta = round($newQty - $cur, 3);
    if (abs($delta) < 0.0005) {
        return ['ok' => true];
    }
    return adjustProductStockQty($warehouseId, $productId, $variantId, $delta, 'adjust', 0, $notes, $userId);
}

/**
 * Add (credit) stock — form like Warehouse / Category / Sub / Product / Qty / Date / Remark.
 * No company field.
 *
 * @return array{ok:bool,error?:string}
 */
function saveManualStockAdd(array $data, $userId = 0)
{
    if (!function_exists('canAccess') || !canAccess('product_stock', 'edit')) {
        return ['ok' => false, 'error' => 'Not allowed.'];
    }
    $warehouseId = (int) ($data['warehouse_id'] ?? 0);
    $productId = (int) ($data['product_id'] ?? 0);
    $variantId = (int) ($data['variant_id'] ?? 0);
    $qty = round((float) ($data['qty'] ?? 0), 3);
    $remark = trim((string) ($data['remark'] ?? $data['notes'] ?? ''));
    $date = trim((string) ($data['stock_date'] ?? ''));
    if ($date !== '' && preg_match('/^\d{2}-\d{2}-\d{4}$/', $date)) {
        $parts = explode('-', $date);
        $date = $parts[2] . '-' . $parts[1] . '-' . $parts[0];
    }
    if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = date('Y-m-d');
    }
    if ($warehouseId <= 0) {
        return ['ok' => false, 'error' => 'Please select Warehouse.'];
    }
    if ($productId <= 0) {
        return ['ok' => false, 'error' => 'Please select Product.'];
    }
    if ($qty <= 0) {
        return ['ok' => false, 'error' => 'Enter Quantity greater than 0.'];
    }
    if ($remark === '') {
        $remark = 'Stock Added on ' . date('d-m-Y', strtotime($date));
    } else {
        $remark = $remark . ' (Date: ' . date('d-m-Y', strtotime($date)) . ')';
    }
    return adjustProductStockQty(
        $warehouseId,
        $productId,
        $variantId,
        $qty,
        'add_stock',
        0,
        $remark,
        $userId
    );
}

/**
 * Products for Add Stock cascade (with variants as separate options).
 *
 * @return list<array{id:int,variant_id:int,name:string,product_category_id:int,product_subcategory_id:int,value:string}>
 */
function getStockAddProductOptions()
{
    $conn = getDBConnection();
    ensureProductStockTables($conn);
    $out = [];
    if (!function_exists('dbTableExists') || !dbTableExists($conn, 'master_products')) {
        return $out;
    }
    $res = $conn->query(
        "SELECT id, name, code, product_category_id, product_subcategory_id
         FROM master_products WHERE status = 'active' ORDER BY name ASC"
    );
    $products = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $products[(int) $row['id']] = $row;
        }
    }
    $variantsByPid = [];
    if (dbTableExists($conn, 'master_product_variants')) {
        $vRes = $conn->query(
            "SELECT id, product_id, name, code FROM master_product_variants
             WHERE status = 'active' ORDER BY sort_order ASC, id ASC"
        );
        if ($vRes) {
            while ($vr = $vRes->fetch_assoc()) {
                $variantsByPid[(int) ($vr['product_id'] ?? 0)][] = $vr;
            }
        }
    }
    foreach ($products as $pid => $p) {
        $baseName = trim((string) ($p['name'] ?? ''));
        $code = trim((string) ($p['code'] ?? ''));
        $catId = (int) ($p['product_category_id'] ?? 0);
        $subId = (int) ($p['product_subcategory_id'] ?? 0);
        $vars = $variantsByPid[$pid] ?? [];
        if (!function_exists('formatCrmProductLabel')) {
            require_once __DIR__ . '/quotation_helper.php';
        }
        if ($vars === []) {
            $out[] = [
                'id' => $pid,
                'variant_id' => 0,
                'name' => formatCrmProductLabel($baseName, '', $code),
                'product_category_id' => $catId,
                'product_subcategory_id' => $subId,
                'value' => $pid . ':0',
            ];
            continue;
        }
        foreach ($vars as $vr) {
            $vName = trim((string) ($vr['name'] ?? ''));
            $vCode = trim((string) ($vr['code'] ?? ''));
            if ($vCode === '') {
                $vCode = $code;
            }
            $out[] = [
                'id' => $pid,
                'variant_id' => (int) ($vr['id'] ?? 0),
                'name' => formatCrmProductLabel($baseName, $vName !== '' ? $vName : 'Variant', $vCode),
                'product_category_id' => $catId,
                'product_subcategory_id' => $subId,
                'value' => $pid . ':' . (int) ($vr['id'] ?? 0),
            ];
        }
    }
    return $out;
}

function productStockHistoryAjaxListJson()
{
    $conn = getDBConnection();
    ensureProductStockTables($conn);
    $dt = crmDtParams(100);
    $q = $dt['search'];
    $warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
    $refTypeFlt = strtolower(trim((string) ($_POST['ref_type'] ?? '')));
    $dateFrom = normalizeDatePost($_POST['date_from'] ?? '');
    $dateTo = normalizeDatePost($_POST['date_to'] ?? '');

    $allowedRefTypes = ['add_stock', 'inward', 'dispatch'];
    if ($refTypeFlt !== '' && !in_array($refTypeFlt, $allowedRefTypes, true)) {
        $refTypeFlt = '';
    }

    $where = ['1=1'];
    if ($warehouseId > 0) {
        $where[] = 'h.warehouse_id = ' . $warehouseId;
    }
    if ($refTypeFlt !== '') {
        $where[] = "h.ref_type = '" . $conn->real_escape_string($refTypeFlt) . "'";
    }
    $hasVariants = function_exists('dbTableExists') && dbTableExists($conn, 'master_product_variants');
    if ($q !== '') {
        $like = $conn->real_escape_string('%' . $q . '%');
        $qSql = "(p.name LIKE '{$like}' OR p.code LIKE '{$like}' OR h.notes LIKE '{$like}' OR h.ref_type LIKE '{$like}'";
        if ($hasVariants) {
            $qSql .= " OR IFNULL(v.name,'') LIKE '{$like}' OR IFNULL(v.code,'') LIKE '{$like}'";
        }
        $qSql .= ')';
        $where[] = $qSql;
    }
    $whereBase = $where;
    if ($dateFrom !== '') {
        $where[] = "DATE(h.created_at) >= '" . $conn->real_escape_string($dateFrom) . "'";
    }
    if ($dateTo !== '') {
        $where[] = "DATE(h.created_at) <= '" . $conn->real_escape_string($dateTo) . "'";
    }

    if (!function_exists('getInquiryUserOptions')) {
        require_once __DIR__ . '/inquiry_helper.php';
    }
    if (!function_exists('formatCrmProductLabel')) {
        require_once __DIR__ . '/quotation_helper.php';
    }
    $userOpts = getInquiryUserOptions();

    $selectCols = 'h.*, p.name AS master_product_name, p.code AS product_code, w.name AS warehouse_name'
        . ($hasVariants
            ? ', v.name AS variant_name, v.code AS variant_code'
            : ', NULL AS variant_name, NULL AS variant_code');
    $fromJoin = 'product_stock_history h
            LEFT JOIN master_products p ON p.id = h.product_id
            LEFT JOIN master_warehouses w ON w.id = h.warehouse_id'
        . ($hasVariants ? ' LEFT JOIN master_product_variants v ON v.id = h.variant_id' : '');
    $whereSql = implode(' AND ', $where);
    $whereBaseSql = implode(' AND ', $whereBase);
    [$recordsTotal, $recordsFiltered, $res] = crmDtQuery(
        $conn,
        $selectCols,
        $fromJoin . ' WHERE ' . $whereSql,
        'h.id DESC',
        $dt,
        $fromJoin . ' WHERE ' . $whereBaseSql
    );
    $rows = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }

    // ref_id = related document PK — resolve to human document no (INW-/DSP-/ST-…)
    $refNos = resolveStockHistoryRefNumbers($rows);

    $data = [];
    $sr = $dt['start'] + 1;
    foreach ($rows as $row) {
        $whName = trim((string) ($row['warehouse_name'] ?? ''));
        if ($whName === '') {
            $whName = '—';
        }
        $pName = trim((string) ($row['master_product_name'] ?? ''));
        if ($pName === '') {
            $pName = '#' . (int) ($row['product_id'] ?? 0);
        }
        $vid = (int) ($row['variant_id'] ?? 0);
        $vName = $vid > 0 ? trim((string) ($row['variant_name'] ?? '')) : '';
        $code = $vid > 0
            ? trim((string) ($row['variant_code'] ?? ''))
            : trim((string) ($row['product_code'] ?? ''));
        if ($vid > 0 && $code === '') {
            $code = trim((string) ($row['product_code'] ?? ''));
        }
        $label = formatCrmProductLabel($pName, $vName, $code);
        $createdAt = (string) ($row['created_at'] ?? '');
        $dateLabel = $createdAt !== '' ? date('d-m-Y H:i', strtotime($createdAt)) : '—';
        $qtyChange = number_format((float) ($row['qty_change'] ?? 0), 3, '.', '');
        $qtyAfter = number_format((float) ($row['qty_after'] ?? 0), 3, '.', '');
        $refType = trim((string) ($row['ref_type'] ?? ''));
        $refTypeLabel = formatStockHistoryRefTypeLabel($refType);
        $refId = (int) ($row['ref_id'] ?? 0);
        $refKey = strtolower($refType) . ':' . $refId;
        $refLabel = ($refId > 0 && isset($refNos[$refKey]) && $refNos[$refKey] !== '')
            ? $refNos[$refKey]
            : ($refId > 0 ? '#' . $refId : '—');
        $notes = trim((string) ($row['notes'] ?? ''));
        $byId = (int) ($row['created_by'] ?? 0);
        $byLabel = (string) ($userOpts[$byId] ?? '—');
        if ($byLabel === '' && $byId > 0) {
            $byLabel = '#' . $byId;
        } elseif ($byLabel === '') {
            $byLabel = '—';
        }
        $data[] = [
            '<span class="crm-sr">' . ($sr++) . '</span>',
            htmlspecialchars($dateLabel),
            htmlspecialchars($whName),
            htmlspecialchars($label),
            '<span class="crm-badge">' . htmlspecialchars($qtyChange) . '</span>',
            '<span class="crm-badge">' . htmlspecialchars($qtyAfter) . '</span>',
            htmlspecialchars($refTypeLabel),
            htmlspecialchars($refLabel),
            htmlspecialchars($notes !== '' ? $notes : '—'),
            htmlspecialchars($byLabel),
        ];
    }
    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}

/**
 * Human-readable ref type for stock history list / filters.
 */
function formatStockHistoryRefTypeLabel($refType)
{
    $key = strtolower(trim((string) $refType));
    $labels = [
        'add_stock' => 'Add Stock',
        'inward' => 'Inward',
        'dispatch' => 'Dispatch',
        'stock_transfer' => 'Stock Transfer',
        'adjust' => 'Adjust',
    ];
    if ($key === '') {
        return '—';
    }
    return $labels[$key] ?? $refType;
}

/**
 * Map history rows' ref_type+ref_id → document number (e.g. INW-2026-0001).
 *
 * @param list<array<string,mixed>> $rows
 * @return array<string,string> keys like "inward:1"
 */
function resolveStockHistoryRefNumbers(array $rows)
{
    $conn = getDBConnection();
    $byType = [
        'inward' => [],
        'dispatch' => [],
        'stock_transfer' => [],
    ];
    foreach ($rows as $row) {
        $type = strtolower(trim((string) ($row['ref_type'] ?? '')));
        $id = (int) ($row['ref_id'] ?? 0);
        if ($id <= 0 || !isset($byType[$type])) {
            continue;
        }
        $byType[$type][$id] = true;
    }

    $map = [];
    $sources = [
        'inward' => ['table' => 'inwards', 'col' => 'inward_no'],
        'dispatch' => ['table' => 'dispatch', 'col' => 'dispatch_no'],
        'stock_transfer' => ['table' => 'stock_transfers', 'col' => 'transfer_no'],
    ];
    foreach ($sources as $type => $cfg) {
        $ids = array_keys($byType[$type]);
        if ($ids === []) {
            continue;
        }
        $idList = implode(',', array_map('intval', $ids));
        $col = $cfg['col'];
        $table = $cfg['table'];
        // Query directly — skip silently if table missing
        $tres = @$conn->query(
            'SELECT id, `' . $col . '` AS doc_no FROM `' . $table . '` WHERE id IN (' . $idList . ')'
        );
        if (!$tres) {
            continue;
        }
        while ($trow = $tres->fetch_assoc()) {
            $tid = (int) ($trow['id'] ?? 0);
            $no = trim((string) ($trow['doc_no'] ?? ''));
            if ($tid > 0 && $no !== '') {
                $map[$type . ':' . $tid] = $no;
            }
        }
    }

    // Fallback: parse document no from notes when lookup missed
    foreach ($rows as $row) {
        $type = strtolower(trim((string) ($row['ref_type'] ?? '')));
        $id = (int) ($row['ref_id'] ?? 0);
        if ($id <= 0 || !isset($byType[$type])) {
            continue;
        }
        $key = $type . ':' . $id;
        if (!empty($map[$key])) {
            continue;
        }
        $notes = (string) ($row['notes'] ?? '');
        if ($type === 'inward' && preg_match('/\b(INW-[A-Z0-9\-]+)\b/i', $notes, $m)) {
            $map[$key] = strtoupper($m[1]);
        } elseif ($type === 'dispatch' && preg_match('/\b(DSP-[A-Z0-9\-]+)\b/i', $notes, $m)) {
            $map[$key] = strtoupper($m[1]);
        } elseif ($type === 'stock_transfer' && preg_match('/\b(ST-[A-Z0-9\-]+)\b/i', $notes, $m)) {
            $map[$key] = strtoupper($m[1]);
        }
    }

    return $map;
}