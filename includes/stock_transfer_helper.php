<?php
/**
 * Stock transfer helper
 */
require_once __DIR__ . '/product_stock_helper.php';

function ensureStockTransferTables($conn = null)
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

function generateStockTransferNo($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensureStockTransferTables($conn);
    if (!function_exists('getStockTransferNoPrefix')) {
        require_once __DIR__ . '/settings.php';
    }
    $code = getStockTransferNoPrefix();
    $year = date('Y');
    $prefix = $code . '-' . $year . '-';
    $likeEsc = $conn->real_escape_string($prefix . '%');
    $res = $conn->query(
        "SELECT transfer_no FROM stock_transfers WHERE transfer_no LIKE '{$likeEsc}' ORDER BY id DESC LIMIT 1"
    );
    $last = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    $next = 1;
    if ($last && preg_match('/(\d+)$/', (string) ($last['transfer_no'] ?? ''), $m)) {
        $next = ((int) $m[1]) + 1;
    }
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

function getStockTransferRow($id)
{
    $conn = getDBConnection();
    ensureStockTransferTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM stock_transfers WHERE id = ' . $id . ' LIMIT 1');
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

function getStockTransferItems($transferId)
{
    $conn = getDBConnection();
    ensureStockTransferTables($conn);
    $transferId = (int) $transferId;
    $rows = [];
    if ($transferId <= 0) {
        return $rows;
    }
    $res = $conn->query(
        'SELECT * FROM stock_transfer_items WHERE stock_transfer_id = ' . $transferId
        . ' ORDER BY sort_order ASC, id ASC'
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function getStProductOptions()
{
    if (!function_exists('getQuotationProductOptions')) {
        require_once __DIR__ . '/quotation_helper.php';
    }
    return getQuotationProductOptions();
}

function canAccessStockTransferRecord(array $row)
{
    if (!function_exists('canAccessTeamOwnedRecord')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return canAccessTeamOwnedRecord($row, 'stock_transfers', ['created_by']);
}

function isStockTransferCompleted($status)
{
    return strtolower(trim((string) $status)) === 'completed';
}

function applyStockTransferMovements($transferId, $userId = 0)
{
    $row = getStockTransferRow($transferId);
    if (!$row || !dbIsStatusActive($row['status'] ?? 0)) {
        return ['ok' => false, 'error' => 'Transfer not found.'];
    }
    if (!isStockTransferCompleted($row['transfer_status'] ?? '')) {
        return ['ok' => true];
    }
    $fromWh = (int) ($row['from_warehouse_id'] ?? 0);
    $toWh = (int) ($row['to_warehouse_id'] ?? 0);
    if ($fromWh <= 0 || $toWh <= 0 || $fromWh === $toWh) {
        return ['ok' => false, 'error' => 'Invalid warehouses.'];
    }
    $items = getStockTransferItems($transferId);
    $note = 'Transfer ' . (string) ($row['transfer_no'] ?? '');
    foreach ($items as $it) {
        $pid = (int) ($it['product_id'] ?? 0);
        $vid = (int) ($it['variant_id'] ?? 0);
        $qty = (float) ($it['qty'] ?? 0);
        if ($pid <= 0 || $qty <= 0) {
            continue;
        }
        $out = adjustProductStockQty($fromWh, $pid, $vid, -$qty, 'stock_transfer', (int) $transferId, $note . ' (out)', $userId);
        if (!$out['ok']) {
            return $out;
        }
        $inn = adjustProductStockQty($toWh, $pid, $vid, $qty, 'stock_transfer', (int) $transferId, $note . ' (in)', $userId);
        if (!$inn['ok']) {
            return $inn;
        }
    }
    return ['ok' => true];
}

function saveStockTransferItems($transferId, array $data, $userId = 0)
{
    $conn = getDBConnection();
    $transferId = (int) $transferId;
    $userId = (int) $userId;
    if ($transferId <= 0) {
        return;
    }
    $conn->query('DELETE FROM stock_transfer_items WHERE stock_transfer_id = ' . $transferId);
    $productMap = getStProductOptions();
    $pids = $data['product_id'] ?? [];
    if (!is_array($pids)) {
        $pids = [];
    }
    $vids = $data['variant_id'] ?? [];
    $qtys = $data['qty'] ?? [];
    $units = $data['unit'] ?? [];
    $sort = 0;
    foreach ($pids as $i => $pid) {
        $pid = (int) $pid;
        $qty = isset($qtys[$i]) ? round((float) $qtys[$i], 2) : 0;
        if ($pid <= 0 || $qty <= 0) {
            continue;
        }
        $vid = isset($vids[$i]) ? (int) $vids[$i] : 0;
        $unit = isset($units[$i]) ? trim((string) $units[$i]) : '';
        $pName = (string) ($productMap[$pid]['name'] ?? '');
        if ($unit === '') {
            $unit = (string) ($productMap[$pid]['unit'] ?? '');
        }
        $conn->query(
            'INSERT INTO stock_transfer_items
             (stock_transfer_id, product_id, variant_id, product_name, qty, unit, sort_order, created_by, updated_by)
             VALUES (' . $transferId . ', ' . $pid . ', ' . $vid . ', \''
            . $conn->real_escape_string($pName) . '\', '
            . number_format($qty, 2, '.', '') . ', \''
            . $conn->real_escape_string($unit) . '\', '
            . (++$sort) . ', ' . $userId . ', ' . $userId . ')'
        );
    }
}

function saveStockTransfer(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensureStockTransferTables($conn);
    if (!function_exists('isStockTransferNoAuto')) {
        require_once __DIR__ . '/settings.php';
    }
    $id = (int) $id;
    $userId = (int) ($userId > 0 ? $userId : auditUserId());
    $no = trim((string) ($data['transfer_no'] ?? ''));
    $transferDate = trim((string) ($data['transfer_date'] ?? date('Y-m-d')));
    $fromWh = (int) ($data['from_warehouse_id'] ?? 0);
    $toWh = (int) ($data['to_warehouse_id'] ?? 0);
    $remarks = trim((string) ($data['remarks'] ?? ''));
    $transferStatus = trim((string) ($data['transfer_status'] ?? 'Pending'));
    if ($transferStatus === '') {
        $transferStatus = 'Pending';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $transferDate)) {
        $transferDate = date('Y-m-d');
    }
    if ($fromWh <= 0 || $toWh <= 0 || $fromWh === $toWh) {
        return ['ok' => false, 'error' => 'Select different from/to warehouses.', 'id' => $id];
    }

    $wasCompleted = false;
    if ($id > 0) {
        $existing = getStockTransferRow($id);
        if (!$existing || !dbIsStatusActive($existing['status'] ?? 0) || !canAccessStockTransferRecord($existing)) {
            return ['ok' => false, 'error' => 'Transfer not found.', 'id' => $id];
        }
        $wasCompleted = isStockTransferCompleted($existing['transfer_status'] ?? '');
        if ($wasCompleted) {
            reverseStockHistoryForRef('stock_transfer', $id, $userId);
        }
        if (!isStockTransferNoAuto()) {
            if ($no === '') {
                return ['ok' => false, 'error' => 'Transfer number is required.', 'id' => $id];
            }
        } else {
            $no = (string) ($existing['transfer_no'] ?? $no);
        }
        $ok = $conn->query(
            "UPDATE stock_transfers SET
                transfer_no = '" . $conn->real_escape_string($no) . "',
                transfer_date = '" . $conn->real_escape_string($transferDate) . "',
                from_warehouse_id = " . $fromWh . ',
                to_warehouse_id = ' . $toWh . ",
                remarks = '" . $conn->real_escape_string($remarks) . "',
                transfer_status = '" . $conn->real_escape_string($transferStatus) . "',
                updated_by = " . $userId . '
             WHERE id = ' . $id
        );
    } else {
        if ($no === '') {
            $no = isStockTransferNoAuto() ? generateStockTransferNo($conn) : '';
        }
        if ($no === '') {
            return ['ok' => false, 'error' => 'Transfer number is required.', 'id' => 0];
        }
        $ok = $conn->query(
            "INSERT INTO stock_transfers
             (transfer_no, transfer_date, from_warehouse_id, to_warehouse_id, remarks, transfer_status, status, created_by, updated_by)
             VALUES (
                '" . $conn->real_escape_string($no) . "',
                '" . $conn->real_escape_string($transferDate) . "',
                " . $fromWh . ', ' . $toWh . ",
                '" . $conn->real_escape_string($remarks) . "',
                '" . $conn->real_escape_string($transferStatus) . "',
                'active', " . $userId . ', ' . $userId . '
             )'
        );
        $id = (int) $conn->insert_id;
    }
    if (!$ok) {
        return ['ok' => false, 'error' => 'Save failed.', 'id' => $id];
    }
    saveStockTransferItems($id, $data, $userId);
    if (isStockTransferCompleted($transferStatus)) {
        $move = applyStockTransferMovements($id, $userId);
        if (!$move['ok']) {
            return ['ok' => false, 'error' => (string) ($move['error'] ?? 'Stock move failed.'), 'id' => $id];
        }
    }
    return ['ok' => true, 'id' => $id, 'transfer_no' => $no];
}

function softDeleteStockTransfer($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $row = getStockTransferRow($id);
    if ($row && isStockTransferCompleted($row['transfer_status'] ?? '')) {
        reverseStockHistoryForRef('stock_transfer', $id);
    }
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE stock_transfers SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy
        . " WHERE id = " . $id . " AND status = 'active'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function restoreStockTransfer($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE stock_transfers SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy
        . " WHERE id = " . $id . " AND status = 'inactive'"
    );
    if ($ok && (int) $conn->affected_rows > 0) {
        $row = getStockTransferRow($id);
        if ($row && isStockTransferCompleted($row['transfer_status'] ?? '')) {
            applyStockTransferMovements($id, $updatedBy);
        }
    }
    return $ok && (int) $conn->affected_rows > 0;
}

function stockTransferAjaxListJson()
{
    $conn = getDBConnection();
    ensureStockTransferTables($conn);
    $dt = crmDtParams(100);
    $q = $dt['search'];
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');
    $canDelete = canAccess('stock_transfers', 'delete');
    $canEdit = canAccess('stock_transfers', 'edit');
    if (!$canDelete && $recordStatus !== 'active') {
        $recordStatus = 'active';
    }
    $where = [];
    if ($recordStatus === 'active') {
        $where[] = "t.status = 'active'";
    } elseif ($recordStatus === 'inactive') {
        $where[] = "t.status = 'inactive'";
    }
    if (!isAdmin()) {
        if (!canAccess('stock_transfers', 'all_data')) {
            if (canAccess('stock_transfers', 'personal_data')) {
                if (!function_exists('teamScopeSql')) {
                    require_once __DIR__ . '/permission_helper.php';
                }
                $where[] = teamScopeSql('t.created_by');
            } else {
                $where[] = '1=0';
            }
        }
    }
    $whereBase = $where;
    if ($q !== '') {
        $like = $conn->real_escape_string('%' . $q . '%');
        $where[] = "(t.transfer_no LIKE '{$like}')";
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
        't.*, (SELECT COUNT(*) FROM stock_transfer_items i WHERE i.stock_transfer_id = t.id) AS item_count',
        'stock_transfers t WHERE ' . $whereSql,
        't.id DESC',
        $dt,
        'stock_transfers t WHERE ' . $whereBaseSql
    );
    $data = [];
    $sr = $dt['start'] + 1;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $isActive = dbIsStatusActive($row['status'] ?? 1);
            $label = (string) ($row['transfer_no'] ?? '');
            $actions = _stActionMenu($id, $label, $isActive, $canEdit, $canDelete);
            if (!function_exists('crmRecordStatusToggleHtml')) {
                require_once __DIR__ . '/record_status_helper.php';
            }
            $recordStatusCell = crmRecordStatusToggleHtml($id, $isActive, [
                'can_toggle' => $canDelete,
                'activate_url' => app_url('stock_transfers/restore.php?id=' . $id),
                'deactivate_url' => app_url('stock_transfers/delete.php?id=' . $id),
            ]);
            $transferDate = (string) ($row['transfer_date'] ?? '');
            $from = (string) ($whMap[(int) ($row['from_warehouse_id'] ?? 0)] ?? '—');
            $to = (string) ($whMap[(int) ($row['to_warehouse_id'] ?? 0)] ?? '—');
            $data[] = [
                '<span class="crm-sr">' . ($sr++) . '</span>',
                '<span class="code-badge">' . htmlspecialchars($label) . '</span>',
                htmlspecialchars($transferDate !== '' ? date('d-m-Y', strtotime($transferDate)) : '—'),
                htmlspecialchars($from),
                htmlspecialchars($to),
                '<span class="crm-badge">' . htmlspecialchars((string) ($row['transfer_status'] ?? '')) . '</span>',
                $recordStatusCell,
                $actions,
            ];
        }
    }
    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}

function _stActionMenu($id, $label, $isActive, $canEdit, $canDelete)
{
    $esc = htmlspecialchars($label);
    $items = '';
    if ($isActive && $canEdit) {
        $items .= '<a href="' . htmlspecialchars(app_url('stock_transfers/edit.php?id=' . $id)) . '" class="crm-action-item"><i class="fa-solid fa-pen"></i><span>Edit</span></a>';
    }
    if ($isActive && $canDelete) {
        $items .= '<a href="' . htmlspecialchars(app_url('stock_transfers/delete.php?id=' . $id)) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . $esc . '"><i class="fa-solid fa-trash"></i><span>Delete</span></a>';
    }
    if ($items === '') {
        return '<span class="crm-cell-empty">—</span>';
    }
    return '<div class="crm-action-menu"><button type="button" class="crm-action-dots" aria-expanded="false"><i class="fa-solid fa-ellipsis-vertical"></i></button><div class="crm-action-dropdown" role="menu" hidden>' . $items . '</div></div>';
}