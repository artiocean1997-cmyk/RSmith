<?php
/**
 * Customer visit helper
 */

function ensureVisitTables($conn = null)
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

function generateVisitNo($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensureVisitTables($conn);
    if (!function_exists('getVisitNoPrefix')) {
        require_once __DIR__ . '/settings.php';
    }
    $code = getVisitNoPrefix();
    $year = date('Y');
    $prefix = $code . '-' . $year . '-';
    $likeEsc = $conn->real_escape_string($prefix . '%');
    $res = $conn->query(
        "SELECT visit_no FROM visits WHERE visit_no LIKE '{$likeEsc}' ORDER BY id DESC LIMIT 1"
    );
    $last = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    $next = 1;
    if ($last && preg_match('/(\d+)$/', (string) ($last['visit_no'] ?? ''), $m)) {
        $next = ((int) $m[1]) + 1;
    }
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

function getVisitRow($id)
{
    $conn = getDBConnection();
    ensureVisitTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM visits WHERE id = ' . $id . ' LIMIT 1');
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

function getVisitCustomerOptions()
{
    if (!function_exists('getQuotationCustomerOptions')) {
        require_once __DIR__ . '/quotation_helper.php';
    }
    return getQuotationCustomerOptions();
}

function getVisitUserOptions()
{
    if (!function_exists('getInquiryUserOptions')) {
        require_once __DIR__ . '/inquiry_helper.php';
    }
    return getInquiryUserOptions();
}

function canAccessVisitRecord(array $row)
{
    if (!function_exists('canAccessTeamOwnedRecord')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return canAccessTeamOwnedRecord($row, 'visits', ['created_by']);
}

function saveVisit(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensureVisitTables($conn);
    if (!function_exists('isVisitNoAuto')) {
        require_once __DIR__ . '/settings.php';
    }
    $id = (int) $id;
    $userId = (int) ($userId > 0 ? $userId : auditUserId());
    $no = trim((string) ($data['visit_no'] ?? ''));
    $date = trim((string) ($data['visit_date'] ?? date('Y-m-d')));
    $customerId = (int) ($data['customer_id'] ?? 0);
    $customerName = trim((string) ($data['customer_name'] ?? ''));
    $purpose = trim((string) ($data['purpose'] ?? ''));
    $notes = trim((string) ($data['notes'] ?? ''));
    $visitedBy = (int) ($data['visited_by'] ?? 0);
    if ($visitedBy <= 0) {
        $visitedBy = $userId;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = date('Y-m-d');
    }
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
    if ($id <= 0 && (isVisitNoAuto() || $no === '')) {
        $no = generateVisitNo($conn);
    }
    if ($no === '') {
        return ['ok' => false, 'error' => 'Visit No is required.', 'id' => $id];
    }
    $dup = $conn->query(
        "SELECT id FROM visits WHERE visit_no = '" . $conn->real_escape_string($no) . "'"
        . ($id > 0 ? ' AND id <> ' . $id : '') . ' LIMIT 1'
    );
    if ($dup && $dup->fetch_assoc()) {
        return ['ok' => false, 'error' => 'Visit No already exists.', 'id' => $id];
    }
    if ($id > 0) {
        $ok = $conn->query(
            "UPDATE visits SET
                visit_no = '" . $conn->real_escape_string($no) . "',
                visit_date = '" . $conn->real_escape_string($date) . "',
                customer_id = " . $customerId . ",
                customer_name = '" . $conn->real_escape_string($customerName) . "',
                purpose = '" . $conn->real_escape_string($purpose) . "',
                notes = '" . $conn->real_escape_string($notes) . "',
                visited_by = " . $visitedBy . ",
                updated_by = " . $userId . "
             WHERE id = " . $id
        );
    } else {
        $ok = $conn->query(
            "INSERT INTO visits
             (visit_no, visit_date, customer_id, customer_name, purpose, notes, visited_by, status, created_by, updated_by)
             VALUES (
                '" . $conn->real_escape_string($no) . "',
                '" . $conn->real_escape_string($date) . "',
                " . $customerId . ",
                '" . $conn->real_escape_string($customerName) . "',
                '" . $conn->real_escape_string($purpose) . "',
                '" . $conn->real_escape_string($notes) . "',
                " . $visitedBy . ",
                'active', " . $userId . ", " . $userId . "
             )"
        );
        $id = (int) $conn->insert_id;
    }
    if (!$ok) {
        return ['ok' => false, 'error' => 'Save failed.', 'id' => $id];
    }
    return ['ok' => true, 'id' => $id, 'visit_no' => $no];
}

function softDeleteVisit($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE visits SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy
        . " WHERE id = " . $id . " AND status = 'active'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function restoreVisit($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE visits SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy
        . " WHERE id = " . $id . " AND status = 'inactive'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function visitAjaxListJson()
{
    $conn = getDBConnection();
    ensureVisitTables($conn);
    $dt = crmDtParams(100);
    $q = $dt['search'];
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');
    $canDelete = canAccess('visits', 'delete');
    $canEdit = canAccess('visits', 'edit');
    if (!$canDelete && $recordStatus !== 'active') {
        $recordStatus = 'active';
    }
    $userOpts = getVisitUserOptions();
    $where = [];
    if ($recordStatus === 'active') {
        $where[] = "v.status = 'active'";
    } elseif ($recordStatus === 'inactive') {
        $where[] = "v.status = 'inactive'";
    }
    if (!isAdmin()) {
        if (!canAccess('visits', 'all_data')) {
            if (canAccess('visits', 'personal_data')) {
                if (!function_exists('teamScopeSql')) {
                    require_once __DIR__ . '/permission_helper.php';
                }
                $where[] = teamScopeSql('v.created_by');
            } else {
                $where[] = '1=0';
            }
        }
    }
    $whereBase = $where;
    if ($q !== '') {
        $like = $conn->real_escape_string('%' . $q . '%');
        $where[] = "(v.visit_no LIKE '{$like}' OR v.customer_name LIKE '{$like}' OR v.purpose LIKE '{$like}')";
    }
    if ($where === []) {
        $where[] = '1=1';
    }
    $whereSql = implode(' AND ', $where);
    $whereBaseSql = implode(' AND ', $whereBase !== [] ? $whereBase : ['1=1']);
    [$recordsTotal, $recordsFiltered, $res] = crmDtQuery(
        $conn,
        'v.*',
        'visits v WHERE ' . $whereSql,
        'v.id DESC',
        $dt,
        'visits v WHERE ' . $whereBaseSql
    );
    $data = [];
    $sr = $dt['start'] + 1;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $isActive = dbIsStatusActive($row['status'] ?? 1);
            $label = (string) ($row['visit_no'] ?? ('#' . $id));
            $actions = _visitActionMenu($id, $label, $isActive, $canEdit, $canDelete);
            if (!function_exists('crmRecordStatusToggleHtml')) {
                require_once __DIR__ . '/record_status_helper.php';
            }
            $recordStatusCell = crmRecordStatusToggleHtml($id, $isActive, [
                'can_toggle' => $canDelete,
                'activate_url' => app_url('visits/restore.php?id=' . $id),
                'deactivate_url' => app_url('visits/delete.php?id=' . $id),
            ]);
            $vDate = (string) ($row['visit_date'] ?? '');
            $vb = (int) ($row['visited_by'] ?? 0);
            $vbLabel = $userOpts[$vb] ?? '—';
            $data[] = [
                '<span class="crm-sr">' . ($sr++) . '</span>',
                '<span class="code-badge">' . htmlspecialchars($label) . '</span>',
                htmlspecialchars($vDate !== '' ? date('d-m-Y', strtotime($vDate)) : '—'),
                htmlspecialchars((string) ($row['customer_name'] ?? '')),
                htmlspecialchars((string) ($row['purpose'] ?? '')),
                htmlspecialchars($vbLabel),
                $recordStatusCell,
                $actions,
            ];
        }
    }
    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}

function _visitActionMenu($id, $label, $isActive, $canEdit, $canDelete)
{
    $esc = htmlspecialchars($label);
    $items = '';
    if ($isActive && $canEdit) {
        $items .= '<a href="' . htmlspecialchars(app_url('visits/edit.php?id=' . $id)) . '" class="crm-action-item"><i class="fa-solid fa-pen"></i><span>Edit</span></a>';
    }
    if ($isActive && $canDelete) {
        $items .= '<a href="' . htmlspecialchars(app_url('visits/delete.php?id=' . $id)) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . $esc . '"><i class="fa-solid fa-trash"></i><span>Delete</span></a>';
    }
    if ($items === '') {
        return '<span class="crm-cell-empty">—</span>';
    }
    return '<div class="crm-action-menu"><button type="button" class="crm-action-dots" aria-expanded="false"><i class="fa-solid fa-ellipsis-vertical"></i></button><div class="crm-action-dropdown" role="menu" hidden>' . $items . '</div></div>';
}