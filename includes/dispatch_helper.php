<?php
/**
 * Dispatch helper
 */

function ensureDispatchTables($conn = null)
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

function generateDispatchNo($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensureDispatchTables($conn);
    if (!function_exists('getDispatchNoPrefix')) {
        require_once __DIR__ . '/settings.php';
    }
    $code = getDispatchNoPrefix();
    $year = date('Y');
    $prefix = $code . '-' . $year . '-';
    $likeEsc = $conn->real_escape_string($prefix . '%');
    $res = $conn->query(
        "SELECT dispatch_no FROM dispatch WHERE dispatch_no LIKE '{$likeEsc}' ORDER BY id DESC LIMIT 1"
    );
    $last = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    $next = 1;
    if ($last && preg_match('/(\d+)$/', (string) ($last['dispatch_no'] ?? ''), $m)) {
        $next = ((int) $m[1]) + 1;
    }
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

function getDispatchRow($id)
{
    $conn = getDBConnection();
    ensureDispatchTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM dispatch WHERE id = ' . $id . ' LIMIT 1');
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

function getDispatchItems($dispatchId)
{
    $conn = getDBConnection();
    $dispatchId = (int) $dispatchId;
    $rows = [];
    if ($dispatchId <= 0) {
        return $rows;
    }
    $hasSoItems = function_exists('dbTableExists') && dbTableExists($conn, 'sales_order_items');
    $hasProducts = function_exists('dbTableExists') && dbTableExists($conn, 'master_products');
    $hasVariants = function_exists('dbTableExists') && dbTableExists($conn, 'master_product_variants');
    $select = 'di.*';
    $joins = '';
    if ($hasSoItems) {
        $select .= ', soi.hsn AS so_hsn, soi.product_name AS so_product_name';
        $joins .= ' LEFT JOIN sales_order_items soi ON soi.id = di.sales_order_item_id';
    }
    if ($hasProducts) {
        $select .= ', mp.description AS product_description, mp.hsn AS product_hsn';
        $joins .= ' LEFT JOIN master_products mp ON mp.id = di.product_id';
    }
    if ($hasVariants) {
        $select .= ', mpv.description AS variant_description';
        $joins .= ' LEFT JOIN master_product_variants mpv ON mpv.id = di.variant_id';
    }
    $res = $conn->query(
        'SELECT ' . $select . ' FROM dispatch_items di' . $joins
        . ' WHERE di.dispatch_id = ' . $dispatchId
        . ' ORDER BY di.sort_order ASC, di.id ASC'
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            if (trim((string) ($row['hsn'] ?? '')) === '') {
                if (trim((string) ($row['so_hsn'] ?? '')) !== '') {
                    $row['hsn'] = $row['so_hsn'];
                } elseif (trim((string) ($row['product_hsn'] ?? '')) !== '') {
                    $row['hsn'] = $row['product_hsn'];
                }
            }
            $desc = trim((string) ($row['description'] ?? ''));
            if ($desc === '') {
                $desc = trim((string) ($row['variant_description'] ?? ''));
            }
            if ($desc === '') {
                $desc = trim((string) ($row['product_description'] ?? ''));
            }
            $row['description'] = $desc;
            $rows[] = $row;
        }
    }
    return $rows;
}

/**
 * Extra context for Dispatch View page (SO + customer fields).
 *
 * @return array{so:?array,customer:?array,is_full:bool}
 */
function getDispatchViewContext(array $dispatchRow)
{
    $ctx = ['so' => null, 'customer' => null, 'is_full' => false];
    $soId = (int) ($dispatchRow['sales_order_id'] ?? 0);
    if ($soId <= 0) {
        return $ctx;
    }
    if (!function_exists('getSalesOrderRow')) {
        require_once __DIR__ . '/sales_order_helper.php';
    }
    $so = getSalesOrderRow($soId);
    $ctx['so'] = $so;
    if ($so && function_exists('getFullDispatchedSalesStatusId')) {
        $ctx['is_full'] = ((int) ($so['sales_status_id'] ?? 0) === getFullDispatchedSalesStatusId());
    }
    $custId = (int) ($so['customer_id'] ?? ($dispatchRow['customer_id'] ?? 0));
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

function getDispatchSalesOrderOptions()
{
    $conn = getDBConnection();
    ensureDispatchTables($conn);
    if (!function_exists('getApproveSalesStatusId')) {
        require_once __DIR__ . '/sales_order_helper.php';
    }
    $out = [];
    $approveId = getApproveSalesStatusId();
    $inProductionId = function_exists('getInProductionSalesStatusId') ? getInProductionSalesStatusId() : 0;
    $partialId = getPartialDispatchSalesStatusId();
    $fullId = getFullDispatchedSalesStatusId();
    $statusIds = array_values(array_filter([$approveId, $inProductionId, $partialId, $fullId]));
    $statusSql = $statusIds !== []
        ? (' AND sales_status_id IN (' . implode(',', array_map('intval', $statusIds)) . ')')
        : '';
    $res = $conn->query(
        "SELECT id, sales_order_no, customer_name, customer_id, phone, billing_address, shipping_address,
                transport_by, transporter_detail, sales_status_id
         FROM sales_orders WHERE status = 'active'{$statusSql} ORDER BY id DESC LIMIT 3000"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $label = trim((string) ($row['sales_order_no'] ?? ''));
            if ($label === '') {
                $label = '#' . $id;
            }
            $cust = trim((string) ($row['customer_name'] ?? ''));
            if ($cust !== '') {
                $label .= ' — ' . $cust;
            }
            $out[$id] = [
                'label' => $label,
                'customer_id' => (int) ($row['customer_id'] ?? 0),
                'customer_name' => $cust,
                'phone' => trim((string) ($row['phone'] ?? '')),
                'billing_address' => trim((string) ($row['billing_address'] ?? '')),
                'shipping_address' => trim((string) ($row['shipping_address'] ?? '')),
                'transport_by' => trim((string) ($row['transport_by'] ?? '')),
                'transporter_detail' => trim((string) ($row['transporter_detail'] ?? '')),
                'sales_status_id' => (int) ($row['sales_status_id'] ?? 0),
            ];
        }
    }
    return $out;
}

function getSalesOrderItemsForDispatch($salesOrderId)
{
    if (!function_exists('getSalesOrderItems')) {
        require_once __DIR__ . '/sales_order_helper.php';
    }
    return getSalesOrderItems((int) $salesOrderId);
}

/**
 * Dispatched qty per sales_order_item_id (active dispatches only).
 * Optionally exclude a dispatch id (edit mode).
 *
 * @return array<int,float>
 */
function getDispatchedQtyBySoItem($salesOrderId, $excludeDispatchId = 0)
{
    $conn = getDBConnection();
    ensureDispatchTables($conn);
    $salesOrderId = (int) $salesOrderId;
    $excludeDispatchId = (int) $excludeDispatchId;
    $out = [];
    if ($salesOrderId <= 0) {
        return $out;
    }
    $sql = 'SELECT di.sales_order_item_id, SUM(di.qty) AS dispatched
            FROM dispatch_items di
            INNER JOIN dispatch d ON d.id = di.dispatch_id AND d.status = \'active\'
            WHERE d.sales_order_id = ' . $salesOrderId;
    if ($excludeDispatchId > 0) {
        $sql .= ' AND d.id <> ' . $excludeDispatchId;
    }
    $sql .= ' GROUP BY di.sales_order_item_id';
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $out[(int) ($row['sales_order_item_id'] ?? 0)] = (float) ($row['dispatched'] ?? 0);
        }
    }
    return $out;
}

/**
 * SO line items with remaining qty (and optional warehouse stock).
 *
 * @return list<array>
 */
function getSalesOrderDispatchLines($salesOrderId, $warehouseId = 0, $excludeDispatchId = 0)
{
    $items = getSalesOrderItemsForDispatch($salesOrderId);
    $dispatched = getDispatchedQtyBySoItem($salesOrderId, $excludeDispatchId);
    $warehouseId = (int) $warehouseId;
    if ($warehouseId > 0 && !function_exists('getProductStockQty')) {
        require_once __DIR__ . '/product_stock_helper.php';
    }
    $lines = [];
    foreach ($items as $it) {
        $soItemId = (int) ($it['id'] ?? 0);
        $orderQty = (float) ($it['qty'] ?? 0);
        $done = (float) ($dispatched[$soItemId] ?? 0);
        $remaining = max(0, round($orderQty - $done, 2));
        $pid = (int) ($it['product_id'] ?? 0);
        $vid = (int) ($it['variant_id'] ?? 0);
        $stock = ($warehouseId > 0 && $pid > 0) ? getProductStockQty($warehouseId, $pid, $vid) : null;
        // Prefill dispatch qty: only what stock allows (0 if no stock)
        $suggestQty = $remaining;
        if ($stock !== null) {
            $suggestQty = max(0, min($remaining, (float) $stock));
        }
        $lines[] = [
            'sales_order_item_id' => $soItemId,
            'product_id' => $pid,
            'variant_id' => $vid,
            'product_name' => (string) ($it['product_name'] ?? ''),
            'unit' => (string) ($it['unit'] ?? ''),
            'order_qty' => $orderQty,
            'dispatched_qty' => $done,
            'remaining_qty' => $remaining,
            'qty' => $suggestQty,
            'stock_qty' => $stock,
        ];
    }
    return $lines;
}

/**
 * Only lines still pending dispatch (remaining > 0).
 *
 * @return list<array>
 */
function getPendingSalesOrderDispatchLines($salesOrderId, $warehouseId = 0, $excludeDispatchId = 0)
{
    $lines = getSalesOrderDispatchLines($salesOrderId, $warehouseId, $excludeDispatchId);
    $out = [];
    foreach ($lines as $ln) {
        if ((float) ($ln['remaining_qty'] ?? 0) > 0.0005) {
            $out[] = $ln;
        }
    }
    return $out;
}

function updateSalesOrderDispatchStatus($salesOrderId)
{
    if (!function_exists('getSalesOrderItems')) {
        require_once __DIR__ . '/sales_order_helper.php';
    }
    $salesOrderId = (int) $salesOrderId;
    if ($salesOrderId <= 0) {
        return;
    }
    $items = getSalesOrderItems($salesOrderId);
    if ($items === []) {
        return;
    }
    $dispatched = getDispatchedQtyBySoItem($salesOrderId, 0);
    $any = false;
    $allFull = true;
    foreach ($items as $it) {
        $soItemId = (int) ($it['id'] ?? 0);
        $orderQty = (float) ($it['qty'] ?? 0);
        $done = (float) ($dispatched[$soItemId] ?? 0);
        if ($done > 0.0005) {
            $any = true;
        }
        if ($done + 0.0005 < $orderQty) {
            $allFull = false;
        }
    }
    if (!$any) {
        return;
    }
    $statusId = $allFull ? getFullDispatchedSalesStatusId() : getPartialDispatchSalesStatusId();
    if ($statusId <= 0) {
        return;
    }
    $conn = getDBConnection();
    $uid = auditUserId();
    $conn->query(
        'UPDATE sales_orders SET sales_status_id = ' . (int) $statusId
        . ', updated_by = ' . (int) $uid . ' WHERE id = ' . $salesOrderId
    );
}

function canAccessDispatchRecord(array $row)
{
    if (!function_exists('canAccessTeamOwnedRecord')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return canAccessTeamOwnedRecord($row, 'dispatch', ['created_by']);
}

function saveDispatchItems($dispatchId, array $data, $userId = 0)
{
    $conn = getDBConnection();
    $dispatchId = (int) $dispatchId;
    $userId = (int) $userId;
    $conn->query('DELETE FROM dispatch_items WHERE dispatch_id = ' . $dispatchId);
    $soItemIds = $data['sales_order_item_id'] ?? [];
    $pids = $data['product_id'] ?? [];
    $vids = $data['variant_id'] ?? [];
    $qtys = $data['qty'] ?? [];
    $units = $data['unit'] ?? [];
    $names = $data['product_name'] ?? [];
    $total = 0;
    $sort = 0;
    if (!is_array($pids)) {
        return 0;
    }
    $hasVariantCol = function_exists('dbTableColumns')
        && in_array('variant_id', dbTableColumns($conn, 'dispatch_items'), true);
    foreach ($pids as $i => $pid) {
        $pid = (int) $pid;
        $qty = isset($qtys[$i]) ? round((float) $qtys[$i], 2) : 0;
        if ($pid <= 0 || $qty <= 0) {
            continue;
        }
        $total += $qty;
        $soItemId = isset($soItemIds[$i]) ? (int) $soItemIds[$i] : 0;
        $vid = isset($vids[$i]) ? (int) $vids[$i] : 0;
        $unit = isset($units[$i]) ? trim((string) $units[$i]) : '';
        $pName = isset($names[$i]) ? trim((string) $names[$i]) : '';
        if ($hasVariantCol) {
            $conn->query(
                'INSERT INTO dispatch_items
                 (dispatch_id, sales_order_item_id, product_id, variant_id, product_name, qty, unit, sort_order, created_by, updated_by)
                 VALUES (' . $dispatchId . ', ' . $soItemId . ', ' . $pid . ', ' . $vid . ', \''
                . $conn->real_escape_string($pName) . '\', ' . number_format($qty, 2, '.', '') . ', \''
                . $conn->real_escape_string($unit) . '\', ' . (++$sort) . ', ' . $userId . ', ' . $userId . ')'
            );
        } else {
            $conn->query(
                'INSERT INTO dispatch_items
                 (dispatch_id, sales_order_item_id, product_id, product_name, qty, unit, sort_order, created_by, updated_by)
                 VALUES (' . $dispatchId . ', ' . $soItemId . ', ' . $pid . ', \''
                . $conn->real_escape_string($pName) . '\', ' . number_format($qty, 2, '.', '') . ', \''
                . $conn->real_escape_string($unit) . '\', ' . (++$sort) . ', ' . $userId . ', ' . $userId . ')'
            );
        }
    }
    $conn->query(
        'UPDATE dispatch SET dispatch_qty_total = ' . number_format($total, 2, '.', '')
        . ', updated_by = ' . $userId . ' WHERE id = ' . $dispatchId
    );
    return $total;
}

function saveDispatch(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensureDispatchTables($conn);
    if (!function_exists('isDispatchNoAuto') || !function_exists('getDispatchNoPrefix')) {
        require_once __DIR__ . '/settings.php';
    }
    if (!function_exists('getProductStockQty')) {
        require_once __DIR__ . '/product_stock_helper.php';
    }
    if (!function_exists('getSalesOrderRow')) {
        require_once __DIR__ . '/sales_order_helper.php';
    }
    $id = (int) $id;
    $userId = (int) ($userId > 0 ? $userId : auditUserId());
    $no = trim((string) ($data['dispatch_no'] ?? ''));
    $date = trim((string) ($data['dispatch_date'] ?? date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = date('Y-m-d');
    }
    $expectedDate = trim((string) ($data['expected_dispatch_date'] ?? ''));
    if ($expectedDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expectedDate)) {
        $expectedDate = '';
    }
    $soId = (int) ($data['sales_order_id'] ?? 0);
    $warehouseId = (int) ($data['warehouse_id'] ?? 0);
    if ($soId <= 0) {
        return ['ok' => false, 'error' => 'Please select a Sales Order.', 'id' => $id];
    }
    if ($warehouseId <= 0) {
        return ['ok' => false, 'error' => 'Please select a Warehouse.', 'id' => $id, 'need_stock' => false];
    }
    $lrNo = trim((string) ($data['lr_no'] ?? ''));
    $transportNumber = trim((string) ($data['transport_number'] ?? ''));
    if ($lrNo === '') {
        return ['ok' => false, 'error' => 'LR No is required.', 'id' => $id];
    }
    if ($transportNumber === '') {
        return ['ok' => false, 'error' => 'Transport Number is required.', 'id' => $id];
    }
    $so = getSalesOrderRow($soId);
    if (!$so || !dbIsStatusActive($so['status'] ?? 0)) {
        return ['ok' => false, 'error' => 'Sales Order not found.', 'id' => $id];
    }
    // New dispatch only from Approve (or already partial)
    if ($id <= 0) {
        $stId = (int) ($so['sales_status_id'] ?? 0);
        $okStatus = function_exists('salesOrderAllowsDispatch')
            ? salesOrderAllowsDispatch($stId)
            : (isSalesOrderApproveStatus($stId)
                || $stId === getPartialDispatchSalesStatusId()
                || $stId === getFullDispatchedSalesStatusId());
        if (!$okStatus) {
            return ['ok' => false, 'error' => 'Sales Order must be Approve before Create Dispatch.', 'id' => $id];
        }
    }

    $lines = getSalesOrderDispatchLines($soId, $warehouseId, $id);
    $lineBySoItem = [];
    foreach ($lines as $ln) {
        $lineBySoItem[(int) $ln['sales_order_item_id']] = $ln;
    }

    $soItemIds = is_array($data['sales_order_item_id'] ?? null) ? $data['sales_order_item_id'] : [];
    $pids = is_array($data['product_id'] ?? null) ? $data['product_id'] : [];
    $vids = is_array($data['variant_id'] ?? null) ? $data['variant_id'] : [];
    $qtys = is_array($data['qty'] ?? null) ? $data['qty'] : [];
    $names = is_array($data['product_name'] ?? null) ? $data['product_name'] : [];

    $hasQty = false;
    $stockShort = [];
    foreach ($pids as $i => $pid) {
        $pid = (int) $pid;
        $qty = isset($qtys[$i]) ? round((float) $qtys[$i], 2) : 0;
        if ($pid <= 0 || $qty <= 0) {
            continue;
        }
        $hasQty = true;
        $soItemId = isset($soItemIds[$i]) ? (int) $soItemIds[$i] : 0;
        $vid = isset($vids[$i]) ? (int) $vids[$i] : 0;
        $remaining = isset($lineBySoItem[$soItemId])
            ? (float) $lineBySoItem[$soItemId]['remaining_qty']
            : 0.0;
        if ($qty - $remaining > 0.0005) {
            $pName = isset($names[$i]) ? trim((string) $names[$i]) : ('Product #' . $pid);
            return [
                'ok' => false,
                'error' => 'Dispatch quantity cannot be greater than order remaining quantity'
                    . ($pName !== '' ? ' (' . $pName . ').' : '.'),
                'id' => $id,
            ];
        }
        $stock = getProductStockQty($warehouseId, $pid, $vid);
        if ($qty - $stock > 0.0005) {
            $pName = isset($names[$i]) ? trim((string) $names[$i]) : ('Product #' . $pid);
            $stockShort[] = [
                'product_id' => $pid,
                'variant_id' => $vid,
                'product_name' => $pName,
                'need' => $qty,
                'stock' => $stock,
            ];
        }
    }
    if (!$hasQty) {
        return ['ok' => false, 'error' => 'Enter dispatch quantity for at least one item.', 'id' => $id];
    }
    if ($stockShort !== []) {
        $msgParts = [];
        foreach ($stockShort as $s) {
            $msgParts[] = $s['product_name'] . ' (need ' . number_format((float) $s['need'], 2)
                . ', stock ' . number_format((float) $s['stock'], 2) . ')';
        }
        $returnPath = $id > 0
            ? ('dispatch/edit.php?id=' . $id . '&warehouse_id=' . $warehouseId)
            : ('dispatch/add.php?sales_order_id=' . $soId . '&warehouse_id=' . $warehouseId);
        return [
            'ok' => false,
            'error' => 'Insufficient stock for: ' . implode('; ', $msgParts)
                . '. Remove those products from this dispatch (trash icon), or Add Stock, then save again.',
            'id' => $id,
            'need_stock' => true,
            'stock_short' => $stockShort,
            'add_stock_url' => app_url(
                'product_stock/add.php?warehouse_id=' . $warehouseId
                . '&product_id=' . (int) $stockShort[0]['product_id']
                . '&variant_id=' . (int) $stockShort[0]['variant_id']
                . '&return=' . rawurlencode($returnPath)
            ),
        ];
    }

    $customerId = (int) ($so['customer_id'] ?? 0);
    $customerName = trim((string) ($so['customer_name'] ?? ''));
    $transportBy = trim((string) ($data['transport_by'] ?? ''));
    $transporterDetail = trim((string) ($data['transporter_detail'] ?? ''));
    $vehicleNo = trim((string) ($data['vehicle_no'] ?? ''));
    $remarks = trim((string) ($data['remarks'] ?? ''));
    if ($id <= 0 && (isDispatchNoAuto() || $no === '')) {
        $no = generateDispatchNo($conn);
    }
    if ($no === '') {
        return ['ok' => false, 'error' => 'Dispatch No is required.', 'id' => $id];
    }

    $hasWhCol = function_exists('dbTableColumns')
        && in_array('warehouse_id', dbTableColumns($conn, 'dispatch'), true);
    $hasExpCol = function_exists('dbTableColumns')
        && in_array('expected_dispatch_date', dbTableColumns($conn, 'dispatch'), true);
    $expSql = $expectedDate !== '' ? ("'" . $conn->real_escape_string($expectedDate) . "'") : 'NULL';

    if ($id > 0) {
        // Reverse previous stock for this dispatch before re-apply
        reverseStockHistoryForRef('dispatch', $id, $userId);
        $sets = [
            "dispatch_no = '" . $conn->real_escape_string($no) . "'",
            "dispatch_date = '" . $conn->real_escape_string($date) . "'",
            'sales_order_id = ' . $soId,
            'customer_id = ' . $customerId,
            "customer_name = '" . $conn->real_escape_string($customerName) . "'",
            "transport_by = '" . $conn->real_escape_string($transportBy) . "'",
            "transporter_detail = '" . $conn->real_escape_string($transporterDetail) . "'",
            "vehicle_no = '" . $conn->real_escape_string($vehicleNo) . "'",
            "lr_no = '" . $conn->real_escape_string($lrNo) . "'",
            "transport_number = '" . $conn->real_escape_string($transportNumber) . "'",
            "remarks = '" . $conn->real_escape_string($remarks) . "'",
            'updated_by = ' . $userId,
        ];
        if ($hasWhCol) {
            $sets[] = 'warehouse_id = ' . $warehouseId;
        }
        if ($hasExpCol) {
            $sets[] = 'expected_dispatch_date = ' . $expSql;
        }
        $ok = $conn->query('UPDATE dispatch SET ' . implode(', ', $sets) . ' WHERE id = ' . $id);
    } else {
        if ($hasWhCol && $hasExpCol) {
            $ok = $conn->query(
                "INSERT INTO dispatch
                 (dispatch_no, dispatch_date, expected_dispatch_date, sales_order_id, warehouse_id, customer_id, customer_name,
                  transport_by, transporter_detail, vehicle_no, lr_no, transport_number, remarks, status, created_by, updated_by)
                 VALUES (
                    '" . $conn->real_escape_string($no) . "',
                    '" . $conn->real_escape_string($date) . "',
                    " . $expSql . ",
                    " . $soId . ", " . $warehouseId . ", " . $customerId . ", '" . $conn->real_escape_string($customerName) . "',
                    '" . $conn->real_escape_string($transportBy) . "',
                    '" . $conn->real_escape_string($transporterDetail) . "',
                    '" . $conn->real_escape_string($vehicleNo) . "',
                    '" . $conn->real_escape_string($lrNo) . "',
                    '" . $conn->real_escape_string($transportNumber) . "',
                    '" . $conn->real_escape_string($remarks) . "',
                    'active', " . $userId . ", " . $userId . "
                 )"
            );
        } else {
            $ok = $conn->query(
                "INSERT INTO dispatch
                 (dispatch_no, dispatch_date, sales_order_id, customer_id, customer_name,
                  transport_by, transporter_detail, vehicle_no, lr_no, transport_number, remarks, status, created_by, updated_by)
                 VALUES (
                    '" . $conn->real_escape_string($no) . "',
                    '" . $conn->real_escape_string($date) . "',
                    " . $soId . ", " . $customerId . ", '" . $conn->real_escape_string($customerName) . "',
                    '" . $conn->real_escape_string($transportBy) . "',
                    '" . $conn->real_escape_string($transporterDetail) . "',
                    '" . $conn->real_escape_string($vehicleNo) . "',
                    '" . $conn->real_escape_string($lrNo) . "',
                    '" . $conn->real_escape_string($transportNumber) . "',
                    '" . $conn->real_escape_string($remarks) . "',
                    'active', " . $userId . ", " . $userId . "
                 )"
            );
        }
        $id = (int) $conn->insert_id;
    }
    if (!$ok || $id <= 0) {
        return ['ok' => false, 'error' => 'Save failed.', 'id' => $id];
    }
    saveDispatchItems($id, $data, $userId);

    // Debit stock
    foreach ($pids as $i => $pid) {
        $pid = (int) $pid;
        $qty = isset($qtys[$i]) ? round((float) $qtys[$i], 2) : 0;
        if ($pid <= 0 || $qty <= 0) {
            continue;
        }
        $vid = isset($vids[$i]) ? (int) $vids[$i] : 0;
        $adj = adjustProductStockQty(
            $warehouseId,
            $pid,
            $vid,
            -1 * $qty,
            'dispatch',
            $id,
            'Dispatch Added of Dispatch No. -' . $no,
            $userId
        );
        if (!$adj['ok']) {
            return [
                'ok' => false,
                'error' => (string) ($adj['error'] ?? 'Stock debit failed.'),
                'id' => $id,
                'need_stock' => true,
                'add_stock_url' => app_url(
                    'product_stock/add.php?warehouse_id=' . $warehouseId
                    . '&product_id=' . $pid
                    . '&return=' . rawurlencode('dispatch/add.php?sales_order_id=' . $soId . '&warehouse_id=' . $warehouseId)
                ),
            ];
        }
    }

    updateSalesOrderDispatchStatus($soId);
    if ($id > 0 && $no !== '') {
        if (!function_exists('crmDocumentPdfDeleteStored')) {
            require_once __DIR__ . '/document_pdf_helper.php';
        }
        // Stale print PDF — regenerate on next Print
        crmDocumentPdfDeleteStored('dispatch', $no);
    }

    return ['ok' => true, 'id' => $id, 'dispatch_no' => $no];
}

function softDeleteDispatch($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $row = getDispatchRow($id);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0)) {
        return false;
    }
    if (!function_exists('reverseStockHistoryForRef')) {
        require_once __DIR__ . '/product_stock_helper.php';
    }
    reverseStockHistoryForRef('dispatch', $id, auditUserId());
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE dispatch SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy
        . " WHERE id = " . $id . " AND status = 'active'"
    );
    if ($ok && (int) $conn->affected_rows > 0) {
        $soId = (int) ($row['sales_order_id'] ?? 0);
        if ($soId > 0) {
            updateSalesOrderDispatchStatus($soId);
        }
        if (!empty($row['dispatch_no'])) {
            if (!function_exists('crmDocumentPdfDeleteStored')) {
                require_once __DIR__ . '/document_pdf_helper.php';
            }
            crmDocumentPdfDeleteStored('dispatch', (string) $row['dispatch_no']);
        }
        return true;
    }
    return false;
}

function restoreDispatch($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE dispatch SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy
        . " WHERE id = " . $id . " AND status = 'inactive'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function dispatchAjaxListJson()
{
    $conn = getDBConnection();
    ensureDispatchTables($conn);
    $dt = crmDtParams(100);
    $q = $dt['search'];
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');
    $canDelete = canAccess('dispatch', 'delete');
    $canEdit = canAccess('dispatch', 'edit');
    $canView = canAccess('dispatch', 'view');
    if (!$canDelete && $recordStatus !== 'active') {
        $recordStatus = 'active';
    }
    $where = [];
    if ($recordStatus === 'active') {
        $where[] = "d.status = 'active'";
    } elseif ($recordStatus === 'inactive') {
        $where[] = "d.status = 'inactive'";
    }
    if (!isAdmin()) {
        if (!canAccess('dispatch', 'all_data')) {
            if (canAccess('dispatch', 'personal_data')) {
                if (!function_exists('teamScopeSql')) {
                    require_once __DIR__ . '/permission_helper.php';
                }
                $where[] = teamScopeSql('d.created_by');
            } else {
                $where[] = '1=0';
            }
        }
    }
    $whereBase = $where;
    if ($q !== '') {
        $like = $conn->real_escape_string('%' . $q . '%');
        $where[] = "(d.dispatch_no LIKE '{$like}' OR d.customer_name LIKE '{$like}' OR so.sales_order_no LIKE '{$like}')";
    }
    if ($where === []) {
        $where[] = '1=1';
    }
    if (!function_exists('getFullDispatchedSalesStatusId')) {
        require_once __DIR__ . '/sales_order_helper.php';
    }
    $fullStatusId = getFullDispatchedSalesStatusId();
    $hasPacking = function_exists('dbTableExists') && dbTableExists($conn, 'packing_slips');
    $joinFrom = 'dispatch d LEFT JOIN sales_orders so ON so.id = d.sales_order_id';
    $whereSql = implode(' AND ', $where);
    $whereBaseSql = implode(' AND ', $whereBase !== [] ? $whereBase : ['1=1']);
    [$recordsTotal, $recordsFiltered, $res] = crmDtQuery(
        $conn,
        'd.*, so.sales_order_no, so.sales_status_id',
        $joinFrom . ' WHERE ' . $whereSql,
        'd.id DESC',
        $dt,
        $joinFrom . ' WHERE ' . $whereBaseSql
    );
    $data = [];
    $sr = $dt['start'] + 1;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $isActive = dbIsStatusActive($row['status'] ?? 1);
            $label = (string) ($row['dispatch_no'] ?? '');
            $soId = (int) ($row['sales_order_id'] ?? 0);
            $soNo = (string) ($row['sales_order_no'] ?? '');
            $soFullyDispatched = $fullStatusId > 0
                && (int) ($row['sales_status_id'] ?? 0) === $fullStatusId;

            $hasPs = false;
            if ($hasPacking && $id > 0) {
                $psRes = $conn->query(
                    "SELECT id FROM packing_slips
                     WHERE dispatch_id = {$id} AND status = 'active' LIMIT 1"
                );
                $hasPs = ($psRes && $psRes->num_rows > 0);
            }

            $checkHtml = '—';
            if ($isActive && !$hasPs) {
                $checkHtml = '<input type="checkbox" class="dsp-row-check" value="' . $id . '"'
                    . ' data-so-id="' . $soId . '"'
                    . ' data-so-no="' . htmlspecialchars($soNo, ENT_QUOTES) . '"'
                    . ' data-dispatch-no="' . htmlspecialchars($label, ENT_QUOTES) . '">';
            }

            $items = '';
            // Full order dispatched → View + Delete only (no Edit)
            if ($isActive && $canEdit && !$soFullyDispatched) {
                $items .= '<a href="' . htmlspecialchars(app_url('dispatch/edit.php?id=' . $id)) . '" class="crm-action-item"><i class="fa-solid fa-pen"></i><span>Edit</span></a>';
            }
            if ($canView) {
                $items .= '<a href="' . htmlspecialchars(app_url('dispatch/view.php?id=' . $id)) . '" class="crm-action-item"><i class="fa-solid fa-eye"></i><span>View</span></a>';
            }
            if ($isActive && $canDelete) {
                $items .= '<a href="' . htmlspecialchars(app_url('dispatch/delete.php?id=' . $id)) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . htmlspecialchars($label) . '"><i class="fa-solid fa-trash"></i><span>Delete</span></a>';
            }
            $actions = $items === '' ? '<span class="crm-cell-empty">—</span>'
                : '<div class="crm-action-menu"><button type="button" class="crm-action-dots"><i class="fa-solid fa-ellipsis-vertical"></i></button><div class="crm-action-dropdown" hidden>' . $items . '</div></div>';
            if (!function_exists('crmRecordStatusToggleHtml')) {
                require_once __DIR__ . '/record_status_helper.php';
            }
            $recordStatusCell = crmRecordStatusToggleHtml($id, $isActive, [
                'can_toggle' => $canDelete,
                'activate_url' => app_url('dispatch/restore.php?id=' . $id),
                'deactivate_url' => app_url('dispatch/delete.php?id=' . $id),
            ]);
            $dispatchDate = (string) ($row['dispatch_date'] ?? '');
            $data[] = [
                $checkHtml,
                '<span class="crm-sr">' . ($sr++) . '</span>',
                '<span class="code-badge">' . htmlspecialchars($label) . '</span>',
                htmlspecialchars($dispatchDate !== '' ? date('d-m-Y', strtotime($dispatchDate)) : '—'),
                htmlspecialchars($soNo !== '' ? $soNo : '—'),
                htmlspecialchars((string) ($row['customer_name'] ?? '')),
                htmlspecialchars(number_format((float) ($row['dispatch_qty_total'] ?? 0), 2)),
                $recordStatusCell,
                $actions,
            ];
        }
    }
    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}