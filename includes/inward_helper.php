<?php
/**
 * Goods inward helper
 */
require_once __DIR__ . '/product_stock_helper.php';

function ensureInwardTables($conn = null)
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

function generateInwardNo($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensureInwardTables($conn);
    if (!function_exists('getInwardNoPrefix')) {
        require_once __DIR__ . '/settings.php';
    }
    $code = getInwardNoPrefix();
    $year = date('Y');
    $prefix = $code . '-' . $year . '-';
    $likeEsc = $conn->real_escape_string($prefix . '%');
    $res = $conn->query(
        "SELECT inward_no FROM inwards WHERE inward_no LIKE '{$likeEsc}' ORDER BY id DESC LIMIT 1"
    );
    $last = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    $next = 1;
    if ($last && preg_match('/(\d+)$/', (string) ($last['inward_no'] ?? ''), $m)) {
        $next = ((int) $m[1]) + 1;
    }
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

function getInwardRow($id)
{
    $conn = getDBConnection();
    ensureInwardTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM inwards WHERE id = ' . $id . ' LIMIT 1');
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

function getInwardItems($inwardId)
{
    $conn = getDBConnection();
    ensureInwardTables($conn);
    $inwardId = (int) $inwardId;
    $rows = [];
    if ($inwardId <= 0) {
        return $rows;
    }
    $res = $conn->query(
        'SELECT * FROM inward_items WHERE inward_id = ' . $inwardId . ' ORDER BY sort_order ASC, id ASC'
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function getInwardPoOptions()
{
    $conn = getDBConnection();
    ensureInwardTables($conn);
    if (!function_exists('ensurePurchaseOrderTables')) {
        require_once __DIR__ . '/purchase_order_helper.php';
    }
    ensurePurchaseOrderTables($conn);
    $opts = [];
    $res = $conn->query(
        "SELECT id, po_no, vendor_name, warehouse_id, po_status
         FROM purchase_orders
         WHERE status = 'active'
           AND po_status IN ('approve', 'partial_received')
         ORDER BY id DESC LIMIT 500"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $opts[(int) $row['id']] = [
                'label' => (string) ($row['po_no'] ?? ''),
                'vendor_name' => (string) ($row['vendor_name'] ?? ''),
                'warehouse_id' => (int) ($row['warehouse_id'] ?? 0),
                'po_status' => (string) ($row['po_status'] ?? ''),
            ];
        }
    }
    return $opts;
}

/**
 * Total inwarded qty per purchase_order_item_id (active inwards only).
 */
function getInwardedQtyByPoItem($purchaseOrderId)
{
    $conn = getDBConnection();
    ensureInwardTables($conn);
    $purchaseOrderId = (int) $purchaseOrderId;
    $map = [];
    if ($purchaseOrderId <= 0) {
        return $map;
    }
    $res = $conn->query(
        "SELECT ii.purchase_order_item_id, SUM(ii.qty) AS inwarded_qty
         FROM inward_items ii
         INNER JOIN inwards i ON i.id = ii.inward_id
         WHERE i.purchase_order_id = {$purchaseOrderId}
           AND i.status = 'active'
           AND ii.purchase_order_item_id > 0
         GROUP BY ii.purchase_order_item_id"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $map[(int) $row['purchase_order_item_id']] = round((float) ($row['inwarded_qty'] ?? 0), 2);
        }
    }
    return $map;
}

/**
 * Pending PO lines for inward (remaining qty > 0).
 */
function getPendingPurchaseOrderInwardLines($purchaseOrderId, $warehouseId = 0)
{
    if (!function_exists('getPurchaseOrderItems')) {
        require_once __DIR__ . '/purchase_order_helper.php';
    }
    if (!function_exists('getProductStockQty')) {
        require_once __DIR__ . '/product_stock_helper.php';
    }
    $purchaseOrderId = (int) $purchaseOrderId;
    $warehouseId = (int) $warehouseId;
    $po = getPurchaseOrderRow($purchaseOrderId);
    if (!$po) {
        return [];
    }
    if ($warehouseId <= 0) {
        $warehouseId = (int) ($po['warehouse_id'] ?? 0);
    }
    $inwarded = getInwardedQtyByPoItem($purchaseOrderId);
    $lines = [];
    foreach (getPurchaseOrderItems($purchaseOrderId) as $it) {
        $poiId = (int) ($it['id'] ?? 0);
        $pid = (int) ($it['product_id'] ?? 0);
        $vid = (int) ($it['variant_id'] ?? 0);
        $orderQty = round((float) ($it['qty'] ?? 0), 2);
        $done = isset($inwarded[$poiId]) ? (float) $inwarded[$poiId] : 0.0;
        $remaining = round(max(0, $orderQty - $done), 2);
        if ($remaining <= 0 || $pid <= 0) {
            continue;
        }
        $avail = $warehouseId > 0 ? (float) getProductStockQty($warehouseId, $pid, $vid) : 0.0;
        $storedName = trim((string) ($it['product_name'] ?? ''));
        if ($storedName === '' && function_exists('getQuotationProductOptions')) {
            static $prodMap = null;
            if ($prodMap === null) {
                if (!function_exists('getQuotationProductOptions')) {
                    require_once __DIR__ . '/quotation_helper.php';
                }
                $prodMap = getQuotationProductOptions();
            }
            if (function_exists('crmProductLineLabel')) {
                $storedName = crmProductLineLabel($pid, $vid, $prodMap, '');
            }
        }
        $lines[] = [
            'purchase_order_item_id' => $poiId,
            'product_id' => $pid,
            'variant_id' => $vid,
            'product_name' => $storedName,
            'product_description' => '',
            'unit' => (string) ($it['unit'] ?? ''),
            'order_qty' => $orderQty,
            'inwarded_qty' => $done,
            'remaining_qty' => $remaining,
            'available_qty' => round($avail, 2),
            'qty' => $remaining,
        ];
    }
    return $lines;
}

function updatePurchaseOrderInwardStatus($purchaseOrderId)
{
    if (!function_exists('getPurchaseOrderItems') || !function_exists('normalizePurchaseOrderStatus')) {
        require_once __DIR__ . '/purchase_order_helper.php';
    }
    $purchaseOrderId = (int) $purchaseOrderId;
    if ($purchaseOrderId <= 0) {
        return;
    }
    $po = getPurchaseOrderRow($purchaseOrderId);
    if (!$po || !dbIsStatusActive($po['status'] ?? 0)) {
        return;
    }
    $cur = normalizePurchaseOrderStatus($po['po_status'] ?? 'pending');
    if ($cur === 'pending') {
        return;
    }
    $items = getPurchaseOrderItems($purchaseOrderId);
    if ($items === []) {
        return;
    }
    $inwarded = getInwardedQtyByPoItem($purchaseOrderId);
    $any = false;
    $allFull = true;
    foreach ($items as $it) {
        $poiId = (int) ($it['id'] ?? 0);
        $orderQty = round((float) ($it['qty'] ?? 0), 2);
        if ($orderQty <= 0) {
            continue;
        }
        $done = isset($inwarded[$poiId]) ? (float) $inwarded[$poiId] : 0.0;
        if ($done > 0) {
            $any = true;
        }
        if ($done + 0.0005 < $orderQty) {
            $allFull = false;
        }
    }
    $next = $cur;
    if ($any && $allFull) {
        $next = 'full_received';
    } elseif ($any) {
        $next = 'partial_received';
    } elseif (in_array($cur, ['partial_received', 'full_received'], true)) {
        $next = 'approve';
    }
    if ($next === $cur) {
        return;
    }
    $conn = getDBConnection();
    $uid = function_exists('auditUserId') ? auditUserId() : 0;
    $conn->query(
        "UPDATE purchase_orders SET po_status = '" . $conn->real_escape_string($next) . "', updated_by = "
        . (int) $uid . ' WHERE id = ' . $purchaseOrderId
    );
}

function canAccessInwardRecord(array $row)
{
    if (!function_exists('canAccessTeamOwnedRecord')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return canAccessTeamOwnedRecord($row, 'inwards', ['created_by']);
}

function applyInwardStock($inwardId, $userId = 0)
{
    $inward = getInwardRow($inwardId);
    if (!$inward || !dbIsStatusActive($inward['status'] ?? 0)) {
        return ['ok' => false, 'error' => 'Inward not found.'];
    }
    $warehouseId = (int) ($inward['warehouse_id'] ?? 0);
    if ($warehouseId <= 0) {
        return ['ok' => false, 'error' => 'Warehouse missing.'];
    }
    $items = getInwardItems($inwardId);
    if ($items === []) {
        return ['ok' => false, 'error' => 'No inward items.'];
    }
    foreach ($items as $it) {
        $pid = (int) ($it['product_id'] ?? 0);
        $qty = (float) ($it['qty'] ?? 0);
        if ($pid <= 0 || $qty <= 0) {
            continue;
        }
        $adj = adjustProductStockQty(
            $warehouseId,
            $pid,
            0,
            $qty,
            'inward',
            (int) $inwardId,
            'Inward ' . (string) ($inward['inward_no'] ?? ''),
            $userId
        );
        if (!$adj['ok']) {
            return $adj;
        }
    }
    return ['ok' => true];
}

function saveInwardItems($inwardId, array $data, $userId = 0)
{
    $conn = getDBConnection();
    $inwardId = (int) $inwardId;
    $userId = (int) $userId;
    if ($inwardId <= 0) {
        return;
    }
    $conn->query('DELETE FROM inward_items WHERE inward_id = ' . $inwardId);
    $pids = $data['product_id'] ?? [];
    if (!is_array($pids)) {
        $pids = [];
    }
    $qtys = $data['qty'] ?? [];
    $units = $data['unit'] ?? [];
    $poItemIds = $data['purchase_order_item_id'] ?? [];
    $names = $data['product_name'] ?? [];
    $descs = $data['product_description'] ?? [];
    if (!function_exists('getPoProductOptions')) {
        require_once __DIR__ . '/purchase_order_helper.php';
    }
    $productMap = getPoProductOptions();
    $sort = 0;
    foreach ($pids as $i => $pid) {
        $pid = (int) $pid;
        $qty = isset($qtys[$i]) ? round((float) $qtys[$i], 2) : 0;
        if ($pid <= 0 || $qty <= 0) {
            continue;
        }
        $poItemId = isset($poItemIds[$i]) ? (int) $poItemIds[$i] : 0;
        $unit = isset($units[$i]) ? trim((string) $units[$i]) : '';
        $pName = isset($names[$i]) ? trim((string) $names[$i]) : '';
        $pDesc = isset($descs[$i]) ? trim((string) $descs[$i]) : '';
        if ($pName === '') {
            $pName = (string) ($productMap[$pid]['name'] ?? '');
        }
        if ($unit === '') {
            $unit = (string) ($productMap[$pid]['unit'] ?? '');
        }
        $conn->query(
            'INSERT INTO inward_items
             (inward_id, purchase_order_item_id, product_id, product_name, product_description, qty, unit, sort_order, created_by, updated_by)
             VALUES (' . $inwardId . ', ' . $poItemId . ', ' . $pid . ', \''
            . $conn->real_escape_string($pName) . '\', \''
            . $conn->real_escape_string($pDesc) . '\', '
            . number_format($qty, 2, '.', '') . ', \''
            . $conn->real_escape_string($unit) . '\', '
            . (++$sort) . ', ' . $userId . ', ' . $userId . ')'
        );
    }
}

function saveInward(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensureInwardTables($conn);
    if (!function_exists('isInwardNoAuto')) {
        require_once __DIR__ . '/settings.php';
    }
    $id = (int) $id;
    $userId = (int) ($userId > 0 ? $userId : auditUserId());
    $no = trim((string) ($data['inward_no'] ?? ''));
    $inwardDate = trim((string) ($data['inward_date'] ?? date('Y-m-d')));
    $poId = (int) ($data['purchase_order_id'] ?? 0);
    $vendorId = (int) ($data['vendor_id'] ?? 0);
    $vendorName = trim((string) ($data['vendor_name'] ?? ''));
    $warehouseId = (int) ($data['warehouse_id'] ?? 0);
    $transportBy = trim((string) ($data['transport_by'] ?? ''));
    $transporterDetail = trim((string) ($data['transporter_detail'] ?? ''));
    $remarks = trim((string) ($data['remarks'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $inwardDate)) {
        $inwardDate = date('Y-m-d');
    }
    if ($poId > 0) {
        if (!function_exists('getPurchaseOrderRow') || !function_exists('canCreateInwardFromPurchaseOrder')) {
            require_once __DIR__ . '/purchase_order_helper.php';
        }
        $po = getPurchaseOrderRow($poId);
        if (!$po || !dbIsStatusActive($po['status'] ?? 0)) {
            return ['ok' => false, 'error' => 'Purchase order not found.', 'id' => $id];
        }
        if ($id <= 0 && !canCreateInwardFromPurchaseOrder($po['po_status'] ?? '')) {
            return ['ok' => false, 'error' => 'Only Approved purchase orders can create inward.', 'id' => $id];
        }
        $vendorId = (int) ($po['vendor_id'] ?? $vendorId);
        $vendorName = trim((string) ($po['vendor_name'] ?? $vendorName));
        if ($warehouseId <= 0) {
            $warehouseId = (int) ($po['warehouse_id'] ?? 0);
        }
        // Cap qty by remaining (on edit, credit back this inward's current lines)
        $pendingMap = [];
        foreach (getPendingPurchaseOrderInwardLines($poId, $warehouseId) as $line) {
            $pendingMap[(int) $line['purchase_order_item_id']] = (float) $line['remaining_qty'];
        }
        if ($id > 0) {
            foreach (getInwardItems($id) as $cur) {
                $poi = (int) ($cur['purchase_order_item_id'] ?? 0);
                if ($poi <= 0) {
                    continue;
                }
                $pendingMap[$poi] = round(($pendingMap[$poi] ?? 0) + (float) ($cur['qty'] ?? 0), 2);
            }
        }
        $poItemIds = $data['purchase_order_item_id'] ?? [];
        $qtys = $data['qty'] ?? [];
        if (is_array($poItemIds) && is_array($qtys)) {
            foreach ($poItemIds as $i => $poi) {
                $poi = (int) $poi;
                if ($poi <= 0) {
                    continue;
                }
                $allow = isset($pendingMap[$poi]) ? (float) $pendingMap[$poi] : 0.0;
                $q = isset($qtys[$i]) ? round((float) $qtys[$i], 2) : 0;
                if ($q > $allow + 0.0005) {
                    return [
                        'ok' => false,
                        'error' => 'Inward qty exceeds remaining PO qty.',
                        'id' => $id,
                    ];
                }
            }
        }
    }
    if ($warehouseId <= 0) {
        return ['ok' => false, 'error' => 'Warehouse is required.', 'id' => $id];
    }

    $isEdit = $id > 0;
    if ($isEdit) {
        $existing = getInwardRow($id);
        if (!$existing || !dbIsStatusActive($existing['status'] ?? 0) || !canAccessInwardRecord($existing)) {
            return ['ok' => false, 'error' => 'Inward not found.', 'id' => $id];
        }
        reverseStockHistoryForRef('inward', $id, $userId);
        if (!isInwardNoAuto()) {
            if ($no === '') {
                return ['ok' => false, 'error' => 'Inward number is required.', 'id' => $id];
            }
        } else {
            $no = (string) ($existing['inward_no'] ?? $no);
        }
        $ok = $conn->query(
            "UPDATE inwards SET
                inward_no = '" . $conn->real_escape_string($no) . "',
                inward_date = '" . $conn->real_escape_string($inwardDate) . "',
                purchase_order_id = " . $poId . ",
                vendor_id = " . $vendorId . ",
                vendor_name = '" . $conn->real_escape_string($vendorName) . "',
                warehouse_id = " . $warehouseId . ",
                transport_by = '" . $conn->real_escape_string($transportBy) . "',
                transporter_detail = '" . $conn->real_escape_string($transporterDetail) . "',
                remarks = '" . $conn->real_escape_string($remarks) . "',
                updated_by = " . $userId . '
             WHERE id = ' . $id
        );
    } else {
        if ($no === '') {
            $no = isInwardNoAuto() ? generateInwardNo($conn) : '';
        }
        if ($no === '') {
            return ['ok' => false, 'error' => 'Inward number is required.', 'id' => 0];
        }
        $ok = $conn->query(
            "INSERT INTO inwards
             (inward_no, inward_date, purchase_order_id, vendor_id, vendor_name, warehouse_id,
              transport_by, transporter_detail, remarks, status, created_by, updated_by)
             VALUES (
                '" . $conn->real_escape_string($no) . "',
                '" . $conn->real_escape_string($inwardDate) . "',
                " . $poId . ", " . $vendorId . ",
                '" . $conn->real_escape_string($vendorName) . "',
                " . $warehouseId . ",
                '" . $conn->real_escape_string($transportBy) . "',
                '" . $conn->real_escape_string($transporterDetail) . "',
                '" . $conn->real_escape_string($remarks) . "',
                'active', " . $userId . ', ' . $userId . '
             )'
        );
        $id = (int) $conn->insert_id;
    }
    if (!$ok) {
        return ['ok' => false, 'error' => 'Save failed.', 'id' => $id];
    }
    saveInwardItems($id, $data, $userId);
    $stock = applyInwardStock($id, $userId);
    if (!$stock['ok']) {
        return ['ok' => false, 'error' => (string) ($stock['error'] ?? 'Stock update failed.'), 'id' => $id];
    }
    if ($poId > 0) {
        updatePurchaseOrderInwardStatus($poId);
    }
    if ($id > 0 && $no !== '') {
        if (!function_exists('crmDocumentPdfDeleteStored')) {
            require_once __DIR__ . '/document_pdf_helper.php';
        }
        crmDocumentPdfDeleteStored('inward', $no);
    }
    return ['ok' => true, 'id' => $id, 'inward_no' => $no];
}

function softDeleteInward($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $row = getInwardRow($id);
    reverseStockHistoryForRef('inward', $id);
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE inwards SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy
        . " WHERE id = " . $id . " AND status = 'active'"
    );
    $done = $ok && (int) $conn->affected_rows > 0;
    if ($done && $row && !empty($row['inward_no'])) {
        if (!function_exists('crmDocumentPdfDeleteStored')) {
            require_once __DIR__ . '/document_pdf_helper.php';
        }
        crmDocumentPdfDeleteStored('inward', (string) $row['inward_no']);
    }
    return $done;
}

function restoreInward($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE inwards SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy
        . " WHERE id = " . $id . " AND status = 'inactive'"
    );
    if ($ok && (int) $conn->affected_rows > 0) {
        applyInwardStock($id, $updatedBy);
    }
    return $ok && (int) $conn->affected_rows > 0;
}

function inwardAjaxListJson()
{
    $conn = getDBConnection();
    ensureInwardTables($conn);
    $dt = crmDtParams(100);
    $q = $dt['search'];
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');
    $canDelete = canAccess('inwards', 'delete');
    if (!$canDelete && $recordStatus !== 'active') {
        $recordStatus = 'active';
    }
    $where = [];
    if ($recordStatus === 'active') {
        $where[] = "i.status = 'active'";
    } elseif ($recordStatus === 'inactive') {
        $where[] = "i.status = 'inactive'";
    }
    if (!isAdmin()) {
        if (!canAccess('inwards', 'all_data')) {
            if (canAccess('inwards', 'personal_data')) {
                if (!function_exists('teamScopeSql')) {
                    require_once __DIR__ . '/permission_helper.php';
                }
                $where[] = teamScopeSql('i.created_by');
            } else {
                $where[] = '1=0';
            }
        }
    }
    $whereBase = $where;
    if ($q !== '') {
        $like = $conn->real_escape_string('%' . $q . '%');
        $where[] = "(i.inward_no LIKE '{$like}' OR i.vendor_name LIKE '{$like}')";
    }
    if ($where === []) {
        $where[] = '1=1';
    }
    $whereSql = implode(' AND ', $where);
    $whereBaseSql = implode(' AND ', $whereBase !== [] ? $whereBase : ['1=1']);
    [$recordsTotal, $recordsFiltered, $res] = crmDtQuery(
        $conn,
        'i.*, (SELECT COUNT(*) FROM inward_items x WHERE x.inward_id = i.id) AS item_count',
        'inwards i WHERE ' . $whereSql,
        'i.id DESC',
        $dt,
        'inwards i WHERE ' . $whereBaseSql
    );
    $data = [];
    $sr = $dt['start'] + 1;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $isActive = dbIsStatusActive($row['status'] ?? 1);
            $label = (string) ($row['inward_no'] ?? '');
            $actions = _inwardActionMenu($id, $label, $isActive, $canDelete);
            if (!function_exists('crmRecordStatusToggleHtml')) {
                require_once __DIR__ . '/record_status_helper.php';
            }
            $recordStatusCell = crmRecordStatusToggleHtml($id, $isActive, [
                'can_toggle' => $canDelete,
                'activate_url' => app_url('inwards/restore.php?id=' . $id),
                'deactivate_url' => app_url('inwards/delete.php?id=' . $id),
            ]);
            $inwardDate = (string) ($row['inward_date'] ?? '');
            $data[] = [
                '<span class="crm-sr">' . ($sr++) . '</span>',
                '<span class="code-badge">' . htmlspecialchars($label) . '</span>',
                htmlspecialchars($inwardDate !== '' ? date('d-m-Y', strtotime($inwardDate)) : '—'),
                htmlspecialchars((string) ($row['vendor_name'] ?? '—')),
                '<span class="crm-badge">' . (int) ($row['item_count'] ?? 0) . '</span>',
                $recordStatusCell,
                $actions,
            ];
        }
    }
    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}

function _inwardActionMenu($id, $label, $isActive, $canDelete)
{
    $esc = htmlspecialchars($label);
    $items = '';
    $items .= '<a href="' . htmlspecialchars(app_url('inwards/view.php?id=' . $id)) . '" class="crm-action-item" role="menuitem">'
        . '<i class="fa-solid fa-eye"></i><span>View</span></a>';
    if ($isActive && $canDelete) {
        $items .= '<a href="' . htmlspecialchars(app_url('inwards/delete.php?id=' . $id)) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . $esc . '" role="menuitem">'
            . '<i class="fa-solid fa-trash"></i><span>Delete</span></a>';
    }
    return '<div class="crm-action-menu">'
        . '<button type="button" class="crm-action-dots" title="Actions" aria-label="Actions" aria-expanded="false" aria-haspopup="true">'
        . '<i class="fa-solid fa-ellipsis-vertical"></i></button>'
        . '<div class="crm-action-dropdown" role="menu" hidden>' . $items . '</div></div>';
}