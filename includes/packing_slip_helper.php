<?php
/**
 * Packing slip helper
 */

function ensurePackingSlipTables($conn = null)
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
    // Ensure packing slip item columns (older DBs may miss these)
    if (function_exists('dbAddColumnIfMissing') && function_exists('dbTableExists') && dbTableExists($conn, 'packing_slip_items')) {
        $log = [];
        dbAddColumnIfMissing($conn, 'packing_slip_items', 'dispatch_item_id', 'INT NOT NULL DEFAULT 0 AFTER packing_slip_id', $log);
        dbAddColumnIfMissing($conn, 'packing_slip_items', 'variant_id', 'INT NOT NULL DEFAULT 0 AFTER product_id', $log);
        dbAddColumnIfMissing($conn, 'packing_slip_items', 'packing_type_id', 'INT NOT NULL DEFAULT 0 AFTER product_name', $log);
        dbAddColumnIfMissing($conn, 'packing_slip_items', 'carton_no', 'VARCHAR(120) DEFAULT NULL AFTER packing_type_id', $log);
        dbAddColumnIfMissing($conn, 'packing_slip_items', 'weight', 'DECIMAL(12,3) NOT NULL DEFAULT 0.000 AFTER qty', $log);
        if (function_exists('dbTableExists') && dbTableExists($conn, 'packing_slips')) {
            dbAddColumnIfMissing($conn, 'packing_slips', 'actual_weight', 'DECIMAL(12,3) NOT NULL DEFAULT 0.000 AFTER packages_count', $log);
        }
        if (function_exists('dbTableColumnsCacheClear')) {
            dbTableColumnsCacheClear('packing_slip_items');
            dbTableColumnsCacheClear('packing_slips');
        }
    }
}

function generatePackingSlipNo($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensurePackingSlipTables($conn);
    if (!function_exists('getPackingSlipNoPrefix')) {
        require_once __DIR__ . '/settings.php';
    }
    $code = getPackingSlipNoPrefix();
    $year = date('Y');
    $prefix = $code . '-' . $year . '-';
    $likeEsc = $conn->real_escape_string($prefix . '%');
    $res = $conn->query(
        "SELECT packing_slip_no FROM packing_slips WHERE packing_slip_no LIKE '{$likeEsc}' ORDER BY id DESC LIMIT 1"
    );
    $last = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    $next = 1;
    if ($last && preg_match('/(\d+)$/', (string) ($last['packing_slip_no'] ?? ''), $m)) {
        $next = ((int) $m[1]) + 1;
    }
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

function getPackingSlipRow($id)
{
    $conn = getDBConnection();
    ensurePackingSlipTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM packing_slips WHERE id = ' . $id . ' LIMIT 1');
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

function getPackingSlipItems($packingSlipId)
{
    $conn = getDBConnection();
    $packingSlipId = (int) $packingSlipId;
    $rows = [];
    if ($packingSlipId <= 0) {
        return $rows;
    }
    $cols = function_exists('dbTableColumns') ? dbTableColumns($conn, 'packing_slip_items') : [];
    $select = 'psi.*';
    $joins = '';
    $hasTypeCol = in_array('packing_type_id', $cols, true);
    if ($hasTypeCol && function_exists('dbTableExists') && dbTableExists($conn, 'master_packing_types')) {
        $select .= ', pt.name AS packing_type_name';
        $joins .= ' LEFT JOIN master_packing_types pt ON pt.id = psi.packing_type_id';
    }
    if (function_exists('dbTableExists') && dbTableExists($conn, 'master_products')) {
        $select .= ', mp.hsn AS product_hsn';
        $joins .= ' LEFT JOIN master_products mp ON mp.id = psi.product_id';
    }
    $res = $conn->query(
        'SELECT ' . $select . ' FROM packing_slip_items psi' . $joins
        . ' WHERE psi.packing_slip_id = ' . $packingSlipId
        . ' ORDER BY psi.sort_order ASC, psi.id ASC'
    );
    if (!$res) {
        // Fallback without joins if schema is older / incomplete
        $res = $conn->query(
            'SELECT * FROM packing_slip_items WHERE packing_slip_id = ' . $packingSlipId
            . ' ORDER BY sort_order ASC, id ASC'
        );
    }
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            if (trim((string) ($row['hsn'] ?? '')) === '' && trim((string) ($row['product_hsn'] ?? '')) !== '') {
                $row['hsn'] = $row['product_hsn'];
            }
            $rows[] = $row;
        }
    }
    return $rows;
}

/**
 * View page context for packing slip document.
 *
 * @return array{dispatch:?array,so:?array,customer:?array,company:string,logo:?string}
 */
function getPackingSlipViewContext(array $packingRow)
{
    $ctx = [
        'dispatch' => null,
        'so' => null,
        'customer' => null,
        'company' => '',
        'logo' => null,
    ];
    if (!function_exists('getCompanyName')) {
        require_once __DIR__ . '/settings.php';
    }
    $ctx['company'] = (string) getCompanyName();
    $ctx['logo'] = function_exists('getCompanyLogo') ? getCompanyLogo() : null;

    $dispatchId = (int) ($packingRow['dispatch_id'] ?? 0);
    if ($dispatchId > 0) {
        if (!function_exists('getDispatchRow')) {
            require_once __DIR__ . '/dispatch_helper.php';
        }
        $ctx['dispatch'] = getDispatchRow($dispatchId);
    }
    $soId = (int) ($packingRow['sales_order_id'] ?? ($ctx['dispatch']['sales_order_id'] ?? 0));
    if ($soId > 0) {
        if (!function_exists('getSalesOrderRow')) {
            require_once __DIR__ . '/sales_order_helper.php';
        }
        $ctx['so'] = getSalesOrderRow($soId);
    }
    $custId = (int) (($ctx['so']['customer_id'] ?? 0) ?: ($packingRow['customer_id'] ?? 0));
    if ($custId > 0) {
        $conn = getDBConnection();
        if (function_exists('dbTableExists') && dbTableExists($conn, 'customers')) {
            $cres = $conn->query('SELECT * FROM customers WHERE id = ' . $custId . ' LIMIT 1');
            if ($cres && ($crow = $cres->fetch_assoc())) {
                $ctx['customer'] = $crow;
            }
        }
    }
    return $ctx;
}

function getPackingSlipSalesOrderOptions()
{
    if (!function_exists('getDispatchSalesOrderOptions')) {
        require_once __DIR__ . '/dispatch_helper.php';
    }
    return getDispatchSalesOrderOptions();
}

function canAccessPackingSlipRecord(array $row)
{
    if (!function_exists('canAccessTeamOwnedRecord')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return canAccessTeamOwnedRecord($row, 'packing_slips', ['created_by']);
}

/**
 * Packed qty by dispatch_item_id (active packing slips only).
 *
 * @return array<int,float>
 */
function getPackedQtyByDispatchItem($dispatchId, $excludePackingSlipId = 0)
{
    $conn = getDBConnection();
    ensurePackingSlipTables($conn);
    $dispatchId = (int) $dispatchId;
    $excludePackingSlipId = (int) $excludePackingSlipId;
    $out = [];
    if ($dispatchId <= 0) {
        return $out;
    }
    $sql = 'SELECT psi.dispatch_item_id, SUM(psi.qty) AS packed_qty
            FROM packing_slip_items psi
            INNER JOIN packing_slips ps ON ps.id = psi.packing_slip_id
            WHERE ps.dispatch_id = ' . $dispatchId . " AND ps.status = 'active'";
    if ($excludePackingSlipId > 0) {
        $sql .= ' AND ps.id <> ' . $excludePackingSlipId;
    }
    $sql .= ' GROUP BY psi.dispatch_item_id';
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $di = (int) ($row['dispatch_item_id'] ?? 0);
            if ($di > 0) {
                $out[$di] = (float) ($row['packed_qty'] ?? 0);
            }
        }
    }
    return $out;
}

/**
 * Dispatch lines for packing UI (requested / remaining / stock).
 *
 * @return list<array>
 */
function getDispatchPackingLines($dispatchId, $excludePackingSlipId = 0)
{
    if (!function_exists('getDispatchRow') || !function_exists('getDispatchItems')) {
        require_once __DIR__ . '/dispatch_helper.php';
    }
    if (!function_exists('getProductStockQty')) {
        require_once __DIR__ . '/product_stock_helper.php';
    }
    $dispatch = getDispatchRow((int) $dispatchId);
    if (!$dispatch) {
        return [];
    }
    $warehouseId = (int) ($dispatch['warehouse_id'] ?? 0);
    $items = getDispatchItems((int) $dispatchId);
    $packed = getPackedQtyByDispatchItem((int) $dispatchId, $excludePackingSlipId);
    $lines = [];
    foreach ($items as $it) {
        $diId = (int) ($it['id'] ?? 0);
        $pid = (int) ($it['product_id'] ?? 0);
        $vid = (int) ($it['variant_id'] ?? 0);
        $req = (float) ($it['qty'] ?? 0);
        $done = (float) ($packed[$diId] ?? 0);
        $remaining = max(0, round($req - $done, 2));
        $lines[] = [
            'dispatch_item_id' => $diId,
            'product_id' => $pid,
            'variant_id' => $vid,
            'product_name' => (string) ($it['product_name'] ?? ($it['so_product_name'] ?? '')),
            'unit' => (string) ($it['unit'] ?? ''),
            'requested_qty' => $req,
            'packed_qty' => $done,
            'remaining_qty' => $remaining,
            'stock_qty' => $warehouseId > 0 ? getProductStockQty($warehouseId, $pid, $vid) : 0.0,
        ];
    }
    return $lines;
}

/**
 * Context for Create/Edit Packing Slip from a dispatch.
 *
 * @return array{dispatch:?array,so:?array,customer:?array,company:string,lines:list<array>,price_list:string}
 */
function getPackingSlipFormContext($dispatchId, $excludePackingSlipId = 0)
{
    $ctx = [
        'dispatch' => null,
        'so' => null,
        'customer' => null,
        'company' => '',
        'lines' => [],
        'price_list' => '-',
    ];
    if (!function_exists('getDispatchRow')) {
        require_once __DIR__ . '/dispatch_helper.php';
    }
    if (!function_exists('getCompanyName')) {
        require_once __DIR__ . '/settings.php';
    }
    $dispatchId = (int) $dispatchId;
    if ($dispatchId <= 0) {
        return $ctx;
    }
    $dispatch = getDispatchRow($dispatchId);
    if (!$dispatch) {
        return $ctx;
    }
    $ctx['dispatch'] = $dispatch;
    $ctx['company'] = (string) getCompanyName();
    $ctx['lines'] = getDispatchPackingLines($dispatchId, $excludePackingSlipId);
    $soId = (int) ($dispatch['sales_order_id'] ?? 0);
    if ($soId > 0) {
        if (!function_exists('getSalesOrderRow')) {
            require_once __DIR__ . '/sales_order_helper.php';
        }
        $so = getSalesOrderRow($soId);
        $ctx['so'] = $so;
        $custId = (int) ($so['customer_id'] ?? ($dispatch['customer_id'] ?? 0));
        if ($custId > 0) {
            $conn = getDBConnection();
            if (function_exists('dbTableExists') && dbTableExists($conn, 'customers')) {
                $cres = $conn->query('SELECT * FROM customers WHERE id = ' . $custId . ' LIMIT 1');
                if ($cres && ($crow = $cres->fetch_assoc())) {
                    $ctx['customer'] = $crow;
                    $plId = (int) ($crow['price_list_id'] ?? 0);
                    if ($plId > 0 && dbTableExists($conn, 'price_list')) {
                        $plRes = $conn->query('SELECT title, price_list_no FROM price_list WHERE id = ' . $plId . ' LIMIT 1');
                        if ($plRes && ($pl = $plRes->fetch_assoc())) {
                            $label = trim((string) ($pl['title'] ?? ''));
                            if ($label === '') {
                                $label = trim((string) ($pl['price_list_no'] ?? ''));
                            }
                            if ($label !== '') {
                                $ctx['price_list'] = $label;
                            }
                        }
                    }
                }
            }
        }
    }
    return $ctx;
}

function savePackingSlipItems($packingSlipId, array $data, $userId = 0)
{
    $conn = getDBConnection();
    $packingSlipId = (int) $packingSlipId;
    $userId = (int) $userId;
    $conn->query('DELETE FROM packing_slip_items WHERE packing_slip_id = ' . $packingSlipId);
    $pids = $data['product_id'] ?? [];
    $vids = $data['variant_id'] ?? [];
    $diIds = $data['dispatch_item_id'] ?? [];
    $qtys = $data['qty'] ?? [];
    $weights = $data['weight'] ?? [];
    $units = $data['unit'] ?? [];
    $names = $data['product_name'] ?? [];
    $cartons = $data['carton_no'] ?? [];
    $typeIds = $data['item_packing_type_id'] ?? [];
    $sort = 0;
    if (!is_array($pids)) {
        return;
    }
    $hasExtra = function_exists('dbTableColumns')
        && in_array('carton_no', dbTableColumns($conn, 'packing_slip_items'), true);
    foreach ($pids as $i => $pid) {
        $pid = (int) $pid;
        $qty = isset($qtys[$i]) ? round((float) $qtys[$i], 2) : 0;
        if ($pid <= 0 || $qty <= 0) {
            continue;
        }
        $vid = isset($vids[$i]) ? (int) $vids[$i] : 0;
        $diId = isset($diIds[$i]) ? (int) $diIds[$i] : 0;
        $unit = isset($units[$i]) ? trim((string) $units[$i]) : '';
        $pName = isset($names[$i]) ? trim((string) $names[$i]) : '';
        $carton = isset($cartons[$i]) ? trim((string) $cartons[$i]) : '';
        $typeId = isset($typeIds[$i]) ? (int) $typeIds[$i] : 0;
        $weight = isset($weights[$i]) ? round((float) $weights[$i], 3) : 0;
        if ($hasExtra) {
            $conn->query(
                'INSERT INTO packing_slip_items
                 (packing_slip_id, dispatch_item_id, product_id, variant_id, product_name, packing_type_id, carton_no, qty, weight, unit, sort_order, created_by, updated_by)
                 VALUES (' . $packingSlipId . ', ' . $diId . ', ' . $pid . ', ' . $vid . ', \''
                . $conn->real_escape_string($pName) . '\', ' . $typeId . ', \''
                . $conn->real_escape_string($carton) . '\', ' . number_format($qty, 2, '.', '') . ', '
                . number_format($weight, 3, '.', '') . ', \''
                . $conn->real_escape_string($unit) . '\', ' . (++$sort) . ', ' . $userId . ', ' . $userId . ')'
            );
        } else {
            $conn->query(
                'INSERT INTO packing_slip_items
                 (packing_slip_id, product_id, product_name, qty, unit, sort_order, created_by, updated_by)
                 VALUES (' . $packingSlipId . ', ' . $pid . ', \''
                . $conn->real_escape_string($pName) . '\', ' . number_format($qty, 2, '.', '') . ', \''
                . $conn->real_escape_string($unit) . '\', ' . (++$sort) . ', ' . $userId . ', ' . $userId . ')'
            );
        }
    }
}

function savePackingSlip(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensurePackingSlipTables($conn);
    if (!function_exists('isPackingSlipNoAuto')) {
        require_once __DIR__ . '/settings.php';
    }
    $id = (int) $id;
    $userId = (int) ($userId > 0 ? $userId : auditUserId());
    $no = trim((string) ($data['packing_slip_no'] ?? ''));
    $date = trim((string) ($data['packing_date'] ?? date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = date('Y-m-d');
    }
    $soId = (int) ($data['sales_order_id'] ?? 0);
    $dispatchId = (int) ($data['dispatch_id'] ?? 0);
    $packingTypeId = (int) ($data['packing_type_id'] ?? 0);
    $packagesCount = max(1, (int) ($data['packages_count'] ?? 1));
    $actualWeight = round((float) ($data['actual_weight'] ?? 0), 3);
    $remarks = trim((string) ($data['remarks'] ?? ''));

    if ($dispatchId > 0) {
        if (!function_exists('getDispatchRow')) {
            require_once __DIR__ . '/dispatch_helper.php';
        }
        $dispatch = getDispatchRow($dispatchId);
        if (!$dispatch) {
            return ['ok' => false, 'error' => 'Dispatch not found.', 'id' => $id];
        }
        if ($soId <= 0) {
            $soId = (int) ($dispatch['sales_order_id'] ?? 0);
        }
    }
    if ($soId <= 0) {
        return ['ok' => false, 'error' => 'Please select a Sales Order.', 'id' => $id];
    }
    if (!function_exists('getSalesOrderRow')) {
        require_once __DIR__ . '/sales_order_helper.php';
    }
    $so = getSalesOrderRow($soId);
    if (!$so) {
        return ['ok' => false, 'error' => 'Sales Order not found.', 'id' => $id];
    }
    $customerId = (int) ($so['customer_id'] ?? 0);
    $customerName = trim((string) ($so['customer_name'] ?? ($so['company_name'] ?? '')));
    if ($customerName === '' && $dispatchId > 0) {
        $customerName = trim((string) ($dispatch['customer_name'] ?? ''));
    }
    if ($id <= 0 && (isPackingSlipNoAuto() || $no === '')) {
        $no = generatePackingSlipNo($conn);
    }
    if ($no === '') {
        return ['ok' => false, 'error' => 'Packing Slip No is required.', 'id' => $id];
    }

    $pids = (array) ($data['product_id'] ?? []);
    $qtys = (array) ($data['qty'] ?? []);
    $diIds = (array) ($data['dispatch_item_id'] ?? []);
    $typeIds = (array) ($data['item_packing_type_id'] ?? []);
    $cartons = (array) ($data['carton_no'] ?? []);
    $hasQty = false;
    $needByDi = [];
    foreach ($pids as $i => $pid) {
        $qty = isset($qtys[$i]) ? round((float) $qtys[$i], 2) : 0;
        if ((int) $pid > 0 && $qty > 0) {
            $hasQty = true;
            $di = isset($diIds[$i]) ? (int) $diIds[$i] : 0;
            if ($di > 0) {
                $needByDi[$di] = ($needByDi[$di] ?? 0) + $qty;
            }
            if ((int) ($typeIds[$i] ?? 0) <= 0) {
                return ['ok' => false, 'error' => 'Please select Packing Type for all items.', 'id' => $id];
            }
            if (trim((string) ($cartons[$i] ?? '')) === '') {
                return ['ok' => false, 'error' => 'Please enter Cartoon No for all items.', 'id' => $id];
            }
        }
    }
    if (!$hasQty) {
        return ['ok' => false, 'error' => 'Add at least one packing slip item.', 'id' => $id];
    }

    if ($dispatchId > 0) {
        $lines = getDispatchPackingLines($dispatchId, $id);
        $byDi = [];
        foreach ($lines as $ln) {
            $byDi[(int) $ln['dispatch_item_id']] = $ln;
        }
        foreach ($needByDi as $di => $need) {
            $rem = isset($byDi[$di]) ? (float) $byDi[$di]['remaining_qty'] : 0.0;
            if ($need - $rem > 0.0005) {
                return [
                    'ok' => false,
                    'error' => 'Quantity cannot be greater than remaining quantity ('
                        . number_format($rem, 2) . ').',
                    'id' => $id,
                ];
            }
        }
        // Default header packing type from first item row if not set
        if ($packingTypeId <= 0) {
            $typeIds = (array) ($data['item_packing_type_id'] ?? []);
            foreach ($typeIds as $tid) {
                if ((int) $tid > 0) {
                    $packingTypeId = (int) $tid;
                    break;
                }
            }
        }
    }

    $hasActual = function_exists('dbTableColumns')
        && in_array('actual_weight', dbTableColumns($conn, 'packing_slips'), true);

    if ($id > 0) {
        $sql = "UPDATE packing_slips SET
                packing_slip_no = '" . $conn->real_escape_string($no) . "',
                packing_date = '" . $conn->real_escape_string($date) . "',
                sales_order_id = " . $soId . ",
                dispatch_id = " . $dispatchId . ",
                packing_type_id = " . $packingTypeId . ",
                customer_id = " . $customerId . ",
                customer_name = '" . $conn->real_escape_string($customerName) . "',
                packages_count = " . $packagesCount . ",
                remarks = '" . $conn->real_escape_string($remarks) . "',
                updated_by = " . $userId;
        if ($hasActual) {
            $sql .= ', actual_weight = ' . number_format($actualWeight, 3, '.', '');
        }
        $sql .= ' WHERE id = ' . $id;
        $ok = $conn->query($sql);
    } else {
        if ($hasActual) {
            $ok = $conn->query(
                "INSERT INTO packing_slips
                 (packing_slip_no, packing_date, sales_order_id, dispatch_id, packing_type_id,
                  customer_id, customer_name, packages_count, actual_weight, remarks, status, created_by, updated_by)
                 VALUES (
                    '" . $conn->real_escape_string($no) . "',
                    '" . $conn->real_escape_string($date) . "',
                    " . $soId . ", " . $dispatchId . ", " . $packingTypeId . ",
                    " . $customerId . ", '" . $conn->real_escape_string($customerName) . "',
                    " . $packagesCount . ", " . number_format($actualWeight, 3, '.', '') . ",
                    '" . $conn->real_escape_string($remarks) . "',
                    'active', " . $userId . ", " . $userId . "
                 )"
            );
        } else {
            $ok = $conn->query(
                "INSERT INTO packing_slips
                 (packing_slip_no, packing_date, sales_order_id, dispatch_id, packing_type_id,
                  customer_id, customer_name, packages_count, remarks, status, created_by, updated_by)
                 VALUES (
                    '" . $conn->real_escape_string($no) . "',
                    '" . $conn->real_escape_string($date) . "',
                    " . $soId . ", " . $dispatchId . ", " . $packingTypeId . ",
                    " . $customerId . ", '" . $conn->real_escape_string($customerName) . "',
                    " . $packagesCount . ",
                    '" . $conn->real_escape_string($remarks) . "',
                    'active', " . $userId . ", " . $userId . "
                 )"
            );
        }
        $id = (int) $conn->insert_id;
    }
    if (!$ok) {
        return ['ok' => false, 'error' => 'Save failed.', 'id' => $id];
    }
    savePackingSlipItems($id, $data, $userId);
    return ['ok' => true, 'id' => $id, 'packing_slip_no' => $no];
}

function softDeletePackingSlip($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE packing_slips SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy
        . " WHERE id = " . $id . " AND status = 'active'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function restorePackingSlip($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE packing_slips SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy
        . " WHERE id = " . $id . " AND status = 'inactive'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function packingSlipAjaxListJson()
{
    $conn = getDBConnection();
    ensurePackingSlipTables($conn);
    $dt = crmDtParams(100);
    $q = $dt['search'];
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');
    $canDelete = canAccess('packing_slips', 'delete');
    $canEdit = canAccess('packing_slips', 'edit');
    $canView = canAccess('packing_slips', 'view');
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
        if (!canAccess('packing_slips', 'all_data')) {
            if (canAccess('packing_slips', 'personal_data')) {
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
        $where[] = "(p.packing_slip_no LIKE '{$like}' OR p.customer_name LIKE '{$like}' OR so.sales_order_no LIKE '{$like}')";
    }
    if ($where === []) {
        $where[] = '1=1';
    }
    $joinFrom = 'packing_slips p
         LEFT JOIN sales_orders so ON so.id = p.sales_order_id
         LEFT JOIN master_packing_types pt ON pt.id = p.packing_type_id';
    $whereSql = implode(' AND ', $where);
    $whereBaseSql = implode(' AND ', $whereBase !== [] ? $whereBase : ['1=1']);
    [$recordsTotal, $recordsFiltered, $res] = crmDtQuery(
        $conn,
        'p.*, so.sales_order_no, pt.name AS packing_type_name',
        $joinFrom . ' WHERE ' . $whereSql,
        'p.id DESC',
        $dt,
        $joinFrom . ' WHERE ' . $whereBaseSql
    );
    $data = [];
    $sr = $dt['start'] + 1;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $isActive = dbIsStatusActive($row['status'] ?? 1);
            $label = (string) ($row['packing_slip_no'] ?? '');
            $items = '';
            if ($isActive && $canEdit) {
                $items .= '<a href="' . htmlspecialchars(app_url('packing_slips/edit.php?id=' . $id)) . '" class="crm-action-item"><i class="fa-solid fa-pen"></i><span>Edit</span></a>';
            }
            if ($canView) {
                $items .= '<a href="' . htmlspecialchars(app_url('packing_slips/view.php?id=' . $id)) . '" class="crm-action-item"><i class="fa-solid fa-eye"></i><span>View</span></a>';
            }
            if ($isActive && $canDelete) {
                $items .= '<a href="' . htmlspecialchars(app_url('packing_slips/delete.php?id=' . $id)) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . htmlspecialchars($label) . '"><i class="fa-solid fa-trash"></i><span>Delete</span></a>';
            }
            $actions = $items === '' ? '<span class="crm-cell-empty">—</span>'
                : '<div class="crm-action-menu"><button type="button" class="crm-action-dots"><i class="fa-solid fa-ellipsis-vertical"></i></button><div class="crm-action-dropdown" hidden>' . $items . '</div></div>';
            if (!function_exists('crmRecordStatusToggleHtml')) {
                require_once __DIR__ . '/record_status_helper.php';
            }
            $recordStatusCell = crmRecordStatusToggleHtml($id, $isActive, [
                'can_toggle' => $canDelete,
                'activate_url' => app_url('packing_slips/restore.php?id=' . $id),
                'deactivate_url' => app_url('packing_slips/delete.php?id=' . $id),
            ]);
            $packingDate = (string) ($row['packing_date'] ?? '');
            $data[] = [
                '<span class="crm-sr">' . ($sr++) . '</span>',
                '<span class="code-badge">' . htmlspecialchars($label) . '</span>',
                htmlspecialchars($packingDate !== '' ? date('d-m-Y', strtotime($packingDate)) : '—'),
                htmlspecialchars((string) ($row['sales_order_no'] ?? '—')),
                htmlspecialchars((string) ($row['packing_type_name'] ?? '—')),
                htmlspecialchars((string) ($row['customer_name'] ?? '')),
                (string) (int) ($row['packages_count'] ?? 0),
                $recordStatusCell,
                $actions,
            ];
        }
    }
    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}