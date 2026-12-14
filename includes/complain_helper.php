<?php
/**
 * Customer complain helper
 */

function ensureComplainTables($conn = null)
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

function getComplainWorkflowStatusOptions()
{
    return ['Open', 'In Progress', 'Resolved', 'Closed'];
}

function generateComplainNo($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensureComplainTables($conn);
    if (!function_exists('getComplainNoPrefix')) {
        require_once __DIR__ . '/settings.php';
    }
    $code = getComplainNoPrefix();
    $year = date('Y');
    $prefix = $code . '-' . $year . '-';
    $likeEsc = $conn->real_escape_string($prefix . '%');
    $res = $conn->query(
        "SELECT complain_no FROM complains WHERE complain_no LIKE '{$likeEsc}' ORDER BY id DESC LIMIT 1"
    );
    $last = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    $next = 1;
    if ($last && preg_match('/(\d+)$/', (string) ($last['complain_no'] ?? ''), $m)) {
        $next = ((int) $m[1]) + 1;
    }
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

function getComplainRow($id)
{
    $conn = getDBConnection();
    ensureComplainTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM complains WHERE id = ' . $id . ' LIMIT 1');
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

function getComplainCustomerOptions()
{
    if (!function_exists('getQuotationCustomerOptions')) {
        require_once __DIR__ . '/quotation_helper.php';
    }
    return getQuotationCustomerOptions();
}

function getComplainUserOptions()
{
    if (!function_exists('getInquiryUserOptions')) {
        require_once __DIR__ . '/inquiry_helper.php';
    }
    return getInquiryUserOptions();
}

function getComplainTypeOptions()
{
    if (!function_exists('getActiveMasterRows')) {
        require_once __DIR__ . '/master_helper.php';
    }
    return getActiveMasterRows('complain_types', 'sort_order ASC, name ASC');
}

function canAccessComplainRecord(array $row)
{
    if (!function_exists('canAccessTeamOwnedRecord')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return canAccessTeamOwnedRecord($row, 'complains', ['created_by']);
}

function saveComplain(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensureComplainTables($conn);
    if (!function_exists('isComplainNoAuto')) {
        require_once __DIR__ . '/settings.php';
    }
    $id = (int) $id;
    $userId = (int) ($userId > 0 ? $userId : auditUserId());
    $no = trim((string) ($data['complain_no'] ?? ''));
    $date = trim((string) ($data['complain_date'] ?? date('Y-m-d')));
    $customerId = (int) ($data['customer_id'] ?? 0);
    $customerName = trim((string) ($data['customer_name'] ?? ''));
    $typeId = (int) ($data['complain_type_id'] ?? 0);
    $subject = trim((string) ($data['subject'] ?? ''));
    $description = trim((string) ($data['description'] ?? ''));
    $complainStatus = trim((string) ($data['complain_status'] ?? 'Open'));
    $resolutionNote = trim((string) ($data['resolution_note'] ?? ''));
    $assignedTo = (int) ($data['assigned_to'] ?? 0);
    $allowedStatus = getComplainWorkflowStatusOptions();
    if (!in_array($complainStatus, $allowedStatus, true)) {
        $complainStatus = 'Open';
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
    if ($subject === '') {
        return ['ok' => false, 'error' => 'Subject is required.', 'id' => $id];
    }
    if ($id <= 0 && (isComplainNoAuto() || $no === '')) {
        $no = generateComplainNo($conn);
    }
    if ($no === '') {
        return ['ok' => false, 'error' => 'Complain No is required.', 'id' => $id];
    }
    $dup = $conn->query(
        "SELECT id FROM complains WHERE complain_no = '" . $conn->real_escape_string($no) . "'"
        . ($id > 0 ? ' AND id <> ' . $id : '') . ' LIMIT 1'
    );
    if ($dup && $dup->fetch_assoc()) {
        return ['ok' => false, 'error' => 'Complain No already exists.', 'id' => $id];
    }
    if ($id > 0) {
        $ok = $conn->query(
            "UPDATE complains SET
                complain_no = '" . $conn->real_escape_string($no) . "',
                complain_date = '" . $conn->real_escape_string($date) . "',
                customer_id = " . $customerId . ",
                customer_name = '" . $conn->real_escape_string($customerName) . "',
                complain_type_id = " . $typeId . ",
                subject = '" . $conn->real_escape_string($subject) . "',
                description = '" . $conn->real_escape_string($description) . "',
                complain_status = '" . $conn->real_escape_string($complainStatus) . "',
                resolution_note = '" . $conn->real_escape_string($resolutionNote) . "',
                assigned_to = " . $assignedTo . ",
                updated_by = " . $userId . "
             WHERE id = " . $id
        );
    } else {
        $ok = $conn->query(
            "INSERT INTO complains
             (complain_no, complain_date, customer_id, customer_name, complain_type_id, subject, description,
              complain_status, resolution_note, assigned_to, status, created_by, updated_by)
             VALUES (
                '" . $conn->real_escape_string($no) . "',
                '" . $conn->real_escape_string($date) . "',
                " . $customerId . ",
                '" . $conn->real_escape_string($customerName) . "',
                " . $typeId . ",
                '" . $conn->real_escape_string($subject) . "',
                '" . $conn->real_escape_string($description) . "',
                '" . $conn->real_escape_string($complainStatus) . "',
                '" . $conn->real_escape_string($resolutionNote) . "',
                " . $assignedTo . ",
                'active', " . $userId . ", " . $userId . "
             )"
        );
        $id = (int) $conn->insert_id;
    }
    if (!$ok) {
        return ['ok' => false, 'error' => 'Save failed.', 'id' => $id];
    }
    return ['ok' => true, 'id' => $id, 'complain_no' => $no];
}

function softDeleteComplain($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE complains SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy
        . " WHERE id = " . $id . " AND status = 'active'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function restoreComplain($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE complains SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy
        . " WHERE id = " . $id . " AND status = 'inactive'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function complainAjaxListJson()
{
    $conn = getDBConnection();
    ensureComplainTables($conn);
    $dt = crmDtParams(100);
    $q = $dt['search'];
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');
    $canDelete = canAccess('complains', 'delete');
    $canEdit = canAccess('complains', 'edit');
    if (!$canDelete && $recordStatus !== 'active') {
        $recordStatus = 'active';
    }
    $userOpts = getComplainUserOptions();
    $typeMap = [];
    foreach (getComplainTypeOptions() as $t) {
        $typeMap[(int) ($t['id'] ?? 0)] = (string) ($t['name'] ?? '');
    }
    $where = [];
    if ($recordStatus === 'active') {
        $where[] = "c.status = 'active'";
    } elseif ($recordStatus === 'inactive') {
        $where[] = "c.status = 'inactive'";
    }
    if (!isAdmin()) {
        if (!canAccess('complains', 'all_data')) {
            if (canAccess('complains', 'personal_data')) {
                if (!function_exists('teamScopeSql')) {
                    require_once __DIR__ . '/permission_helper.php';
                }
                $where[] = teamScopeSql('c.created_by');
            } else {
                $where[] = '1=0';
            }
        }
    }
    $whereBase = $where;
    if ($q !== '') {
        $like = $conn->real_escape_string('%' . $q . '%');
        $where[] = "(c.complain_no LIKE '{$like}' OR c.customer_name LIKE '{$like}' OR c.subject LIKE '{$like}')";
    }
    if ($where === []) {
        $where[] = '1=1';
    }
    $whereSql = implode(' AND ', $where);
    $whereBaseSql = implode(' AND ', $whereBase !== [] ? $whereBase : ['1=1']);
    [$recordsTotal, $recordsFiltered, $res] = crmDtQuery(
        $conn,
        'c.*',
        'complains c WHERE ' . $whereSql,
        'c.id DESC',
        $dt,
        'complains c WHERE ' . $whereBaseSql
    );
    $data = [];
    $sr = $dt['start'] + 1;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $isActive = dbIsStatusActive($row['status'] ?? 1);
            $label = (string) ($row['complain_no'] ?? ('#' . $id));
            $actions = _complainActionMenu($id, $label, $isActive, $canEdit, $canDelete);
            if (!function_exists('crmRecordStatusToggleHtml')) {
                require_once __DIR__ . '/record_status_helper.php';
            }
            $recordStatusCell = crmRecordStatusToggleHtml($id, $isActive, [
                'can_toggle' => $canDelete,
                'activate_url' => app_url('complains/restore.php?id=' . $id),
                'deactivate_url' => app_url('complains/delete.php?id=' . $id),
            ]);
            $cDate = (string) ($row['complain_date'] ?? '');
            $tid = (int) ($row['complain_type_id'] ?? 0);
            $assign = (int) ($row['assigned_to'] ?? 0);
            $data[] = [
                '<span class="crm-sr">' . ($sr++) . '</span>',
                '<span class="code-badge">' . htmlspecialchars($label) . '</span>',
                htmlspecialchars($cDate !== '' ? date('d-m-Y', strtotime($cDate)) : '—'),
                htmlspecialchars((string) ($row['customer_name'] ?? '')),
                htmlspecialchars((string) ($typeMap[$tid] ?? '—')),
                htmlspecialchars((string) ($row['subject'] ?? '')),
                '<span class="crm-badge">' . htmlspecialchars((string) ($row['complain_status'] ?? 'Open')) . '</span>',
                htmlspecialchars($userOpts[$assign] ?? '—'),
                $recordStatusCell,
                $actions,
            ];
        }
    }
    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}

function _complainActionMenu($id, $label, $isActive, $canEdit, $canDelete)
{
    $esc = htmlspecialchars($label);
    $items = '';
    if ($isActive && $canEdit) {
        $items .= '<a href="' . htmlspecialchars(app_url('complains/edit.php?id=' . $id)) . '" class="crm-action-item"><i class="fa-solid fa-pen"></i><span>Edit</span></a>';
    }
    if ($isActive && $canDelete) {
        $items .= '<a href="' . htmlspecialchars(app_url('complains/delete.php?id=' . $id)) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . $esc . '"><i class="fa-solid fa-trash"></i><span>Delete</span></a>';
    }
    if ($items === '') {
        return '<span class="crm-cell-empty">—</span>';
    }
    return '<div class="crm-action-menu"><button type="button" class="crm-action-dots" aria-expanded="false"><i class="fa-solid fa-ellipsis-vertical"></i></button><div class="crm-action-dropdown" role="menu" hidden>' . $items . '</div></div>';
}