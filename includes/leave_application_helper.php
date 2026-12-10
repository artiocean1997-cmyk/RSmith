<?php
/**
 * Leave application helper
 */

function ensureLeaveApplicationTables($conn = null)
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

function generateLeaveNo($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    ensureLeaveApplicationTables($conn);
    if (!function_exists('getLeaveNoPrefix')) {
        require_once __DIR__ . '/settings.php';
    }
    $code = getLeaveNoPrefix();
    $year = date('Y');
    $prefix = $code . '-' . $year . '-';
    $likeEsc = $conn->real_escape_string($prefix . '%');
    $res = $conn->query(
        "SELECT leave_no FROM leave_applications WHERE leave_no LIKE '{$likeEsc}' ORDER BY id DESC LIMIT 1"
    );
    $last = ($res && ($r = $res->fetch_assoc())) ? $r : null;
    $next = 1;
    if ($last && preg_match('/(\d+)$/', (string) ($last['leave_no'] ?? ''), $m)) {
        $next = ((int) $m[1]) + 1;
    }
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

function getLeaveApplicationRow($id)
{
    $conn = getDBConnection();
    ensureLeaveApplicationTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM leave_applications WHERE id = ' . $id . ' LIMIT 1');
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

function getLeaveUserOptions()
{
    if (!function_exists('getInquiryUserOptions')) {
        require_once __DIR__ . '/inquiry_helper.php';
    }
    return getInquiryUserOptions();
}

function getLeaveTypeOptions()
{
    if (!function_exists('getMasterSelectOptions')) {
        require_once __DIR__ . '/master_helper.php';
    }
    return getMasterSelectOptions('leave_types', 'sort_order ASC, name ASC');
}

/**
 * @return list<array{id:int,name:string,days_allowed:float}>
 */
function getLeaveTypeRows()
{
    $conn = getDBConnection();
    ensureLeaveApplicationTables($conn);
    if (!function_exists('ensureMasterTables')) {
        require_once __DIR__ . '/master_helper.php';
    }
    ensureMasterTables($conn);
    $rows = [];
    $res = $conn->query(
        "SELECT id, name, days_allowed
         FROM master_leave_types
         WHERE status = 'active'
         ORDER BY sort_order ASC, name ASC"
    );
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = [
                'id' => (int) ($r['id'] ?? 0),
                'name' => (string) ($r['name'] ?? ''),
                'days_allowed' => round((float) ($r['days_allowed'] ?? 0), 2),
            ];
        }
    }
    return $rows;
}

function getLeaveTypeDaysAllowed($leaveTypeId)
{
    $leaveTypeId = (int) $leaveTypeId;
    if ($leaveTypeId <= 0) {
        return 0.0;
    }
    foreach (getLeaveTypeRows() as $row) {
        if ((int) ($row['id'] ?? 0) === $leaveTypeId) {
            return (float) ($row['days_allowed'] ?? 0);
        }
    }
    return 0.0;
}

function calcLeaveDays($fromDate, $toDate)
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $fromDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $toDate)) {
        return 0;
    }
    $start = strtotime((string) $fromDate);
    $end = strtotime((string) $toDate);
    if ($start === false || $end === false || $end < $start) {
        return 0;
    }
    return (int) floor(($end - $start) / 86400) + 1;
}

function canAccessLeaveRecord(array $row)
{
    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (isAdmin()) {
        return true;
    }
    if (function_exists('canAccess') && canAccess('leave_applications', 'all_data')) {
        return true;
    }
    if (function_exists('canAccess') && !canAccess('leave_applications', 'personal_data')) {
        return false;
    }
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    return $uid > 0 && (int) ($row['user_id'] ?? 0) === $uid;
}

function canApproveLeaveApplication(array $row)
{
    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (strtolower((string) ($row['leave_status'] ?? '')) !== 'pending' || !dbIsStatusActive($row['status'] ?? 1)) {
        return false;
    }
    if (isAdmin()) {
        return true;
    }
    $approverId = (int) ($_SESSION['user_id'] ?? 0);
    if ($approverId <= 0) {
        return false;
    }
    $applicantId = (int) ($row['user_id'] ?? 0);
    if ($applicantId <= 0) {
        return false;
    }
    $conn = getDBConnection();
    $res = $conn->query(
        'SELECT reports_to FROM users WHERE id = ' . (int) $applicantId . " AND status = 'active' LIMIT 1"
    );
    $reportsTo = ($res && ($u = $res->fetch_assoc())) ? (int) ($u['reports_to'] ?? 0) : 0;
    return $reportsTo > 0 && $reportsTo === $approverId;
}

function leaveWorkflowBadge($status)
{
    $s = strtolower(trim((string) $status));
    $cls = 'is-pending';
    if ($s === 'approved') {
        $cls = 'is-approved';
    } elseif ($s === 'rejected') {
        $cls = 'is-mine';
    }
    return '<span class="pa-status ' . $cls . '">' . htmlspecialchars((string) $status) . '</span>';
}

function saveLeaveApplication(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensureLeaveApplicationTables($conn);
    if (!function_exists('isLeaveNoAuto')) {
        require_once __DIR__ . '/settings.php';
    }
    $id = (int) $id;
    $userId = (int) ($userId > 0 ? $userId : auditUserId());
    $employeeId = (int) ($data['user_id'] ?? 0);
    if ($employeeId <= 0) {
        $employeeId = $userId;
    }
    if (!isAdmin() && !canAccess('leave_applications', 'all_data') && $employeeId !== $userId) {
        return ['ok' => false, 'error' => 'Not allowed for this employee.'];
    }
    if (!function_exists('normalizeDatePost')) {
        require_once __DIR__ . '/date_helper.php';
    }
    $no = trim((string) ($data['leave_no'] ?? ''));
    $leaveTypeId = (int) ($data['leave_type_id'] ?? 0);
    $fromDate = normalizeDatePost($data['from_date'] ?? '');
    $toDate = normalizeDatePost($data['to_date'] ?? '');
    $reason = trim((string) ($data['reason'] ?? ''));
    if ($leaveTypeId <= 0) {
        return ['ok' => false, 'error' => 'Leave type is required.'];
    }
    if ($fromDate === '' || $toDate === ''
        || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)
        || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
        return ['ok' => false, 'error' => 'Valid from / to dates are required.'];
    }
    $days = (float) calcLeaveDays($fromDate, $toDate);
    if ($days <= 0) {
        return ['ok' => false, 'error' => 'To date must be on or after from date.'];
    }
    $maxDays = getLeaveTypeDaysAllowed($leaveTypeId);
    if ($maxDays <= 0) {
        return ['ok' => false, 'error' => 'Days allowed is not configured for this leave type.'];
    }
    if ($days > $maxDays) {
        $maxLabel = (floor($maxDays) == $maxDays) ? (string) (int) $maxDays : rtrim(rtrim(number_format($maxDays, 2, '.', ''), '0'), '.');
        return [
            'ok' => false,
            'error' => 'Maximum ' . $maxLabel . ' day(s) allowed for this leave type. You selected ' . (int) $days . ' days.',
        ];
    }

    $existing = $id > 0 ? getLeaveApplicationRow($id) : null;
    if ($existing) {
        if (!canAccessLeaveRecord($existing)) {
            return ['ok' => false, 'error' => 'Record not found.'];
        }
        if (strtolower((string) ($existing['leave_status'] ?? '')) !== 'pending') {
            return ['ok' => false, 'error' => 'Only pending leave can be edited.'];
        }
        $no = (string) ($existing['leave_no'] ?? $no);
    } elseif ($no === '' && isLeaveNoAuto()) {
        $no = generateLeaveNo($conn);
    }
    if ($no === '') {
        return ['ok' => false, 'error' => 'Leave number is required.'];
    }

    $escNo = $conn->real_escape_string($no);
    $dup = $conn->query("SELECT id FROM leave_applications WHERE leave_no = '{$escNo}' AND id <> " . (int) $id . ' LIMIT 1');
    if ($dup && $dup->num_rows > 0) {
        return ['ok' => false, 'error' => 'Leave number already exists.'];
    }

    $escFrom = $conn->real_escape_string($fromDate);
    $escTo = $conn->real_escape_string($toDate);
    $escReason = $conn->real_escape_string($reason);

    if ($id > 0) {
        $ok = $conn->query(
            "UPDATE leave_applications SET
                user_id = " . (int) $employeeId . ',
                leave_type_id = ' . (int) $leaveTypeId . ",
                from_date = '" . $escFrom . "',
                to_date = '" . $escTo . "',
                days = " . (float) $days . ",
                reason = '" . $escReason . "',
                updated_by = " . (int) $userId . '
             WHERE id = ' . (int) $id
        );
        return $ok ? ['ok' => true, 'id' => $id, 'leave_no' => $no] : ['ok' => false, 'error' => 'Update failed.'];
    }

    $ok = $conn->query(
        "INSERT INTO leave_applications (leave_no, user_id, leave_type_id, from_date, to_date, days, reason, leave_status, status, created_by, updated_by)
         VALUES ('" . $escNo . "', " . (int) $employeeId . ', ' . (int) $leaveTypeId . ", '" . $escFrom . "', '" . $escTo . "', "
        . (float) $days . ", '" . $escReason . "', 'Pending', 'active', " . (int) $userId . ', ' . (int) $userId . ')'
    );
    if (!$ok) {
        return ['ok' => false, 'error' => 'Save failed.'];
    }
    return ['ok' => true, 'id' => (int) $conn->insert_id, 'leave_no' => $no];
}

function setLeaveWorkflowStatus($id, $newStatus, $rejectReason = '')
{
    $conn = getDBConnection();
    $row = getLeaveApplicationRow($id);
    if (!$row || !canApproveLeaveApplication($row)) {
        return false;
    }
    $newStatus = ucfirst(strtolower(trim((string) $newStatus)));
    if (!in_array($newStatus, ['Approved', 'Rejected'], true)) {
        return false;
    }
    $by = (int) auditUserId();
    $escReason = $conn->real_escape_string(trim((string) $rejectReason));
    $reasonSql = $newStatus === 'Rejected' ? ", reject_reason = '" . $escReason . "'" : ', reject_reason = NULL';
    $ok = $conn->query(
        "UPDATE leave_applications SET leave_status = '" . $conn->real_escape_string($newStatus) . "',
            approved_by = " . $by . ', approved_at = NOW()' . $reasonSql . ', updated_by = ' . $by
        . ' WHERE id = ' . (int) $id . " AND leave_status = 'Pending'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function softDeleteLeaveApplication($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE leave_applications SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy
        . " WHERE id = " . $id . " AND status = 'active'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function restoreLeaveApplication($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE leave_applications SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy
        . " WHERE id = " . $id . " AND status = 'inactive'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function leaveApplicationAjaxListJson()
{
    $conn = getDBConnection();
    ensureLeaveApplicationTables($conn);
    $q = trim((string) ($_POST['q'] ?? ''));
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');
    $canDelete = canAccess('leave_applications', 'delete');
    $canEdit = canAccess('leave_applications', 'edit');
    if (!$canDelete && $recordStatus !== 'active') {
        $recordStatus = 'active';
    }
    $userOpts = getLeaveUserOptions();
    $typeMap = getLeaveTypeOptions();
    $where = [];
    if ($recordStatus === 'active') {
        $where[] = "l.status = 'active'";
    } elseif ($recordStatus === 'inactive') {
        $where[] = "l.status = 'inactive'";
    }
    if (!isAdmin()) {
        if (!canAccess('leave_applications', 'all_data')) {
            if (canAccess('leave_applications', 'personal_data')) {
                $uid = (int) ($_SESSION['user_id'] ?? 0);
                $where[] = 'l.user_id = ' . max(0, $uid);
            } else {
                $approverId = (int) ($_SESSION['user_id'] ?? 0);
                if ($approverId > 0) {
                    $where[] = 'l.user_id IN (SELECT id FROM users WHERE reports_to = ' . $approverId . " AND status = 'active')";
                } else {
                    $where[] = '1=0';
                }
            }
        }
    }
    if ($q !== '') {
        $like = $conn->real_escape_string('%' . $q . '%');
        $where[] = "(l.leave_no LIKE '{$like}' OR l.reason LIKE '{$like}')";
    }
    if ($where === []) {
        $where[] = '1=1';
    }
    $res = $conn->query(
        'SELECT l.* FROM leave_applications l WHERE ' . implode(' AND ', $where) . ' ORDER BY l.id DESC LIMIT 1000'
    );
    $data = [];
    $sr = 1;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $isActive = dbIsStatusActive($row['status'] ?? 1);
            $label = (string) ($row['leave_no'] ?? ('#' . $id));
            $canRowEdit = $canEdit && canAccessLeaveRecord($row) && strtolower((string) ($row['leave_status'] ?? '')) === 'pending';
            $actions = _leaveActionMenu($id, $label, $row, $isActive, $canRowEdit, $canDelete);
            if (!function_exists('crmRecordStatusToggleHtml')) {
                require_once __DIR__ . '/record_status_helper.php';
            }
            $recordStatusCell = crmRecordStatusToggleHtml($id, $isActive, [
                'can_toggle' => $canDelete,
                'activate_url' => app_url('leave_applications/restore.php?id=' . $id),
                'deactivate_url' => app_url('leave_applications/delete.php?id=' . $id),
            ]);
            $uid = (int) ($row['user_id'] ?? 0);
            $from = (string) ($row['from_date'] ?? '');
            $to = (string) ($row['to_date'] ?? '');
            $data[] = [
                '<span class="crm-sr">' . ($sr++) . '</span>',
                '<span class="code-badge">' . htmlspecialchars($label) . '</span>',
                htmlspecialchars($userOpts[$uid] ?? '—'),
                htmlspecialchars($typeMap[(int) ($row['leave_type_id'] ?? 0)] ?? '—'),
                htmlspecialchars($from !== '' ? date('d-m-Y', strtotime($from)) : '—')
                    . ' – ' . htmlspecialchars($to !== '' ? date('d-m-Y', strtotime($to)) : '—'),
                htmlspecialchars((string) ($row['days'] ?? '')),
                leaveWorkflowBadge((string) ($row['leave_status'] ?? '')),
                $recordStatusCell,
                $actions,
            ];
        }
    }
    return ['data' => $data];
}

function _leaveActionMenu($id, $label, array $row, $isActive, $canEdit, $canDelete)
{
    $esc = htmlspecialchars($label);
    $items = '';
    if ($isActive && $canEdit) {
        $items .= '<a href="' . htmlspecialchars(app_url('leave_applications/edit.php?id=' . $id)) . '" class="crm-action-item"><i class="fa-solid fa-pen"></i><span>Edit</span></a>';
    }
    if ($isActive && canApproveLeaveApplication($row)) {
        $items .= '<a href="' . htmlspecialchars(app_url('leave_applications/approve.php?id=' . $id)) . '" class="crm-action-item btn-leave-approve" data-ajax="1"><i class="fa-solid fa-check"></i><span>Approve</span></a>';
        $items .= '<a href="' . htmlspecialchars(app_url('leave_applications/reject.php?id=' . $id)) . '" class="crm-action-item is-danger btn-leave-reject" data-ajax="1"><i class="fa-solid fa-xmark"></i><span>Reject</span></a>';
    }
    if ($isActive && $canDelete) {
        $items .= '<a href="' . htmlspecialchars(app_url('leave_applications/delete.php?id=' . $id)) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . $esc . '"><i class="fa-solid fa-trash"></i><span>Delete</span></a>';
    }
    if ($items === '') {
        return '<span class="crm-cell-empty">—</span>';
    }
    return '<div class="crm-action-menu"><button type="button" class="crm-action-dots" aria-expanded="false"><i class="fa-solid fa-ellipsis-vertical"></i></button><div class="crm-action-dropdown" role="menu" hidden>' . $items . '</div></div>';
}