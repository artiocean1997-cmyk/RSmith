<?php
/**
 * Purchase order helper
 */

function ensurePurchaseOrderTables($conn = null)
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

function generatePurchaseOrderNo($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensurePurchaseOrderTables($conn);
    if (!function_exists('getPurchaseOrderNoPrefix')) {
        require_once __DIR__ . '/settings.php';
    }
    $code = getPurchaseOrderNoPrefix();
    $year = date('Y');
    $prefix = $code . '-' . $year . '-';
    $likeEsc = $conn->real_escape_string($prefix . '%');
    $res = $conn->query(
        "SELECT po_no FROM purchase_orders WHERE po_no LIKE '{$likeEsc}' ORDER BY id DESC LIMIT 1"
    );
    $last = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    $next = 1;
    if ($last && preg_match('/(\d+)$/', (string) ($last['po_no'] ?? ''), $m)) {
        $next = ((int) $m[1]) + 1;
    }
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

function normalizePurchaseOrderStatus($status)
{
    $s = strtolower(trim((string) $status));
    $allowed = ['pending', 'approve', 'partial_received', 'full_received'];
    return in_array($s, $allowed, true) ? $s : 'pending';
}

function purchaseOrderStatusLabel($status)
{
    $map = [
        'pending' => 'Pending',
        'approve' => 'Approve',
        'partial_received' => 'Partial Received',
        'full_received' => 'Full Received',
    ];
    $key = normalizePurchaseOrderStatus($status);
    return $map[$key] ?? 'Pending';
}

function purchaseOrderStatusBadge($status)
{
    $key = normalizePurchaseOrderStatus($status);
    $label = htmlspecialchars(purchaseOrderStatusLabel($key));
    $cls = 'is-muted';
    if ($key === 'approve') {
        $cls = 'is-success';
    } elseif ($key === 'partial_received') {
        $cls = 'is-warn';
    } elseif ($key === 'full_received') {
        $cls = 'is-info';
    }
    return '<span class="status-badge ' . $cls . '">' . $label . '</span>';
}

function isPurchaseOrderPendingStatus($status)
{
    return normalizePurchaseOrderStatus($status) === 'pending';
}

function isPurchaseOrderApproveStatus($status)
{
    return normalizePurchaseOrderStatus($status) === 'approve';
}

function canCreateInwardFromPurchaseOrder($status)
{
    $s = normalizePurchaseOrderStatus($status);
    return in_array($s, ['approve', 'partial_received'], true);
}

/**
 * Approve PO (Pending → Approve only).
 * @return array{ok:bool,message?:string}
 */
function approvePurchaseOrder($purchaseOrderId)
{
    $purchaseOrderId = (int) $purchaseOrderId;
    if ($purchaseOrderId <= 0) {
        return ['ok' => false, 'message' => 'Invalid purchase order.'];
    }
    $row = getPurchaseOrderRow($purchaseOrderId);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0)) {
        return ['ok' => false, 'message' => 'Purchase order not found.'];
    }
    if (!function_exists('canAccess') || !canAccess('purchase_orders', 'edit')) {
        return ['ok' => false, 'message' => 'No permission to approve.'];
    }
    if (!canAccessPurchaseOrderRecord($row)) {
        return ['ok' => false, 'message' => 'Access denied.'];
    }
    if (!isPurchaseOrderPendingStatus($row['po_status'] ?? 'pending')) {
        return ['ok' => false, 'message' => 'Only Pending orders can be approved.'];
    }
    $conn = getDBConnection();
    $uid = function_exists('auditUserId') ? auditUserId() : 0;
    $ok = $conn->query(
        "UPDATE purchase_orders SET po_status = 'approve', updated_by = " . (int) $uid
        . ' WHERE id = ' . $purchaseOrderId
    );
    if (!$ok) {
        return ['ok' => false, 'message' => 'Failed to update status.'];
    }
    return ['ok' => true, 'message' => 'Purchase order approved.'];
}

function getPurchaseOrderRow($id)
{
    $conn = getDBConnection();
    ensurePurchaseOrderTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM purchase_orders WHERE id = ' . $id . ' LIMIT 1');
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

function getPurchaseOrderItems($poId)
{
    $conn = getDBConnection();
    ensurePurchaseOrderTables($conn);
    $poId = (int) $poId;
    $rows = [];
    if ($poId <= 0) {
        return $rows;
    }
    $res = $conn->query(
        'SELECT * FROM purchase_order_items WHERE purchase_order_id = ' . $poId
        . ' ORDER BY sort_order ASC, id ASC'
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function getPoProductOptions()
{
    if (!function_exists('getQuotationProductOptions')) {
        require_once __DIR__ . '/quotation_helper.php';
    }
    return getQuotationProductOptions();
}

function getPoVendorOptions()
{
    if (!function_exists('getVendorOptions')) {
        require_once __DIR__ . '/vendor_helper.php';
    }
    return getVendorOptions();
}

function canAccessPurchaseOrderRecord(array $row)
{
    if (!function_exists('canAccessTeamOwnedRecord')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return canAccessTeamOwnedRecord($row, 'purchase_orders', ['created_by']);
}

function savePurchaseOrderItems($poId, array $data, $applyGst, $userId = 0)
{
    $conn = getDBConnection();
    $poId = (int) $poId;
    $userId = (int) $userId;
    if ($poId <= 0) {
        return ['subtotal' => 0, 'tax_total' => 0, 'grand_total' => 0];
    }
    $conn->query('DELETE FROM purchase_order_items WHERE purchase_order_id = ' . $poId);
    $productMap = getPoProductOptions();
    $pids = $data['product_id'] ?? [];
    if (!is_array($pids)) {
        $pids = [];
    }
    $vids = $data['variant_id'] ?? [];
    $qtys = $data['qty'] ?? [];
    $rates = $data['rate'] ?? [];
    $units = $data['unit'] ?? [];
    $hsns = $data['hsn'] ?? [];
    $gstRates = $data['gst_rate'] ?? [];
    $subtotal = 0.0;
    $taxTotal = 0.0;
    $sort = 0;
    foreach ($pids as $i => $pid) {
        $pid = (int) $pid;
        if ($pid <= 0) {
            continue;
        }
        $vid = isset($vids[$i]) ? (int) $vids[$i] : 0;
        $qty = isset($qtys[$i]) ? round((float) $qtys[$i], 2) : 0;
        $rate = isset($rates[$i]) ? round((float) $rates[$i], 2) : 0;
        if ($qty <= 0) {
            continue;
        }
        $amount = round($qty * $rate, 2);
        $pMeta = $productMap[$pid] ?? [];
        $variantRow = null;
        if ($vid > 0 && !empty($pMeta['variants']) && is_array($pMeta['variants'])) {
            foreach ($pMeta['variants'] as $vr) {
                if ((int) ($vr['id'] ?? 0) === $vid) {
                    $variantRow = $vr;
                    break;
                }
            }
        }
        if (!function_exists('crmProductOptionLabel')) {
            require_once __DIR__ . '/quotation_helper.php';
        }
        $pName = $pMeta !== [] ? crmProductOptionLabel($pMeta, $variantRow) : '';
        $unit = isset($units[$i]) ? trim((string) $units[$i]) : '';
        if ($unit === '') {
            $unit = (string) ($pMeta['unit'] ?? '');
        }
        $hsn = isset($hsns[$i]) ? trim((string) $hsns[$i]) : '';
        if ($hsn === '') {
            $hsn = (string) ($pMeta['hsn'] ?? '');
        }
        $gstRate = isset($gstRates[$i]) ? round((float) $gstRates[$i], 2) : 0;
        if ($gstRate <= 0) {
            $gstRate = round((float) ($pMeta['gst_rate'] ?? 0), 2);
        }
        $taxAmount = 0.0;
        if ($applyGst && $gstRate > 0) {
            $taxAmount = round($amount * $gstRate / 100, 2);
        }
        $subtotal += $amount;
        $taxTotal += $taxAmount;
        $conn->query(
            'INSERT INTO purchase_order_items
             (purchase_order_id, product_id, variant_id, product_name, hsn, unit, qty, rate, amount,
              gst_rate, tax_amount, sort_order, created_by, updated_by)
             VALUES (' . $poId . ', ' . $pid . ', ' . $vid . ', \''
            . $conn->real_escape_string($pName) . '\', \''
            . $conn->real_escape_string($hsn) . '\', \''
            . $conn->real_escape_string($unit) . '\', '
            . number_format($qty, 2, '.', '') . ', '
            . number_format($rate, 2, '.', '') . ', '
            . number_format($amount, 2, '.', '') . ', '
            . number_format($gstRate, 2, '.', '') . ', '
            . number_format($taxAmount, 2, '.', '') . ', '
            . (++$sort) . ', ' . $userId . ', ' . $userId . ')'
        );
    }
    $grand = round($subtotal + $taxTotal);
    return [
        'subtotal' => round($subtotal, 2),
        'tax_total' => round($taxTotal, 2),
        'grand_total' => $grand,
    ];
}

function savePurchaseOrder(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensurePurchaseOrderTables($conn);
    if (!function_exists('isPurchaseOrderNoAuto')) {
        require_once __DIR__ . '/settings.php';
    }
    $id = (int) $id;
    $userId = (int) ($userId > 0 ? $userId : auditUserId());
    $no = trim((string) ($data['po_no'] ?? ''));
    $poDate = trim((string) ($data['po_date'] ?? date('Y-m-d')));
    $vendorId = (int) ($data['vendor_id'] ?? 0);
    $vendorName = trim((string) ($data['vendor_name'] ?? ''));
    $warehouseId = (int) ($data['warehouse_id'] ?? 0);
    $remarks = trim((string) ($data['remarks'] ?? ''));
    $applyGst = !empty($data['apply_gst']) ? 1 : 0;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $poDate)) {
        $poDate = date('Y-m-d');
    }
    $vendorCountryId = 0;
    if ($vendorId > 0) {
        if (!function_exists('getVendorRow')) {
            require_once __DIR__ . '/vendor_helper.php';
        }
        $v = getVendorRow($vendorId);
        if ($v) {
            $vendorName = trim((string) ($v['name'] ?? $vendorName));
            $vendorCountryId = (int) ($v['country_id'] ?? 0);
        }
    }
    if (!function_exists('isIndiaCountryId')) {
        require_once __DIR__ . '/master_helper.php';
    }
    if (!isIndiaCountryId($vendorCountryId)) {
        $applyGst = 0;
        $data['apply_gst'] = '0';
    }
    if ($vendorName === '') {
        return ['ok' => false, 'error' => 'Vendor is required.', 'id' => $id];
    }
    if ($warehouseId <= 0) {
        return ['ok' => false, 'error' => 'Warehouse is required.', 'id' => $id];
    }

    if ($id > 0) {
        $existing = getPurchaseOrderRow($id);
        if (!$existing || !dbIsStatusActive($existing['status'] ?? 0) || !canAccessPurchaseOrderRecord($existing)) {
            return ['ok' => false, 'error' => 'Purchase order not found.', 'id' => $id];
        }
        if (!isPurchaseOrderNoAuto()) {
            if ($no === '') {
                return ['ok' => false, 'error' => 'PO number is required.', 'id' => $id];
            }
        } else {
            $no = (string) ($existing['po_no'] ?? $no);
        }
        $dupRes = $conn->query(
            "SELECT id FROM purchase_orders WHERE po_no = '" . $conn->real_escape_string($no)
            . "' AND id <> " . $id . ' LIMIT 1'
        );
        if ($dupRes && $dupRes->num_rows > 0) {
            return ['ok' => false, 'error' => 'PO number already exists.', 'id' => $id];
        }
        $totals = savePurchaseOrderItems($id, $data, (bool) $applyGst, $userId);
        $ok = $conn->query(
            "UPDATE purchase_orders SET
                po_no = '" . $conn->real_escape_string($no) . "',
                po_date = '" . $conn->real_escape_string($poDate) . "',
                vendor_id = " . $vendorId . ",
                vendor_name = '" . $conn->real_escape_string($vendorName) . "',
                warehouse_id = " . $warehouseId . ",
                remarks = '" . $conn->real_escape_string($remarks) . "',
                subtotal = " . number_format($totals['subtotal'], 2, '.', '') . ',
                tax_total = ' . number_format($totals['tax_total'], 2, '.', '') . ',
                grand_total = ' . number_format($totals['grand_total'], 2, '.', '') . ',
                apply_gst = ' . (int) $applyGst . ',
                updated_by = ' . $userId . '
             WHERE id = ' . $id
        );
    } else {
        if ($no === '') {
            if (isPurchaseOrderNoAuto()) {
                $no = generatePurchaseOrderNo($conn);
            } else {
                return ['ok' => false, 'error' => 'PO number is required.', 'id' => 0];
            }
        }
        $dupRes = $conn->query(
            "SELECT id FROM purchase_orders WHERE po_no = '" . $conn->real_escape_string($no) . "' LIMIT 1"
        );
        if ($dupRes && $dupRes->num_rows > 0) {
            return ['ok' => false, 'error' => 'PO number already exists.', 'id' => 0];
        }
        $ok = $conn->query(
            "INSERT INTO purchase_orders
             (po_no, po_date, vendor_id, vendor_name, warehouse_id, remarks,
              subtotal, tax_total, grand_total, apply_gst, po_status, status, created_by, updated_by)
             VALUES (
                '" . $conn->real_escape_string($no) . "',
                '" . $conn->real_escape_string($poDate) . "',
                " . $vendorId . ",
                '" . $conn->real_escape_string($vendorName) . "',
                " . $warehouseId . ",
                '" . $conn->real_escape_string($remarks) . "',
                0, 0, 0, " . (int) $applyGst . ", 'pending', 'active', " . $userId . ', ' . $userId . '
             )'
        );
        $id = (int) $conn->insert_id;
        $totals = savePurchaseOrderItems($id, $data, (bool) $applyGst, $userId);
        $conn->query(
            'UPDATE purchase_orders SET subtotal = ' . number_format($totals['subtotal'], 2, '.', '')
            . ', tax_total = ' . number_format($totals['tax_total'], 2, '.', '')
            . ', grand_total = ' . number_format($totals['grand_total'], 2, '.', '')
            . ' WHERE id = ' . $id
        );
    }
    if (!$ok) {
        return ['ok' => false, 'error' => 'Save failed.', 'id' => $id];
    }
    return ['ok' => true, 'id' => $id, 'po_no' => $no];
}

function softDeletePurchaseOrder($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE purchase_orders SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy
        . " WHERE id = " . $id . " AND status = 'active'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function restorePurchaseOrder($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE purchase_orders SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy
        . " WHERE id = " . $id . " AND status = 'inactive'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function purchaseOrderAjaxListJson()
{
    if (!function_exists('formatCrmMoney')) {
        require_once __DIR__ . '/master_helper.php';
    }
    $conn = getDBConnection();
    ensurePurchaseOrderTables($conn);
    $dt = crmDtParams(100);
    $q = $dt['search'];
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');
    $poStatus = strtolower(trim((string) ($_POST['po_status'] ?? '')));
    $canDelete = canAccess('purchase_orders', 'delete');
    $canEdit = canAccess('purchase_orders', 'edit');
    $canInwardAdd = function_exists('canAccess') && canAccess('inwards', 'add');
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
        if (!canAccess('purchase_orders', 'all_data')) {
            if (canAccess('purchase_orders', 'personal_data')) {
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
    if ($poStatus !== '' && in_array($poStatus, ['pending', 'approve', 'partial_received', 'full_received'], true)) {
        $where[] = "p.po_status = '" . $conn->real_escape_string($poStatus) . "'";
    }
    if ($q !== '') {
        $like = $conn->real_escape_string('%' . $q . '%');
        $where[] = "(p.po_no LIKE '{$like}' OR p.vendor_name LIKE '{$like}')";
    }
    if ($where === []) {
        $where[] = '1=1';
    }
    $whereSql = implode(' AND ', $where);
    $whereBaseSql = implode(' AND ', $whereBase !== [] ? $whereBase : ['1=1']);
    [$recordsTotal, $recordsFiltered, $res] = crmDtQuery(
        $conn,
        'p.*, v.country_id AS vendor_country_id,
         (SELECT COUNT(*) FROM purchase_order_items i WHERE i.purchase_order_id = p.id) AS item_count',
        'purchase_orders p
         LEFT JOIN vendors v ON v.id = p.vendor_id
         WHERE ' . $whereSql,
        'p.id DESC',
        $dt,
        'purchase_orders p WHERE ' . $whereBaseSql
    );
    $data = [];
    $sr = $dt['start'] + 1;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $isActive = dbIsStatusActive($row['status'] ?? 1);
            $label = (string) ($row['po_no'] ?? '');
            $poStatus = normalizePurchaseOrderStatus($row['po_status'] ?? 'pending');
            $actions = _poActionMenu($id, $label, $isActive, $canEdit, $canDelete, $canInwardAdd, $poStatus);
            if (!function_exists('crmRecordStatusToggleHtml')) {
                require_once __DIR__ . '/record_status_helper.php';
            }
            $recordStatusCell = crmRecordStatusToggleHtml($id, $isActive, [
                'can_toggle' => $canDelete,
                'activate_url' => app_url('purchase_orders/restore.php?id=' . $id),
                'deactivate_url' => app_url('purchase_orders/delete.php?id=' . $id),
            ]);
            $poDate = (string) ($row['po_date'] ?? '');
            $data[] = [
                '<span class="crm-sr">' . ($sr++) . '</span>',
                '<span class="code-badge">' . htmlspecialchars($label) . '</span>',
                htmlspecialchars($poDate !== '' ? date('d-m-Y', strtotime($poDate)) : '—'),
                htmlspecialchars((string) ($row['vendor_name'] ?? '')),
                purchaseOrderStatusBadge($poStatus),
                '<span class="crm-badge">' . htmlspecialchars(formatCrmMoney($row['grand_total'] ?? 0, (int) ($row['vendor_country_id'] ?? 0))) . '</span>',
                '<span class="crm-badge">' . (int) ($row['item_count'] ?? 0) . '</span>',
                $recordStatusCell,
                $actions,
            ];
        }
    }
    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}

function _poActionMenu($id, $label, $isActive, $canEdit, $canDelete, $canInwardAdd = false, $poStatus = 'pending')
{
    $esc = htmlspecialchars($label);
    $items = '';
    $poStatus = normalizePurchaseOrderStatus($poStatus);
    if ($isActive && $canEdit && isPurchaseOrderPendingStatus($poStatus)) {
        $items .= '<a href="' . htmlspecialchars(app_url('purchase_orders/edit.php?id=' . $id)) . '" class="crm-action-item" role="menuitem">'
            . '<i class="fa-solid fa-pen"></i><span>Edit</span></a>';
    }
    if ($isActive && $canInwardAdd && canCreateInwardFromPurchaseOrder($poStatus)) {
        $items .= '<a href="' . htmlspecialchars(app_url('inwards/add.php?purchase_order_id=' . $id)) . '" class="crm-action-item" role="menuitem">'
            . '<i class="fa-solid fa-truck-ramp-box"></i><span>Create Inward</span></a>';
    }
    if ($isActive && $canDelete) {
        $items .= '<a href="' . htmlspecialchars(app_url('purchase_orders/delete.php?id=' . $id)) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . $esc . '" role="menuitem">'
            . '<i class="fa-solid fa-trash"></i><span>Delete</span></a>';
    }
    // Keep Approve last (same pattern as Sales Order)
    if ($isActive && $canEdit && isPurchaseOrderPendingStatus($poStatus)) {
        $approveUrl = app_url('purchase_orders/ajax_approve.php?id=' . $id);
        $items .= '<a href="' . htmlspecialchars($approveUrl) . '" class="crm-action-item btn-po-approve" data-ajax="1" data-name="' . $esc . '" role="menuitem">'
            . '<i class="fa-solid fa-circle-check"></i><span>Change to Approve</span></a>';
    }
    if ($items === '') {
        return '<span class="crm-cell-empty">—</span>';
    }
    return '<div class="crm-action-menu">'
        . '<button type="button" class="crm-action-dots" title="Actions" aria-label="Actions" aria-expanded="false" aria-haspopup="true">'
        . '<i class="fa-solid fa-ellipsis-vertical"></i></button>'
        . '<div class="crm-action-dropdown" role="menu" hidden>' . $items . '</div></div>';
}