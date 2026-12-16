<?php
/**
 * Production orders created from an approved sales order.
 */

function ensureProductionTables($conn = null)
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

function generateProductionNo($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensureProductionTables($conn);
    $year = date('Y');
    $prefix = 'PRD-' . $year . '-';
    $likeEsc = $conn->real_escape_string($prefix . '%');
    $res = $conn->query(
        "SELECT production_no FROM production_orders WHERE production_no LIKE '{$likeEsc}' ORDER BY id DESC LIMIT 1"
    );
    $last = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    $next = 1;
    if ($last && preg_match('/(\d+)$/', (string) ($last['production_no'] ?? ''), $m)) {
        $next = (int) $m[1] + 1;
    }
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

function getProductionRow($id)
{
    $conn = getDBConnection();
    ensureProductionTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM production_orders WHERE id = ' . $id . ' LIMIT 1');
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

function getProductionItems($productionId)
{
    $conn = getDBConnection();
    ensureProductionTables($conn);
    $productionId = (int) $productionId;
    $rows = [];
    if ($productionId <= 0) {
        return $rows;
    }
    $res = $conn->query(
        'SELECT * FROM production_order_items WHERE production_id = ' . $productionId . ' ORDER BY sort_order ASC, id ASC'
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

/**
 * Active production id keyed by sales_order_id.
 *
 * @return array<int,int>
 */
function productionIdBySalesOrderMap()
{
    static $map = null;
    if ($map !== null) {
        return $map;
    }
    $map = [];
    $conn = getDBConnection();
    ensureProductionTables($conn);
    $res = $conn->query(
        "SELECT id, sales_order_id FROM production_orders WHERE status = 'active' ORDER BY id DESC"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $soId = (int) ($row['sales_order_id'] ?? 0);
            if ($soId > 0 && !isset($map[$soId])) {
                $map[$soId] = (int) $row['id'];
            }
        }
    }
    return $map;
}

function getActiveProductionBySalesOrder($salesOrderId)
{
    $salesOrderId = (int) $salesOrderId;
    $map = productionIdBySalesOrderMap();
    $id = (int) ($map[$salesOrderId] ?? 0);
    return $id > 0 ? getProductionRow($id) : null;
}

function salesOrderReadyForProduction(array $row)
{
    if (!function_exists('isSalesOrderApproveStatus')) {
        require_once __DIR__ . '/sales_order_helper.php';
    }
    if (!dbIsStatusActive($row['status'] ?? 0)) {
        return false;
    }
    $st = (int) ($row['sales_status_id'] ?? 0);
    if (isSalesOrderApproveStatus($st) || isSalesOrderInProductionStatus($st)) {
        return true;
    }
    $partial = getPartialDispatchSalesStatusId();
    $full = getFullDispatchedSalesStatusId();
    return ($partial > 0 && $st === $partial) || ($full > 0 && $st === $full);
}

function canCreateProductionFromSalesOrder(array $row)
{
    if (function_exists('isProductionRole') && isProductionRole()) {
        return false;
    }
    if (!salesOrderReadyForProduction($row)) {
        return false;
    }
    if (!function_exists('canAccess')) {
        return false;
    }
    return canAccess('production', 'add') || canAccess('sales_orders', 'edit');
}

function saveProduction(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensureProductionTables($conn);
    if (!function_exists('getSalesOrderRow')) {
        require_once __DIR__ . '/sales_order_helper.php';
    }
    $id = (int) $id;
    $userId = (int) ($userId > 0 ? $userId : auditUserId());
    $soId = (int) ($data['sales_order_id'] ?? 0);
    if (!function_exists('normalizeDatePost')) {
        require_once __DIR__ . '/date_helper.php';
    }
    $transfer = normalizeDatePost($data['transfer_date'] ?? '');
    $due = normalizeDatePost($data['due_date'] ?? '');
    $remarks = trim((string) ($data['remarks'] ?? ''));

    if ($soId <= 0) {
        return ['ok' => false, 'error' => 'Sales Order is required.', 'id' => $id];
    }
    if ($transfer === '') {
        return ['ok' => false, 'error' => 'Transfer Date is required.', 'id' => $id];
    }
    if ($due === '') {
        return ['ok' => false, 'error' => 'Due Date is required.', 'id' => $id];
    }
    if ($due < $transfer) {
        return ['ok' => false, 'error' => 'Due Date cannot be before Transfer Date.', 'id' => $id];
    }

    $so = getSalesOrderRow($soId);
    if (!$so || !dbIsStatusActive($so['status'] ?? 0)) {
        return ['ok' => false, 'error' => 'Sales Order not found.', 'id' => $id];
    }
    if (!salesOrderReadyForProduction($so)) {
        return ['ok' => false, 'error' => 'Sales Order must be Approve before Create Production.', 'id' => $id];
    }

    $existingForSo = getActiveProductionBySalesOrder($soId);
    if ($id <= 0 && $existingForSo) {
        return [
            'ok' => false,
            'error' => 'Production already exists for this sales order.',
            'id' => (int) ($existingForSo['id'] ?? 0),
        ];
    }
    if ($id > 0) {
        $current = getProductionRow($id);
        if (!$current || !dbIsStatusActive($current['status'] ?? 0)) {
            return ['ok' => false, 'error' => 'Production order not found.', 'id' => $id];
        }
    }

    $customerId = (int) ($so['customer_id'] ?? 0);
    $customerName = trim((string) ($so['customer_name'] ?? ''));
    $soNo = trim((string) ($so['sales_order_no'] ?? ''));

    if ($id > 0) {
        $ok = $conn->query(
            "UPDATE production_orders SET
                transfer_date = '" . $conn->real_escape_string($transfer) . "',
                due_date = '" . $conn->real_escape_string($due) . "',
                remarks = '" . $conn->real_escape_string($remarks) . "',
                updated_by = " . $userId . "
             WHERE id = " . $id
        );
    } else {
        $no = generateProductionNo($conn);
        $ok = $conn->query(
            "INSERT INTO production_orders
                (production_no, sales_order_id, sales_order_no, customer_id, customer_name,
                 transfer_date, due_date, remarks, status, created_by, updated_by)
             VALUES (
                '" . $conn->real_escape_string($no) . "',
                " . $soId . ",
                '" . $conn->real_escape_string($soNo) . "',
                " . $customerId . ",
                '" . $conn->real_escape_string($customerName) . "',
                '" . $conn->real_escape_string($transfer) . "',
                '" . $conn->real_escape_string($due) . "',
                '" . $conn->real_escape_string($remarks) . "',
                'active', " . $userId . ", " . $userId . "
             )"
        );
        $id = (int) $conn->insert_id;
        if ($ok && $id > 0 && function_exists('markSalesOrderInProduction')) {
            markSalesOrderInProduction($soId);
        }
        if ($ok && $id > 0 && function_exists('getSalesOrderItems')) {
            $items = getSalesOrderItems($soId);
            $sort = 0;
            foreach ($items as $it) {
                $sort++;
                $conn->query(
                    "INSERT INTO production_order_items
                        (production_id, sales_order_item_id, product_id, variant_id, product_name, qty, unit, sort_order, created_by, updated_by)
                     VALUES (
                        " . $id . ",
                        " . (int) ($it['id'] ?? 0) . ",
                        " . (int) ($it['product_id'] ?? 0) . ",
                        " . (int) ($it['variant_id'] ?? 0) . ",
                        '" . $conn->real_escape_string((string) ($it['product_name'] ?? '')) . "',
                        " . number_format((float) ($it['qty'] ?? 0), 2, '.', '') . ",
                        '" . $conn->real_escape_string((string) ($it['unit'] ?? '')) . "',
                        " . $sort . ", " . $userId . ", " . $userId . "
                     )"
                );
            }
        }
    }
    if (!$ok || $id <= 0) {
        return ['ok' => false, 'error' => 'Save failed.', 'id' => $id];
    }
    return ['ok' => true, 'id' => $id];
}

function productionAjaxListJson()
{
    $conn = getDBConnection();
    ensureProductionTables($conn);
    if (!function_exists('crmDtParams')) {
        require_once __DIR__ . '/datatable_helper.php';
    }
    $dt = crmDtParams(100);
    $q = $dt['search'];
    $where = ["p.status = 'active'"];
    if ($q !== '') {
        $like = $conn->real_escape_string('%' . $q . '%');
        $where[] = "(p.production_no LIKE '{$like}' OR p.sales_order_no LIKE '{$like}')";
    }
    $whereSql = implode(' AND ', $where);
    if (!function_exists('isSalesOrderApproveStatus')) {
        require_once __DIR__ . '/sales_order_helper.php';
    }
    $canDispatch = function_exists('canAccess') && canAccess('dispatch', 'add');
    [$recordsTotal, $recordsFiltered, $res] = crmDtQuery(
        $conn,
        'p.*, so.sales_status_id, (SELECT COUNT(*) FROM production_order_items i WHERE i.production_id = p.id) AS item_count',
        'production_orders p LEFT JOIN sales_orders so ON so.id = p.sales_order_id WHERE ' . $whereSql,
        'p.id DESC',
        $dt,
        "production_orders p WHERE p.status = 'active'"
    );
    $data = [];
    $sr = $dt['start'] + 1;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $viewUrl = app_url('production/view.php?id=' . $id);
            $fmt = static function ($d) {
                $d = trim((string) $d);
                return ($d !== '' && strtotime($d)) ? date('d-m-Y', strtotime($d)) : '—';
            };
            $soId = (int) ($row['sales_order_id'] ?? 0);
            $soNo = trim((string) ($row['sales_order_no'] ?? ''));
            $soCell = $soNo !== ''
                ? '<a class="crm-link" href="' . htmlspecialchars(app_url('sales_orders/view.php?id=' . $soId)) . '"><span class="code-badge">' . htmlspecialchars($soNo) . '</span></a>'
                : '<span class="crm-cell-empty">—</span>';
            $menu = '<a href="' . htmlspecialchars($viewUrl) . '" class="crm-action-item" role="menuitem"><i class="fa-solid fa-eye"></i><span>View</span></a>';
            $stId = (int) ($row['sales_status_id'] ?? 0);
            $canShip = $canDispatch && $soId > 0 && (
                isSalesOrderApproveStatus($stId)
                || isSalesOrderInProductionStatus($stId)
                || ($stId > 0 && $stId === getPartialDispatchSalesStatusId())
            );
            if ($canShip) {
                $dispatchUrl = app_url('dispatch/add.php?sales_order_id=' . $soId);
                $menu .= '<a href="' . htmlspecialchars($dispatchUrl) . '" class="crm-action-item is-dispatch" role="menuitem">'
                    . '<i class="fa-solid fa-truck"></i><span>Create Dispatch</span></a>';
            }
            $actions = '<div class="crm-action-menu">'
                . '<button type="button" class="crm-action-dots" title="Actions" aria-label="Actions" aria-expanded="false" aria-haspopup="true">'
                . '<i class="fa-solid fa-ellipsis-vertical"></i></button>'
                . '<div class="crm-action-dropdown" role="menu" hidden>' . $menu . '</div></div>';
            $data[] = [
                '<span class="crm-sr">' . ($sr++) . '</span>',
                '<span class="code-badge">' . htmlspecialchars((string) ($row['production_no'] ?? '')) . '</span>',
                htmlspecialchars($fmt($row['transfer_date'] ?? '')),
                htmlspecialchars($fmt($row['due_date'] ?? '')),
                $soCell,
                '<span class="crm-badge">' . (int) ($row['item_count'] ?? 0) . '</span>',
                $actions,
            ];
        }
    }
    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}
