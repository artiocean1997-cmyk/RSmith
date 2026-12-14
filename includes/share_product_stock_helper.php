<?php
/**
 * Share product stock to customer (allocation record; does not deduct warehouse stock)
 */
require_once __DIR__ . '/product_stock_helper.php';

function ensureShareProductStockTables($conn = null)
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

function getShareProductStockRow($id)
{
    $conn = getDBConnection();
    ensureShareProductStockTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM share_product_stock WHERE id = ' . $id . ' LIMIT 1');
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

function getShareProductStockCustomerOptions()
{
    if (!function_exists('getQuotationCustomerOptions')) {
        require_once __DIR__ . '/quotation_helper.php';
    }
    return getQuotationCustomerOptions();
}

function getShareProductStockProductOptions()
{
    if (!function_exists('getQuotationProductOptions')) {
        require_once __DIR__ . '/quotation_helper.php';
    }
    return getQuotationProductOptions();
}

function canAccessShareProductStockRecord(array $row)
{
    if (!function_exists('canAccessTeamOwnedRecord')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return canAccessTeamOwnedRecord($row, 'share_product_stock', ['created_by']);
}

function saveShareProductStock(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensureShareProductStockTables($conn);
    $id = (int) $id;
    $userId = (int) ($userId > 0 ? $userId : auditUserId());
    $customerId = (int) ($data['customer_id'] ?? 0);
    $customerName = trim((string) ($data['customer_name'] ?? ''));
    $warehouseId = (int) ($data['warehouse_id'] ?? 0);
    $productId = (int) ($data['product_id'] ?? 0);
    $variantId = (int) ($data['variant_id'] ?? 0);
    $qty = round((float) ($data['qty'] ?? 0), 3);
    $remarks = trim((string) ($data['remarks'] ?? ''));

    if ($customerId > 0) {
        if (!function_exists('getCustomerRow')) {
            require_once __DIR__ . '/customer_helper.php';
        }
        $cust = getCustomerRow($customerId);
        if ($cust) {
            $customerName = trim((string) ($cust['customer_name'] ?? $customerName));
        }
    }
    if ($customerId <= 0 || $customerName === '') {
        return ['ok' => false, 'error' => 'Please select a customer.', 'id' => $id];
    }
    if ($warehouseId <= 0) {
        return ['ok' => false, 'error' => 'Please select a warehouse.', 'id' => $id];
    }
    if ($productId <= 0) {
        return ['ok' => false, 'error' => 'Please select a product.', 'id' => $id];
    }
    if ($qty <= 0) {
        return ['ok' => false, 'error' => 'Quantity must be greater than zero.', 'id' => $id];
    }

    $productMap = getShareProductStockProductOptions();
    $productName = trim((string) ($productMap[$productId]['name'] ?? ''));
    if ($productName === '') {
        $productName = trim((string) ($productMap[$productId]['label'] ?? ''));
    }

    if ($id > 0) {
        $ok = $conn->query(
            "UPDATE share_product_stock SET
                customer_id = " . $customerId . ",
                customer_name = '" . $conn->real_escape_string($customerName) . "',
                warehouse_id = " . $warehouseId . ",
                product_id = " . $productId . ",
                variant_id = " . $variantId . ",
                product_name = '" . $conn->real_escape_string($productName) . "',
                qty = " . number_format($qty, 3, '.', '') . ",
                remarks = '" . $conn->real_escape_string($remarks) . "',
                updated_by = " . $userId . "
             WHERE id = " . $id . " AND status = 'active'"
        );
    } else {
        $ok = $conn->query(
            "INSERT INTO share_product_stock
             (customer_id, customer_name, warehouse_id, product_id, variant_id, product_name, qty, remarks, status, created_by, updated_by)
             VALUES (
                " . $customerId . ",
                '" . $conn->real_escape_string($customerName) . "',
                " . $warehouseId . ",
                " . $productId . ",
                " . $variantId . ",
                '" . $conn->real_escape_string($productName) . "',
                " . number_format($qty, 3, '.', '') . ",
                '" . $conn->real_escape_string($remarks) . "',
                'active', " . $userId . ", " . $userId . "
             )"
        );
        $id = (int) $conn->insert_id;
    }
    if (!$ok) {
        return ['ok' => false, 'error' => 'Save failed.', 'id' => $id];
    }
    return ['ok' => true, 'id' => $id];
}

function softDeleteShareProductStock($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE share_product_stock SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy
        . " WHERE id = " . $id . " AND status = 'active'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function restoreShareProductStock($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE share_product_stock SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy
        . " WHERE id = " . $id . " AND status = 'inactive'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function shareProductStockAjaxListJson()
{
    $conn = getDBConnection();
    ensureShareProductStockTables($conn);
    $dt = crmDtParams(100);
    $q = $dt['search'];
    $warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');
    $canDelete = canAccess('share_product_stock', 'delete');
    $canEdit = canAccess('share_product_stock', 'edit');
    if (!$canDelete && $recordStatus !== 'active') {
        $recordStatus = 'active';
    }

    $where = [];
    if ($recordStatus === 'active') {
        $where[] = "s.status = 'active'";
    } elseif ($recordStatus === 'inactive') {
        $where[] = "s.status = 'inactive'";
    }
    if (!isAdmin()) {
        if (!canAccess('share_product_stock', 'all_data')) {
            if (canAccess('share_product_stock', 'personal_data')) {
                if (!function_exists('teamScopeSql')) {
                    require_once __DIR__ . '/permission_helper.php';
                }
                $where[] = teamScopeSql('s.created_by');
            } else {
                $where[] = '1=0';
            }
        }
    }
    $whereBase = $where;
    if ($warehouseId > 0) {
        $where[] = 's.warehouse_id = ' . $warehouseId;
    }
    if ($q !== '') {
        $like = $conn->real_escape_string('%' . $q . '%');
        $where[] = "(s.customer_name LIKE '{$like}' OR s.product_name LIKE '{$like}' OR s.remarks LIKE '{$like}')";
    }
    if ($where === []) {
        $where[] = '1=1';
    }

    if (!function_exists('getMasterNameMap')) {
        require_once __DIR__ . '/master_helper.php';
    }
    $whMap = getMasterNameMap('warehouses');

    $whereSql = implode(' AND ', $where);
    $whereBaseSql = implode(' AND ', $whereBase !== [] ? $whereBase : ['1=1']);
    [$recordsTotal, $recordsFiltered, $res] = crmDtQuery(
        $conn,
        's.*',
        'share_product_stock s WHERE ' . $whereSql,
        's.id DESC',
        $dt,
        'share_product_stock s WHERE ' . $whereBaseSql
    );
    $data = [];
    $sr = $dt['start'] + 1;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $isActive = dbIsStatusActive($row['status'] ?? 1);
            $custLabel = (string) ($row['customer_name'] ?? '—');
            $whName = (string) ($whMap[(int) ($row['warehouse_id'] ?? 0)] ?? '—');
            $pName = trim((string) ($row['product_name'] ?? ''));
            $pName = preg_replace('/\s*\[Var\s+\d+\]\s*/i', '', $pName);
            $pName = trim((string) $pName);
            $pid = (int) ($row['product_id'] ?? 0);
            $vid = (int) ($row['variant_id'] ?? 0);
            if ($pid > 0) {
                if (!function_exists('crmProductLineLabel') || !function_exists('getQuotationProductOptions')) {
                    require_once __DIR__ . '/quotation_helper.php';
                }
                static $prodMap = null;
                if ($prodMap === null) {
                    $prodMap = getQuotationProductOptions();
                }
                // Always resolve from master so variant name/code show correctly (no [Var id])
                $resolved = crmProductLineLabel($pid, $vid, $prodMap, '');
                if ($resolved !== '' && $resolved !== '—') {
                    $pName = $resolved;
                }
            }
            if ($pName === '') {
                $pName = '—';
            }
            $qty = number_format((float) ($row['qty'] ?? 0), 3, '.', '');
            $remarks = trim((string) ($row['remarks'] ?? ''));
            $actions = _shareProductStockActionMenu($id, $custLabel, $isActive, $canEdit, $canDelete);
            if (!function_exists('crmRecordStatusToggleHtml')) {
                require_once __DIR__ . '/record_status_helper.php';
            }
            $recordStatusCell = crmRecordStatusToggleHtml($id, $isActive, [
                'can_toggle' => $canDelete,
                'activate_url' => app_url('share_product_stock/restore.php?id=' . $id),
                'deactivate_url' => app_url('share_product_stock/delete.php?id=' . $id),
            ]);
            $data[] = [
                '<span class="crm-sr">' . ($sr++) . '</span>',
                htmlspecialchars($custLabel),
                htmlspecialchars($whName),
                htmlspecialchars($pName),
                '<span class="crm-badge">' . htmlspecialchars($qty) . '</span>',
                htmlspecialchars($remarks !== '' ? $remarks : '—'),
                $recordStatusCell,
                $actions,
            ];
        }
    }
    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}

function _shareProductStockActionMenu($id, $label, $isActive, $canEdit, $canDelete)
{
    $esc = htmlspecialchars($label);
    $items = '';
    if ($isActive && $canEdit) {
        $items .= '<a href="' . htmlspecialchars(app_url('share_product_stock/edit.php?id=' . $id)) . '" class="crm-action-item"><i class="fa-solid fa-pen"></i><span>Edit</span></a>';
    }
    if ($isActive && $canDelete) {
        $items .= '<a href="' . htmlspecialchars(app_url('share_product_stock/delete.php?id=' . $id)) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . $esc . '"><i class="fa-solid fa-trash"></i><span>Delete</span></a>';
    }
    if ($items === '') {
        return '<span class="crm-cell-empty">—</span>';
    }
    return '<div class="crm-action-menu"><button type="button" class="crm-action-dots" aria-expanded="false"><i class="fa-solid fa-ellipsis-vertical"></i></button><div class="crm-action-dropdown" role="menu" hidden>' . $items . '</div></div>';
}