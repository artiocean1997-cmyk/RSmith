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
    if (!function_exists('canAccessTeamOwnedRecord')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return canAccessTeamOwnedRecord($row, 'attendance', ['user_id']);
}

function canEditAttendanceForUser($targetUserId)
{
    if (!function_exists('isAdmin')) {
        require_once __DIR__ . '/auth.php';
    }
    if (isAdmin() || (function_exists('canAccess') && canAccess('attendance', 'all_data'))) {
        return true;
    }
    if (!function_exists('isUserInTeamScope')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return isUserInTeamScope((int) $targetUserId);
}

function normalizeAttendanceStatus($value)
{
    $v = trim((string) $value);
    $opts = getAttendanceStatusOptions();
    return isset($opts[$v]) ? $v : 'Present';
}

/**
 * Normalize HH:MM / HH:MM:SS to seconds since midnight, or null if empty/invalid.
 */
function attendanceTimeToSeconds($value)
{
    $value = trim((string) $value);
    if ($value === '') {
        return null;
    }
    if (!preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $value, $m)) {
        return null;
    }
    $h = (int) $m[1];
    $min = (int) $m[2];
    $s = isset($m[3]) ? (int) $m[3] : 0;
    if ($h > 23 || $min > 59 || $s > 59) {
        return null;
    }
    return ($h * 3600) + ($min * 60) + $s;
}

/**
 * User's max_working_start_time (HH:MM:SS), default 21:00:00.
 */
function getUserMaxWorkingStartTime($userId)
{
    $userId = (int) $userId;
    if ($userId <= 0) {
        return '21:00:00';
    }
    $conn = getDBConnection();
    if (!function_exists('dbTableColumns')) {
        require_once __DIR__ . '/dbsync.php';
    }
    if (!in_array('max_working_start_time', dbTableColumns($conn, 'users'), true)) {
        return '21:00:00';
    }
    $res = $conn->query(
        'SELECT max_working_start_time FROM users WHERE id = ' . $userId . ' LIMIT 1'
    );
    $raw = ($res && ($row = $res->fetch_assoc())) ? (string) ($row['max_working_start_time'] ?? '') : '';
    if (!function_exists('normalizeStaffWorkingTime')) {
        require_once __DIR__ . '/permission_helper.php';
    }
    return normalizeStaffWorkingTime($raw, '21:00:00');
}

/**
 * Distance in meters between two lat/lng points (Haversine).
 */
function attendanceGeoDistanceMeters($lat1, $lng1, $lat2, $lng2)
{
    $lat1 = (float) $lat1;
    $lng1 = (float) $lng1;
    $lat2 = (float) $lat2;
    $lng2 = (float) $lng2;
    $earth = 6371000.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) * sin($dLat / 2)
        + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
        * sin($dLng / 2) * sin($dLng / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return $earth * $c;
}

/**
 * Load active branch row for user (via users.branch_id).
 * @return array|null
 */
function getUserBranchForPunch($userId)
{
    $userId = (int) $userId;
    if ($userId <= 0) {
        return null;
    }
    $conn = getDBConnection();
    if (!function_exists('dbTableColumns')) {
        require_once __DIR__ . '/dbsync.php';
    }
    $userCols = dbTableColumns($conn, 'users');
    if (!in_array('branch_id', $userCols, true) || !dbTableExists($conn, 'master_branches')) {
        return null;
    }
    $res = $conn->query(
        'SELECT b.id, b.name, b.latitude, b.longitude, b.radiance
         FROM users u
         INNER JOIN master_branches b ON b.id = u.branch_id AND b.status = \'active\'
         WHERE u.id = ' . $userId . ' AND u.branch_id > 0
         LIMIT 1'
    );
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

/**
 * Resolve employee location for punch: request lat/lng first, else users.last_*.
 * @return array{lat:float,lng:float}|null
 */
function resolveEmployeePunchLocation($userId, $requestLat = '', $requestLng = '')
{
    $lat = trim((string) $requestLat);
    $lng = trim((string) $requestLng);
    if ($lat !== '' && $lng !== '' && is_numeric($lat) && is_numeric($lng)) {
        return ['lat' => (float) $lat, 'lng' => (float) $lng];
    }
    $userId = (int) $userId;
    if ($userId <= 0) {
        return null;
    }
    $conn = getDBConnection();
    if (!function_exists('dbTableColumns')) {
        require_once __DIR__ . '/dbsync.php';
    }
    $cols = dbTableColumns($conn, 'users');
    if (!in_array('last_latitude', $cols, true) || !in_array('last_longitude', $cols, true)) {
        return null;
    }
    $res = $conn->query(
        'SELECT last_latitude, last_longitude FROM users WHERE id = ' . $userId . ' LIMIT 1'
    );
    if (!$res || !($row = $res->fetch_assoc())) {
        return null;
    }
    $lat = trim((string) ($row['last_latitude'] ?? ''));
    $lng = trim((string) ($row['last_longitude'] ?? ''));
    if ($lat === '' || $lng === '' || !is_numeric($lat) || !is_numeric($lng)) {
        return null;
    }
    return ['lat' => (float) $lat, 'lng' => (float) $lng];
}

/**
 * Whether punch-in must enforce branch radiance for this user.
 * Driven by users.apply_geofence checkbox (optional; default off = punch anywhere).
 */
function attendanceUserRequiresGeofence($userId)
{
    $userId = (int) $userId;
    if ($userId <= 0) {
        return false;
    }
    $conn = getDBConnection();
    if (!function_exists('dbTableColumns')) {
        require_once __DIR__ . '/dbsync.php';
    }
    if (!in_array('apply_geofence', dbTableColumns($conn, 'users'), true)) {
        return false;
    }
    $res = $conn->query(
        'SELECT apply_geofence FROM users WHERE id = ' . $userId . ' LIMIT 1'
    );
    if (!$res || !($row = $res->fetch_assoc())) {
        return false;
    }
    return (int) ($row['apply_geofence'] ?? 0) === 1;
}

/**
 * Punch-in allowed only inside assigned branch radiance (meters).
 * Only when users.apply_geofence is checked; otherwise punch from anywhere.
 * @return array{ok:bool,error?:string,distance?:float,radiance?:float,branch?:string,skipped?:bool}
 */
function validateAttendancePunchInGeofence($userId, $requestLat = '', $requestLng = '')
{
    $userId = (int) $userId;
    if (!attendanceUserRequiresGeofence($userId)) {
        return ['ok' => true, 'skipped' => true];
    }
    $branch = getUserBranchForPunch($userId);
    if (!$branch) {
        return ['ok' => false, 'error' => 'Branch is not assigned. Contact admin.'];
    }
    $bLat = (float) ($branch['latitude'] ?? 0);
    $bLng = (float) ($branch['longitude'] ?? 0);
    $radiance = (float) ($branch['radiance'] ?? 0);
    $branchName = trim((string) ($branch['name'] ?? 'Branch'));
    if ($radiance <= 0) {
        return ['ok' => false, 'error' => 'Branch radiance is not configured. Contact admin.'];
    }
    $loc = resolveEmployeePunchLocation($userId, $requestLat, $requestLng);
    if (!$loc) {
        return ['ok' => false, 'error' => 'Location required for punch-in. Enable GPS and try again.'];
    }
    $distance = attendanceGeoDistanceMeters($loc['lat'], $loc['lng'], $bLat, $bLng);
    if ($distance > $radiance) {
        return [
            'ok' => false,
            'error' => 'You are outside ' . $branchName . ' area. Punch-in allowed within '
                . rtrim(rtrim(number_format($radiance, 2, '.', ''), '0'), '.') . ' m.',
            'distance' => round($distance, 2),
            'radiance' => $radiance,
            'branch' => $branchName,
        ];
    }
    return [
        'ok' => true,
        'distance' => round($distance, 2),
        'radiance' => $radiance,
        'branch' => $branchName,
    ];
}

/**
 * Block check-in after the employee's max working start time.
 * @return array{ok:bool,error?:string,max?:string}
 */
function validateAttendanceCheckInTime($employeeId, $checkIn)
{
    $checkIn = trim((string) $checkIn);
    if ($checkIn === '') {
        return ['ok' => true];
    }
    $checkSec = attendanceTimeToSeconds($checkIn);
    if ($checkSec === null) {
        return ['ok' => false, 'error' => 'Enter a valid check-in time.'];
    }
    $maxTime = getUserMaxWorkingStartTime((int) $employeeId);
    $maxSec = attendanceTimeToSeconds($maxTime);
    if ($maxSec === null) {
        return ['ok' => true];
    }
    if ($checkSec > $maxSec) {
        $label = substr($maxTime, 0, 5);
        return [
            'ok' => false,
            'error' => 'Check-in is not allowed after max working start time (' . $label . ').',
            'max' => $maxTime,
        ];
    }
    return ['ok' => true, 'max' => $maxTime];
}

/**
 * Duration between check-in and check-out as H:i:s (empty if either missing / invalid).
 * If checkout is earlier than checkin, treats as next-day (overnight shift).
 */
function attendanceWorkingTimeDiff($checkIn, $checkOut)
{
    $checkIn = trim((string) $checkIn);
    $checkOut = trim((string) $checkOut);
    if ($checkIn === '' || $checkOut === '') {
        return '';
    }
    if (!preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $checkIn, $inM)) {
        return '';
    }
    if (!preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $checkOut, $outM)) {
        return '';
    }
    $inSec = ((int) $inM[1] * 3600) + ((int) $inM[2] * 60) + (int) ($inM[3] ?? 0);
    $outSec = ((int) $outM[1] * 3600) + ((int) $outM[2] * 60) + (int) ($outM[3] ?? 0);
    if ($outSec < $inSec) {
        $outSec += 86400;
    }
    $diff = $outSec - $inSec;
    if ($diff < 0) {
        return '';
    }
    $h = (int) floor($diff / 3600);
    $m = (int) floor(($diff % 3600) / 60);
    $s = (int) ($diff % 60);
    return sprintf('%02d:%02d:%02d', $h, $m, $s);
}

/** Sum multiple H:i:s durations into one H:i:s string (empty if none). */
function attendanceSumWorkingTimes(array $times)
{
    $total = 0;
    foreach ($times as $t) {
        $t = trim((string) $t);
        if ($t === '' || !preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $t, $m)) {
            continue;
        }
        $total += ((int) $m[1] * 3600) + ((int) $m[2] * 60) + (int) ($m[3] ?? 0);
    }
    if ($total <= 0) {
        return '';
    }
    $h = (int) floor($total / 3600);
    $m = (int) floor(($total % 3600) / 60);
    $s = (int) ($total % 60);
    return sprintf('%02d:%02d:%02d', $h, $m, $s);
}

function getAttendancePunchRow($id)
{
    $conn = getDBConnection();
    ensureAttendanceTables($conn);
    $id = (int) $id;
    if ($id <= 0) {
        return null;
    }
    $res = $conn->query('SELECT * FROM attendance_punches WHERE id = ' . $id . ' LIMIT 1');
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

/**
 * Open (punched in, not out) session for user on a date, or null.
 */
function getActiveAttendancePunch($userId, $date = '')
{
    $conn = getDBConnection();
    ensureAttendanceTables($conn);
    $userId = (int) $userId;
    $date = trim((string) $date);
    if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = date('Y-m-d');
    }
    $res = $conn->query(
        "SELECT * FROM attendance_punches
         WHERE user_id = {$userId}
           AND attendance_date = '" . $conn->real_escape_string($date) . "'
           AND status = 'active'
           AND check_in IS NOT NULL AND check_in <> ''
           AND (check_out IS NULL OR check_out = '')
         ORDER BY id DESC
         LIMIT 1"
    );
    return ($res && ($row = $res->fetch_assoc())) ? $row : null;
}

/**
 * Ensure day-level attendance row exists; returns attendance id.
 * Reuses inactive (soft-deleted) row for same user+date — unique key blocks a second insert.
 */
function attendanceEnsureDayRow($userId, $date, $actorId = 0, $remarks = '')
{
    $conn = getDBConnection();
    ensureAttendanceTables($conn);
    $userId = (int) $userId;
    $actorId = (int) ($actorId > 0 ? $actorId : $userId);
    $date = trim((string) $date);
    if ($userId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return 0;
    }
    $escDate = $conn->real_escape_string($date);
    $res = $conn->query(
        "SELECT id, status FROM attendance
         WHERE user_id = {$userId}
           AND attendance_date = '{$escDate}'
         ORDER BY CASE WHEN status = 'active' THEN 0 ELSE 1 END, id DESC
         LIMIT 1"
    );
    if ($res && ($row = $res->fetch_assoc())) {
        $id = (int) ($row['id'] ?? 0);
        if ($id <= 0) {
            return 0;
        }
        if (!dbIsStatusActive($row['status'] ?? '')) {
            $conn->query(
                "UPDATE attendance SET
                    status = 'active',
                    deleted_at = NULL,
                    deleted_by = 0,
                    attendance_status = 'Present',
                    updated_by = {$actorId}
                 WHERE id = {$id}"
            );
            // Soft-deleted punches for this day stay inactive; new punch creates a fresh session
        }
        return $id;
    }
    $escRemarks = $conn->real_escape_string(trim((string) $remarks));
    $ok = $conn->query(
        "INSERT INTO attendance
         (user_id, attendance_date, check_in, check_out, working_time, attendance_status, remarks, status, created_by, updated_by)
         VALUES (
            {$userId}, '{$escDate}',
            NULL, NULL, NULL, 'Present',
            " . ($escRemarks !== '' ? ("'" . $escRemarks . "'") : 'NULL') . ",
            'active', {$actorId}, {$actorId}
         )"
    );
    if (!$ok) {
        // Race / unique key — any row for user+date
        $res2 = $conn->query(
            "SELECT id, status FROM attendance
             WHERE user_id = {$userId}
               AND attendance_date = '{$escDate}'
             LIMIT 1"
        );
        if ($res2 && ($row2 = $res2->fetch_assoc())) {
            $id = (int) ($row2['id'] ?? 0);
            if ($id > 0 && !dbIsStatusActive($row2['status'] ?? '')) {
                $conn->query(
                    "UPDATE attendance SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = {$actorId}
                     WHERE id = {$id}"
                );
            }
            return $id;
        }
        return 0;
    }
    return (int) $conn->insert_id;
}

/**
 * Refresh day attendance summary from all active punch sessions.
 * - Open session: attendance check_in* mirrors latest open punch-in (2nd+ punch-in updates day row).
 * - All closed: check_in = first of day, check_out = last of day, working_time = sum of sessions.
 */
function attendanceSyncDayFromPunches($attendanceId)
{
    $conn = getDBConnection();
    ensureAttendanceTables($conn);
    $attendanceId = (int) $attendanceId;
    if ($attendanceId <= 0) {
        return;
    }
    $day = getAttendanceRow($attendanceId);
    if (!$day) {
        return;
    }
    $res = $conn->query(
        "SELECT * FROM attendance_punches
         WHERE attendance_id = {$attendanceId} AND status = 'active'
         ORDER BY id ASC"
    );
    $firstIn = null;
    $lastOut = null;
    $openIn = null;
    $workTimes = [];
    $firstInGeo = ['lat' => '', 'lng' => '', 'addr' => '', 'img' => ''];
    $openInGeo = ['lat' => '', 'lng' => '', 'addr' => '', 'img' => ''];
    $lastOutGeo = ['lat' => '', 'lng' => '', 'addr' => '', 'img' => ''];
    if ($res) {
        while ($p = $res->fetch_assoc()) {
            $ci = trim((string) ($p['check_in'] ?? ''));
            $co = trim((string) ($p['check_out'] ?? ''));
            $inGeo = [
                'lat' => (string) ($p['check_in_latitude'] ?? ''),
                'lng' => (string) ($p['check_in_longitude'] ?? ''),
                'addr' => (string) ($p['check_in_address'] ?? ''),
                'img' => (string) ($p['check_in_image'] ?? ''),
            ];
            if ($ci !== '' && $firstIn === null) {
                $firstIn = $ci;
                $firstInGeo = $inGeo;
            }
            if ($co === '') {
                // Latest open punch-in (2nd+ in updates attendance check_in fields)
                $openIn = $ci !== '' ? $ci : $openIn;
                $openInGeo = $inGeo;
            } else {
                $lastOut = $co;
                $lastOutGeo = [
                    'lat' => (string) ($p['check_out_latitude'] ?? ''),
                    'lng' => (string) ($p['check_out_longitude'] ?? ''),
                    'addr' => (string) ($p['check_out_address'] ?? ''),
                    'img' => (string) ($p['check_out_image'] ?? ''),
                ];
                $wt = trim((string) ($p['working_time'] ?? ''));
                if ($wt === '') {
                    $wt = attendanceWorkingTimeDiff($ci, $co);
                }
                if ($wt !== '') {
                    $workTimes[] = $wt;
                }
            }
        }
    }
    $hasOpen = $openIn !== null && $openIn !== '';
    // Day row check_in: current open session when punched in again; else first of day
    $dayIn = $hasOpen ? $openIn : $firstIn;
    $dayInGeo = $hasOpen ? $openInGeo : $firstInGeo;
    $totalWork = attendanceSumWorkingTimes($workTimes);
    $ciSql = $dayIn !== null && $dayIn !== '' ? ("'" . $conn->real_escape_string($dayIn) . "'") : 'NULL';
    $coSql = (!$hasOpen && $lastOut !== null) ? ("'" . $conn->real_escape_string($lastOut) . "'") : 'NULL';
    $wtSql = $totalWork !== '' ? ("'" . $conn->real_escape_string($totalWork) . "'") : 'NULL';
    // While open: clear check_out* so day row shows only current punch-in
    $outLatSql = 'NULL';
    $outLngSql = 'NULL';
    $outAddrSql = 'NULL';
    $outImgSql = 'NULL';
    if (!$hasOpen) {
        $outLatSql = $lastOutGeo['lat'] !== '' ? ("'" . $conn->real_escape_string($lastOutGeo['lat']) . "'") : 'NULL';
        $outLngSql = $lastOutGeo['lng'] !== '' ? ("'" . $conn->real_escape_string($lastOutGeo['lng']) . "'") : 'NULL';
        $outAddrSql = $lastOutGeo['addr'] !== '' ? ("'" . $conn->real_escape_string($lastOutGeo['addr']) . "'") : 'NULL';
        $outImgSql = $lastOutGeo['img'] !== '' ? ("'" . $conn->real_escape_string($lastOutGeo['img']) . "'") : 'NULL';
    }
    $sql = "UPDATE attendance SET
        check_in = {$ciSql},
        check_out = {$coSql},
        working_time = {$wtSql},
        check_in_latitude = " . ($dayInGeo['lat'] !== '' ? ("'" . $conn->real_escape_string($dayInGeo['lat']) . "'") : 'NULL') . ",
        check_in_longitude = " . ($dayInGeo['lng'] !== '' ? ("'" . $conn->real_escape_string($dayInGeo['lng']) . "'") : 'NULL') . ",
        check_in_address = " . ($dayInGeo['addr'] !== '' ? ("'" . $conn->real_escape_string($dayInGeo['addr']) . "'") : 'NULL') . ",
        check_in_image = " . ($dayInGeo['img'] !== '' ? ("'" . $conn->real_escape_string($dayInGeo['img']) . "'") : 'NULL') . ",
        check_out_latitude = {$outLatSql},
        check_out_longitude = {$outLngSql},
        check_out_address = {$outAddrSql},
        check_out_image = {$outImgSql},
        attendance_status = 'Present',
        updated_at = CURRENT_TIMESTAMP
     WHERE id = {$attendanceId}";
    @$conn->query($sql);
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

    if ($checkIn !== null) {
        $timeCheck = validateAttendanceCheckInTime($employeeId, $checkIn);
        if (empty($timeCheck['ok'])) {
            return ['ok' => false, 'error' => (string) ($timeCheck['error'] ?? 'Invalid check-in time.')];
        }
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
    $workDiff = attendanceWorkingTimeDiff((string) ($checkIn ?? ''), (string) ($checkOut ?? ''));
    $wtSql = $workDiff === '' ? 'NULL' : ("'" . $conn->real_escape_string($workDiff) . "'");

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
                working_time = {$wtSql},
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
        "INSERT INTO attendance (user_id, attendance_date, check_in, check_out, working_time, attendance_status, remarks, status, created_by, updated_by)
         VALUES (" . (int) $employeeId . ", '" . $escDate . "', {$ciSql}, {$coSql}, {$wtSql}, '" . $escStatus . "', '" . $escRemarks . "', 'active', "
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
    ensureAttendanceTables($conn);
    $id = (int) $id;
    $deletedBy = auditUserId();
    $row = getAttendanceRow($id);
    $ok = $conn->query(
        "UPDATE attendance SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy
        . " WHERE id = " . $id . " AND status = 'active'"
    );
    if (!$ok || (int) $conn->affected_rows <= 0) {
        return false;
    }
    // Soft-delete linked punch sessions (by attendance_id + same user/date fallback)
    if (dbTableExists($conn, 'attendance_punches')) {
        $punchWhere = 'attendance_id = ' . $id;
        if ($row) {
            $uid = (int) ($row['user_id'] ?? 0);
            $date = trim((string) ($row['attendance_date'] ?? ''));
            if ($uid > 0 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $punchWhere = '(attendance_id = ' . $id
                    . ' OR (user_id = ' . $uid
                    . " AND attendance_date = '" . $conn->real_escape_string($date) . "'))";
            }
        }
        $conn->query(
            "UPDATE attendance_punches SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $deletedBy
            . " WHERE status = 'active' AND {$punchWhere}"
        );
    }
    return true;
}

function restoreAttendance($id)
{
    $conn = getDBConnection();
    ensureAttendanceTables($conn);
    $id = (int) $id;
    $updatedBy = auditUserId();
    $ok = $conn->query(
        "UPDATE attendance SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy
        . " WHERE id = " . $id . " AND status = 'inactive'"
    );
    if (!$ok || (int) $conn->affected_rows <= 0) {
        return false;
    }
    if (dbTableExists($conn, 'attendance_punches')) {
        $row = getAttendanceRow($id);
        $punchWhere = 'attendance_id = ' . $id;
        if ($row) {
            $uid = (int) ($row['user_id'] ?? 0);
            $date = trim((string) ($row['attendance_date'] ?? ''));
            if ($uid > 0 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $punchWhere = '(attendance_id = ' . $id
                    . ' OR (user_id = ' . $uid
                    . " AND attendance_date = '" . $conn->real_escape_string($date) . "'))";
            }
        }
        $conn->query(
            "UPDATE attendance_punches SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $updatedBy
            . " WHERE status = 'inactive' AND {$punchWhere}"
        );
    }
    return true;
}

function attendanceStatusBadge($status)
{
    $label = htmlspecialchars((string) $status);
    $map = ['Present' => 'is-approved', 'Absent' => 'is-mine', 'Half' => 'is-pending', 'Leave' => 'is-pending'];
    $cls = $map[(string) $status] ?? 'is-pending';
    return '<span class="pa-status ' . $cls . '">' . $label . '</span>';
}

function attendancePunchImageDir()
{
    if (function_exists('crmModuleUploadDir')) {
        return crmModuleUploadDir('attendance');
    }
    $dir = dirname(__DIR__) . '/uploads/attendance/';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function attendancePunchImagePublicPath($filename)
{
    $filename = trim(str_replace('\\', '/', (string) $filename));
    if ($filename === '') {
        return '';
    }
    if (strpos($filename, 'storage/attachments/attendance/') === 0 || strpos($filename, 'uploads/') === 0) {
        return $filename;
    }
    $base = ltrim($filename, '/');
    return function_exists('crmModuleUploadRel')
        ? crmModuleUploadRel('attendance', $base)
        : ('uploads/attendance/' . $base);
}

function attendancePunchImageUrl($filename)
{
    $rel = attendancePunchImagePublicPath($filename);
    if ($rel === '') {
        return '';
    }
    if (function_exists('app_full_url')) {
        return app_full_url($rel);
    }
    if (function_exists('app_url')) {
        return app_url($rel);
    }
    return '/' . ltrim($rel, '/');
}

/**
 * Store punch selfie/image from $_FILES['image'] (or alias keys).
 *
 * @return array{ok:bool,path:string,error:string}
 */
function storeAttendancePunchImageUpload(array $file)
{
    if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => '', 'error' => ''];
    }
    if ((int) ($file['error'] ?? 0) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => '', 'error' => 'Image upload failed.'];
    }
    $orig = (string) ($file['name'] ?? '');
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    if ($ext === '' || !in_array($ext, $allowed, true)) {
        return ['ok' => false, 'path' => '', 'error' => 'Image type not allowed. Use: jpg, jpeg, png, webp.'];
    }
    $dir = attendancePunchImageDir();
    $baseName = 'att_' . date('YmdHis') . '_' . bin2hex(random_bytes(4));
    $savedExt = crmSaveUploadedFileAsWebp((string) ($file['tmp_name'] ?? ''), $dir . $baseName, $ext);
    if ($savedExt === false) {
        return ['ok' => false, 'path' => '', 'error' => 'Could not save uploaded image.'];
    }
    $rel = function_exists('crmModuleUploadRel')
        ? crmModuleUploadRel('attendance', $baseName . $savedExt)
        : ('uploads/attendance/' . $baseName . $savedExt);
    return ['ok' => true, 'path' => $rel, 'error' => ''];
}

/**
 * Parse mobile punch datetime "Y-m-d H:i:s" / "Y-m-d" / "H:i:s" into date + time.
 *
 * @return array{date:string,time:string}
 */
function parseAttendancePunchDateTime($raw, $fallbackDate = '', $fallbackTime = '')
{
    $raw = trim((string) $raw);
    $fallbackDate = trim((string) $fallbackDate);
    $fallbackTime = trim((string) $fallbackTime);
    if ($fallbackDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fallbackDate)) {
        $fallbackDate = date('Y-m-d');
    }
    if ($fallbackTime === '' || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $fallbackTime)) {
        $fallbackTime = date('H:i:s');
    } elseif (preg_match('/^\d{2}:\d{2}$/', $fallbackTime)) {
        $fallbackTime .= ':00';
    }

    if ($raw === '') {
        return ['date' => $fallbackDate, 'time' => $fallbackTime];
    }
    if (preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})(?::(\d{2}))?$/', $raw, $m)) {
        $sec = isset($m[3]) && $m[3] !== '' ? $m[3] : '00';
        return ['date' => $m[1], 'time' => $m[2] . ':' . $sec];
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
        return ['date' => $raw, 'time' => $fallbackTime];
    }
    if (preg_match('/^(\d{2}:\d{2})(?::(\d{2}))?$/', $raw, $m)) {
        $sec = isset($m[2]) && $m[2] !== '' ? $m[2] : '00';
        return ['date' => $fallbackDate, 'time' => $m[1] . ':' . $sec];
    }
    $ts = strtotime($raw);
    if ($ts !== false) {
        return ['date' => date('Y-m-d', $ts), 'time' => date('H:i:s', $ts)];
    }
    return ['date' => $fallbackDate, 'time' => $fallbackTime];
}

function attendanceAjaxListJson()
{
    $conn = getDBConnection();
    ensureAttendanceTables($conn);
    $dt = crmDtParams(100);
    $q = $dt['search'];
    $dateFrom = normalizeDatePost($_POST['date_from'] ?? '');
    $dateTo = normalizeDatePost($_POST['date_to'] ?? '');
    $fltUser = (int) ($_POST['user_id'] ?? 0);
    $recordStatus = apiNormalizeRecordStatusFilter($_POST['record_status'] ?? 'active');
    $canDelete = canAccess('attendance', 'delete');
    // Web Edit hidden — attendance via mobile punch only
    $canEdit = false;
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
                if (!function_exists('teamScopeSql')) {
                    require_once __DIR__ . '/permission_helper.php';
                }
                $where[] = teamScopeSql('a.user_id');
            } else {
                $where[] = '1=0';
            }
        }
    }
    $whereBase = $where;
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
    $whereSql = implode(' AND ', $where);
    $whereBaseSql = implode(' AND ', $whereBase !== [] ? $whereBase : ['1=1']);
    [$recordsTotal, $recordsFiltered, $res] = crmDtQuery(
        $conn,
        'a.*',
        'attendance a WHERE ' . $whereSql,
        'a.attendance_date DESC, a.id DESC',
        $dt,
        'attendance a WHERE ' . $whereBaseSql
    );
    $data = [];
    $sr = $dt['start'] + 1;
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
            $worked = trim((string) ($row['working_time'] ?? ''));
            if ($worked === '') {
                $worked = attendanceWorkingTimeDiff(
                    (string) ($row['check_in'] ?? ''),
                    (string) ($row['check_out'] ?? '')
                );
            }
            $workedLabel = $worked !== '' ? substr($worked, 0, 5) : '—';
            $data[] = [
                '<span class="crm-sr">' . ($sr++) . '</span>',
                htmlspecialchars($aDate !== '' ? date('d-m-Y', strtotime($aDate)) : '—'),
                htmlspecialchars($empLabel),
                attendanceStatusBadge((string) ($row['attendance_status'] ?? '')),
                htmlspecialchars((string) (($row['check_in'] ?? '') !== '' ? substr((string) $row['check_in'], 0, 5) : '—')),
                htmlspecialchars((string) (($row['check_out'] ?? '') !== '' ? substr((string) $row['check_out'], 0, 5) : '—')),
                htmlspecialchars($workedLabel),
                htmlspecialchars((string) ($row['remarks'] ?? '')),
                $recordStatusCell,
                $actions,
            ];
        }
    }
    return crmDtResponse($dt['draw'], $recordsTotal, $recordsFiltered, $data);
}

/**
 * Punch sessions for one attendance day (active punches only).
 *
 * @return array{ok:bool,error?:string,attendance?:array,punches?:array}
 */
function attendancePunchesForDay($attendanceId)
{
    $conn = getDBConnection();
    ensureAttendanceTables($conn);
    $attendanceId = (int) $attendanceId;
    if ($attendanceId <= 0) {
        return ['ok' => false, 'error' => 'Invalid attendance id.'];
    }
    $day = getAttendanceRow($attendanceId);
    if (!$day || !canAccessAttendanceRecord($day)) {
        return ['ok' => false, 'error' => 'Record not found.'];
    }
    $userOpts = getAttendanceUserOptions();
    $uid = (int) ($day['user_id'] ?? 0);
    $aDate = (string) ($day['attendance_date'] ?? '');
    $punches = [];
    $res = $conn->query(
        "SELECT * FROM attendance_punches
         WHERE attendance_id = {$attendanceId} AND status = 'active'
         ORDER BY id ASC"
    );
    if ($res) {
        while ($p = $res->fetch_assoc()) {
            $ci = trim((string) ($p['check_in'] ?? ''));
            $co = trim((string) ($p['check_out'] ?? ''));
            $wt = trim((string) ($p['working_time'] ?? ''));
            if ($wt === '') {
                $wt = attendanceWorkingTimeDiff($ci, $co);
            }
            $inImg = trim((string) ($p['check_in_image'] ?? ''));
            $outImg = trim((string) ($p['check_out_image'] ?? ''));
            $punches[] = [
                'id' => (int) ($p['id'] ?? 0),
                'check_in' => $ci !== '' ? substr($ci, 0, 8) : '',
                'check_out' => $co !== '' ? substr($co, 0, 8) : '',
                'working_time' => $wt,
                'check_in_address' => (string) ($p['check_in_address'] ?? ''),
                'check_out_address' => (string) ($p['check_out_address'] ?? ''),
                'check_in_latitude' => (string) ($p['check_in_latitude'] ?? ''),
                'check_in_longitude' => (string) ($p['check_in_longitude'] ?? ''),
                'check_out_latitude' => (string) ($p['check_out_latitude'] ?? ''),
                'check_out_longitude' => (string) ($p['check_out_longitude'] ?? ''),
                'check_in_image_url' => $inImg !== '' && function_exists('attendancePunchImageUrl')
                    ? attendancePunchImageUrl($inImg) : '',
                'check_out_image_url' => $outImg !== '' && function_exists('attendancePunchImageUrl')
                    ? attendancePunchImageUrl($outImg) : '',
                'remarks' => (string) ($p['remarks'] ?? ''),
                'is_open' => $ci !== '' && $co === '',
            ];
        }
    }
    return [
        'ok' => true,
        'attendance' => [
            'id' => $attendanceId,
            'date' => $aDate !== '' ? date('d-m-Y', strtotime($aDate)) : '—',
            'date_raw' => $aDate,
            'employee' => (string) ($userOpts[$uid] ?? ('#' . $uid)),
            'status' => (string) ($day['attendance_status'] ?? ''),
            'working_time' => (string) ($day['working_time'] ?? ''),
            'remarks' => (string) ($day['remarks'] ?? ''),
        ],
        'punches' => $punches,
    ];
}

function _attendanceActionMenu($id, $label, $isActive, $canEdit, $canDelete)
{
    $esc = htmlspecialchars($label);
    $items = '';
    $items .= '<button type="button" class="crm-action-item btn-att-view" data-id="' . (int) $id . '"><i class="fa-solid fa-eye"></i><span>View</span></button>';
    if ($isActive && $canEdit) {
        $items .= '<a href="' . htmlspecialchars(app_url('attendance/edit.php?id=' . $id)) . '" class="crm-action-item"><i class="fa-solid fa-pen"></i><span>Edit</span></a>';
    }
    if ($isActive && $canDelete) {
        $items .= '<a href="' . htmlspecialchars(app_url('attendance/delete.php?id=' . $id)) . '" class="crm-action-item is-danger btn-delete" data-ajax="1" data-name="' . $esc . '"><i class="fa-solid fa-trash"></i><span>Delete</span></a>';
    }
    return '<div class="crm-action-menu"><button type="button" class="crm-action-dots" aria-expanded="false"><i class="fa-solid fa-ellipsis-vertical"></i></button><div class="crm-action-dropdown" role="menu" hidden>' . $items . '</div></div>';
}