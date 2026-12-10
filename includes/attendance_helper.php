<?php
/**
 * Attendance helper — maps team person to users.id
 */

function ensureAttendanceTables($conn = null)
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

function getAttendanceStatusOptions()
{
    return [
        'Present' => 'Present',
        'Absent'  => 'Absent',
        'Half'    => 'Half Day',
        'Leave'   => 'Leave',
    ];
}

function getAttendanceUserOptions()
{
    if (!function_exists('getInquiryUserOptions')) {
        require_once __DIR__ . '/inquiry_helper.php';
    }
    return getInquiryUserOptions();
}

function getAttendanceRow($id)
{
    $conn = getDBConnection();
    ensureAttendanceTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM attendance WHERE id = ' . $id . ' LIMIT 1');
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

function canAccessAttendanceRecord(array $row)
{
    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (isAdmin()) {
        return true;
    }
    if (function_exists('canAccess') && canAccess('attendance', 'all_data')) {
        return true;
    }
    if (function_exists('canAccess') && !canAccess('attendance', 'personal_data')) {
        return false;
    }
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    return $uid > 0 && (int) ($row['user_id'] ?? 0) === $uid;
}

function canEditAttendanceForUser($targetUserId)
{
    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (isAdmin() || (function_exists('canAccess') && canAccess('attendance', 'all_data'))) {
        return true;
    }
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    return $uid > 0 && (int) $targetUserId === $uid;
}

function normalizeAttendanceStatus($value)
{
    $v = trim((string) $value);
    $opts = getAttendanceStatusOptions();
    return isset($opts[$v]) ? $v : 'Present';
}

function saveAttendance(array $data, $id = 0, $userId = 0)
{
    $conn = getDBConnection();
    ensureAttendanceTables($conn);
    $id = (int) $id;
    $userId = (int) ($userId > 0 ? $userId : auditUserId());
    $employeeId = (int) ($data['user_id'] ?? 0);
    if ($employeeId <= 0) {
        $employeeId = $userId;
    }
    if (!canEditAttendanceForUser($employeeId)) {
        return ['ok' => false, 'error' => 'Not allowed for this employee.'];
    }
    $date = normalizeDatePost($data['attendance_date'] ?? '');
    if ($date === '') {
        return ['ok' => false, 'error' => 'Please select a valid attendance date.'];
    }
    $statusVal = normalizeAttendanceStatus($data['attendance_status'] ?? 'Present');
    $checkIn = trim((string) ($data['check_in'] ?? ''));
    $checkOut = trim((string) ($data['check_out'] ?? ''));
    $remarks = trim((string) ($data['remarks'] ?? ''));
    if ($checkIn === '') {
        $checkIn = null;
    }
    if ($checkOut === '') {
        $checkOut = null;
    }

    $escDate = $conn->real_escape_string($date);
    $dup = $conn->query(
        "SELECT id, status FROM attendance WHERE user_id = " . (int) $employeeId
        . " AND attendance_date = '" . $escDate . "' AND id <> " . (int) $id . " LIMIT 1"
    );
    if ($dup && ($dupRow = $dup->fetch_assoc())) {
        $dateLabel = date('d-m-Y', strtotime($date));
        $empLabel = '';
        $userOpts = getAttendanceUserOptions();
        if (!empty($userOpts[$employeeId])) {
            $empLabel = (string) $userOpts[$employeeId];
        }
        $who = $empLabel !== '' ? $empLabel : 'this employee';
        if (!dbIsStatusActive($dupRow['status'] ?? 0)) {
            return [
                'ok' => false,
                'error' => 'Attendance for ' . $who . ' on ' . $dateLabel
                    . ' already exists (Inactive). Restore that entry instead of adding again.',
            ];
        }
        return [
            'ok' => false,
            'error' => 'Attendance for ' . $who . ' on ' . $dateLabel
                . ' is already marked. Only 1 entry allowed per employee per date.',
        ];
    }

    $escStatus = $conn->real_escape_string($statusVal);
    $escRemarks = $conn->real_escape_string($remarks);
    $ciSql = $checkIn === null ? 'NULL' : "'" . $conn->real_escape_string($checkIn) . "'";
    $coSql = $checkOut === null ? 'NULL' : "'" . $conn->real_escape_string($checkOut) . "'";

    if ($id > 0) {
        $existing = getAttendanceRow($id);
        if (!$existing || !canAccessAttendanceRecord($existing)) {
            return ['ok' => false, 'error' => 'Record not found.'];
        }
        $ok = $conn->query(
            "UPDATE attendance SET
                user_id = " . (int) $employeeId . ",
                attendance_date = '" . $escDate . "',
                check_in = {$ciSql},
                check_out = {$coSql},
                attendance_status = '" . $escStatus . "',
                remarks = '" . $escRemarks . "',
                updated_by = " . (int) $userId . "
             WHERE id = " . (int) $id
        );
        if (!$ok) {
            if ((int) $conn->errno === 1062) {
                return [
                    'ok' => false,
                    'error' => 'Attendance already marked for this employee on selected date.',
                ];
            }
            return ['ok' => false, 'error' => 'Update failed.'];
        }
        return ['ok' => true, 'id' => $id];
    }

    $ok = $conn->query(
        "INSERT INTO attendance (user_id, attendance_date, check_in, check_out, attendance_status, remarks, status, created_by, updated_by)
         VALUES (" . (int) $employeeId . ", '" . $escDate . "', {$ciSql}, {$coSql}, '" . $escStatus . "', '" . $escRemarks . "', 'active', "
        . (int) $userId . ', ' . (int) $userId . ')'
    );
    if (!$ok) {
        if ((int) $conn->errno === 1062) {
            return [
                'ok' => false,
                'error' => 'Attendance already marked for this employee on selected date. Only 1 entry allowed per employee per date.',
            ];
        }
        return ['ok' => false, 'error' => 'Save failed.'];
    }
    return ['ok' => true, 'id' => (int) $conn->insert_id];
}

function softDeleteAttendance($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $deletedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE attendance SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy
        . " WHERE id = " . $id . " AND status = 'active'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function restoreAttendance($id)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE attendance SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy
        . " WHERE id = " . $id . " AND status = 'inactive'"
    );
    return $ok && (int) $conn->affected_rows > 0;
}

function attendanceStatusBadge($status)
{
    $label = htmlspecialchars((string) $status);
    $map = ['Present' => 'is-approved', 'Absent' => 'is-mine', 'Half' => 'is-pending', 'Leave' => 'is-pending'];
    $cls = $map[(string) $status] ?? 'is-pending';
    return '<span class="pa-status ' . $cls . '">' . $label . '</span>';
}

function attendanceAjaxListJson()
{
    $conn = getDBConnection();
    ensureAttendanceTables($conn);
    $q = trim((string) ($_POST['q'] ?? ''));
    $dateFrom = normalizeDatePost($_POST['date_from'] ?? '');
    $dateTo = normalizeDatePost($_POST['date_to'] ?? '');
    $fltUser = (int) ($_POST['user_id'] ?? 0);
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');
    $canDelete = canAccess('attendance', 'delete');
    $canEdit = canAccess('attendance', 'edit');
    if (!$canDelete && $recordStatus !== 'active') {
        $recordStatus = 'active';
    }
    $userOpts = getAttendanceUserOptions();
    $where = [];
    if ($recordStatus === 'active') {
        $where[] = "a.status = 'active'";
    } elseif ($recordStatus === 'inactive') {
        $where[] = "a.status = 'inactive'";
    }
    if (!isAdmin()) {
        if (!canAccess('attendance', 'all_data')) {
            if (canAccess('attendance', 'personal_data')) {
                $uid = (int) ($_SESSION['user_id'] ?? 0);
                $where[] = 'a.user_id = ' . max(0, $uid);
            } else {
                $where[] = '1=0';
            }
        }
    }
    if ($fltUser > 0) {
        $where[] = 'a.user_id = ' . (int) $fltUser;
    }
    if ($dateFrom !== '') {
        $where[] = "a.attendance_date >= '" . $conn->real_escape_string($dateFrom) . "'";
    }
    if ($dateTo !== '') {
        $where[] = "a.attendance_date <= '" . $conn->real_escape_string($dateTo) . "'";
    }
    if ($q !== '') {
        $like = $conn->real_escape_string('%' . $q . '%');
        $where[] = "(a.remarks LIKE '{$like}' OR a.attendance_status LIKE '{$like}')";
    }
    if ($where === []) {
        $where[] = '1=1';
    }
    $res = $conn->query(
        'SELECT a.* FROM attendance a WHERE ' . implode(' AND ', $where) . ' ORDER BY a.attendance_date DESC, a.id DESC LIMIT 2000'
    );
    $data = [];
    $sr = 1;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            $isActive = dbIsStatusActive($row['status'] ?? 1);
            $uid = (int) ($row['user_id'] ?? 0);
            $empLabel = $userOpts[$uid] ?? ('#' . $uid);
            $actions = _attendanceActionMenu($id, $empLabel, $isActive, $canEdit && canAccessAttendanceRecord($row), $canDelete);
            if (!function_exists('crmRecordStatusToggleHtml')) {
                require_once __DIR__ . '/record_status_helper.php';
            }
            $recordStatusCell = crmRecordStatusToggleHtml($id, $isActive, [
                'can_toggle' => $canDelete,
                'activate_url' => app_url('attendance/restore.php?id=' . $id),
                'deactivate_url' => app_url('attendance/delete.php?id=' . $id),
            ]);
            $aDate = (string) ($row['attendance_date'] ?? '');
            $data[] = [
                '<span class="crm-sr">' . ($sr++) . '</span>',
                htmlspecialchars($aDate !== '' ? date('d-m-Y', strtotime($aDate)) : '—'),
                htmlspecialchars($empLabel),
                attendanceStatusBadge((string) ($row['attendance_status'] ?? '')),
                htmlspecialchars((string) (($row['check_in'] ?? '') !== '' ? substr((string) $row['check_in'], 0, 5) : '—')),
                htmlspecialchars((string) (($row['check_out'] ?? '') !== '' ? substr((string) $row['check_out'], 0, 5) : '—')),
                htmlspecialchars((string) ($row['remarks'] ?? '')),
                $recordStatusCell,
                $actions,
            ];
        }
    }
    return ['data' => $data];
}

function _attendanceActionMenu($id, $label, $isActive, $canEdit, $canDelete)
{
    $esc = htmlspecialchars($label);
    $items = '';
    if ($isActive && $canEdit) {
        $items .= '<a href="' . htmlspecialchars(app_url('attendance/edit.php?id=' . $id)) . '" class="crm-action-item"><i class="fa-solid fa-pen"></i><span>Edit</span></a>';
    }
    if ($isActive && $canDelete) {
        $items .= '<a href="' . htmlspecialchars(app_url('attendance/delete.php?id=' . $id)) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . $esc . '"><i class="fa-solid fa-trash"></i><span>Delete</span></a>';
    }
    if ($items === '') {
        return '<span class="crm-cell-empty">—</span>';
    }
    return '<div class="crm-action-menu"><button type="button" class="crm-action-dots" aria-expanded="false"><i class="fa-solid fa-ellipsis-vertical"></i></button><div class="crm-action-dropdown" role="menu" hidden>' . $items . '</div></div>';
}