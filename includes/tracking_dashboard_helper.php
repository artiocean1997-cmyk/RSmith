<?php
/**
 * Tracking Dashboard — user_tracking points for one sales person on one day.
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/permission_helper.php';

/**
 * Pin groups shown in the map legend. `types` are user_tracking.type values.
 *
 * @return array<string,array{label:string,color:string,types:int[]}>
 */
function trackingPinGroups()
{
    return [
        'attendance_in'  => ['label' => 'Attendance In', 'color' => '#f2c200', 'types' => [3]],
        'attendance_out' => ['label' => 'Attendance Out', 'color' => '#1d4ed8', 'types' => [4, 5]],
        'tracking_sync'  => ['label' => 'Tracking Sync', 'color' => '#ff1f8e', 'types' => [24, 25, 26]],
        'visit'          => ['label' => 'Add Visit', 'color' => '#9333ea', 'types' => [12, 14]],
        'visit_end'      => ['label' => 'Visit End', 'color' => '#22c55e', 'types' => [13]],
    ];
}

/** @return array<int,string> user_tracking.type => label */
function trackingTypeLabels()
{
    return [
        1 => 'Login', 2 => 'Logout', 3 => 'Attendance In', 4 => 'Attendance Out', 5 => 'Attendance Auto Out',
        6 => 'Expense Add', 7 => 'Complain Add', 8 => 'Leave Add',
        12 => 'Visit Start', 13 => 'Visit End', 14 => 'Visit Delete',
        15 => 'Inquiry Add', 16 => 'Inquiry Edit', 17 => 'Inquiry Delete',
        18 => 'Customer Add', 19 => 'Customer Edit', 20 => 'Customer Delete',
        21 => 'Follow up Add', 22 => 'Follow up Edit', 23 => 'Follow up Delete',
        24 => 'Tracking Sync', 25 => 'Visit In Process', 26 => 'Live Tracking',
        27 => 'Order Add', 28 => 'Order Edit', 29 => 'Order Delete',
        30 => 'Quotation Add', 31 => 'Quotation Edit', 32 => 'Quotation Delete',
    ];
}

function trackingGroupForType($type)
{
    foreach (trackingPinGroups() as $key => $g) {
        if (in_array((int) $type, $g['types'], true)) {
            return $key;
        }
    }
    return 'tracking_sync';
}

/**
 * Sales persons the current user may track: all for admin, else self + reporting team.
 *
 * @return array<int,string> id => full_name
 */
function trackingAllowedUsers()
{
    $conn = getDBConnection();
    $where = "status = 'active'";
    if (!isAdmin()) {
        $where .= ' AND id IN (' . sqlUserIdList(getTeamScopeUserIds()) . ')';
    }
    $out = [];
    $res = $conn->query("SELECT id, full_name FROM users WHERE {$where} ORDER BY full_name ASC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $out[(int) $r['id']] = (string) $r['full_name'];
        }
    }
    return $out;
}

/** Accepts d-m-Y or Y-m-d; returns Y-m-d (today when invalid). */
function trackingParseDate($raw)
{
    $raw = trim((string) $raw);
    if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $raw, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
        return $m[3] . '-' . $m[2] . '-' . $m[1];
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return $raw;
    }
    return date('Y-m-d');
}

/**
 * @param int[] $ids
 * @return array<int,array{name:string,image:string}>
 */
function trackingUserCards(array $ids)
{
    $out = [];
    $res = getDBConnection()->query(
        'SELECT id, full_name, profile_image FROM users WHERE id IN (' . sqlUserIdList($ids) . ')'
    );
    if ($res) {
        while ($u = $res->fetch_assoc()) {
            $img = trim(str_replace('\\', '/', (string) ($u['profile_image'] ?? '')));
            $out[(int) $u['id']] = [
                'name'  => (string) $u['full_name'],
                'image' => ($img !== '' && is_file(dirname(__DIR__) . '/' . ltrim($img, '/'))) ? app_url(ltrim($img, '/')) : '',
            ];
        }
    }
    return $out;
}

/**
 * Valid user_tracking rows for the users on one day, oldest first.
 *
 * @param int[] $userIds
 * @param int[] $types Empty = all types that have a pin group
 * @return array<int,array<string,mixed>>
 */
function trackingFetchPoints(array $userIds, $date, array $types = [])
{
    if (!$types) {
        foreach (trackingPinGroups() as $g) {
            $types = array_merge($types, $g['types']);
        }
    }
    $date = trackingParseDate($date);
    $labels = trackingTypeLabels();
    $typeSql = $types ? ' AND type IN (' . implode(',', array_map('intval', $types)) . ')' : '';
    $points = [];
    $res = getDBConnection()->query(
        "SELECT id, user_id, type, latitude, longitude, address, current_datetime
         FROM user_tracking
         WHERE user_id IN (" . sqlUserIdList($userIds) . ") AND status = 'active'{$typeSql}
           AND current_datetime >= '{$date} 00:00:00' AND current_datetime <= '{$date} 23:59:59'
         ORDER BY current_datetime ASC, id ASC"
    );
    if (!$res) {
        return [];
    }
    while ($r = $res->fetch_assoc()) {
        $lat = trim((string) ($r['latitude'] ?? ''));
        $lng = trim((string) ($r['longitude'] ?? ''));
        if (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180
            || ((float) $lat === 0.0 && (float) $lng === 0.0)) {
            continue;
        }
        $type = (int) $r['type'];
        $points[] = [
            'id'      => (int) $r['id'],
            'user_id' => (int) $r['user_id'],
            'lat'     => (float) $lat,
            'lng'     => (float) $lng,
            'type'    => $type,
            'label'   => $labels[$type] ?? ('Type ' . $type),
            'group'   => trackingGroupForType($type),
            'address' => (string) ($r['address'] ?? ''),
            'time'    => date('d-m-Y H:i:s', strtotime((string) $r['current_datetime'])),
        ];
    }
    return $points;
}

/** Public URL for an uploaded file, or '' when it is missing on disk. */
function trackingFileUrl($path)
{
    $path = ltrim(trim(str_replace('\\', '/', (string) $path)), '/');
    return ($path !== '' && is_file(dirname(__DIR__) . '/' . $path)) ? app_url($path) : '';
}

/**
 * Visits started by one sales person on one day (newest first), with customer / inquiry details.
 *
 * @return array<int,array<string,mixed>>
 */
function trackingVisitRows($userId, $date)
{
    $date = trackingParseDate($date);
    $userId = (int) $userId;
    $res = getDBConnection()->query(
        "SELECT v.id, v.model, v.model_id, v.customer_id, v.customer_name, v.meet_person_name, v.created_at,
                v.started_at, v.start_address, v.start_image, v.ended_at, v.end_address, v.stop_image,
                c.id AS c_id, c.customer_name AS c_name, c.contact_person AS c_contact, c.phone AS c_phone,
                i.id AS i_id, i.customer_name AS i_name, i.company_name AS i_company,
                i.contact_person_name AS i_contact, i.phone AS i_phone
         FROM visits v
         LEFT JOIN inquiries i ON v.model = 'inquiries' AND i.id = v.model_id
         LEFT JOIN customers c ON c.id = IF(v.model = 'customers', v.model_id, v.customer_id)
         WHERE v.status = 'active' AND (v.visited_by = {$userId} OR (v.visited_by = 0 AND v.created_by = {$userId}))
           AND COALESCE(v.started_at, v.created_at) >= '{$date} 00:00:00'
           AND COALESCE(v.started_at, v.created_at) <= '{$date} 23:59:59'
         ORDER BY COALESCE(v.started_at, v.created_at) DESC, v.id DESC"
    );
    if (!$res) {
        return [];
    }
    $fmt = static function ($dt, $format) {
        $ts = $dt ? strtotime((string) $dt) : false;
        return $ts ? date($format, $ts) : '';
    };
    $rows = [];
    while ($r = $res->fetch_assoc()) {
        $isInquiry = $r['model'] === 'inquiries' && (int) $r['i_id'] > 0;
        if ($isInquiry) {
            $company = trim((string) ($r['i_company'] ?: $r['i_name']));
            $contact = (string) $r['i_contact'];
            $mobile = (string) $r['i_phone'];
            $url = app_url('inquiry/view.php?id=' . (int) $r['i_id']);
        } else {
            $company = trim((string) ($r['c_name'] ?: $r['customer_name']));
            $contact = (string) $r['c_contact'];
            $mobile = (string) $r['c_phone'];
            $url = (int) $r['c_id'] > 0 ? app_url('customers/edit.php?id=' . (int) $r['c_id']) : '';
        }
        $person = trim((string) $r['meet_person_name']);
        $rows[] = [
            'id'            => (int) $r['id'],
            'company'       => $company,
            'customer'      => $person !== '' ? $person : trim($contact),
            'customer_url'  => $url,
            'mobile'        => trim($mobile),
            'created'       => $fmt($r['created_at'], 'd-m-Y H:i:s'),
            'start_address' => (string) ($r['start_address'] ?? ''),
            'start_image'   => trackingFileUrl($r['start_image'] ?? ''),
            'start_time'    => $fmt($r['started_at'], 'd-m-Y h:i A'),
            'stop_address'  => (string) ($r['end_address'] ?? ''),
            'stop_image'    => trackingFileUrl($r['stop_image'] ?? ''),
            'stop_time'     => $fmt($r['ended_at'], 'd-m-Y h:i A'),
        ];
    }
    return $rows;
}

/**
 * Attendance punches of one sales person on one day as In / Out rows, oldest first.
 *
 * @return array<int,array{time:string,type:string,address:string,image:string}>
 */
function trackingAttendanceRows($userId, $date)
{
    $date = trackingParseDate($date);
    $res = getDBConnection()->query(
        "SELECT check_in, check_out, check_in_address, check_out_address, check_in_image, check_out_image
         FROM attendance_punches
         WHERE user_id = " . (int) $userId . " AND attendance_date = '{$date}' AND status = 'active'
         ORDER BY check_in ASC, id ASC"
    );
    if (!$res) {
        return [];
    }
    $rows = [];
    while ($r = $res->fetch_assoc()) {
        foreach (['in' => 'In', 'out' => 'Out'] as $k => $label) {
            $time = trim((string) ($r['check_' . $k] ?? ''));
            if ($time === '' || $time === '00:00:00') {
                continue;
            }
            $rows[] = [
                'sort'    => $time,
                'time'    => date('h:i A', strtotime($date . ' ' . $time)),
                'type'    => $label,
                'address' => (string) ($r['check_' . $k . '_address'] ?? ''),
                'image'   => trackingFileUrl($r['check_' . $k . '_image'] ?? ''),
            ];
        }
    }
    usort($rows, static function ($a, $b) {
        return strcmp($a['sort'], $b['sort']);
    });
    return array_map(static function ($r) {
        unset($r['sort']);
        return $r;
    }, $rows);
}

/**
 * Attaches the punch selfie (`image`) to attendance in / out points of one user.
 * Tracking rows are logged with the punch time, so they match on H:i:s (nearest within 5 minutes as fallback).
 *
 * @param array<int,array<string,mixed>> $points
 * @return array<int,array<string,mixed>>
 */
function trackingAttachAttendanceImages(array $points, $userId, $date)
{
    $date = trackingParseDate($date);
    $res = getDBConnection()->query(
        "SELECT check_in, check_out, check_in_image, check_out_image
         FROM attendance_punches
         WHERE user_id = " . (int) $userId . " AND attendance_date = '{$date}' AND status = 'active'"
    );
    if (!$res) {
        return $points;
    }
    $images = ['in' => [], 'out' => []];
    while ($r = $res->fetch_assoc()) {
        foreach (['in', 'out'] as $k) {
            $time = trim((string) ($r['check_' . $k] ?? ''));
            $url = trackingFileUrl($r['check_' . $k . '_image'] ?? '');
            if ($time !== '' && $time !== '00:00:00' && $url !== '') {
                $images[$k][] = ['ts' => strtotime($date . ' ' . $time), 'url' => $url];
            }
        }
    }
    foreach ($points as &$p) {
        if ((int) $p['user_id'] !== (int) $userId || !in_array($p['type'], [3, 4, 5], true)) {
            continue;
        }
        $ts = strtotime($p['time']);
        $best = null;
        foreach ($images[$p['type'] === 3 ? 'in' : 'out'] as $img) {
            $diff = abs($img['ts'] - $ts);
            if ($diff <= 300 && ($best === null || $diff < $best[0])) {
                $best = [$diff, $img['url']];
            }
        }
        if ($best) {
            $p['image'] = $best[1];
        }
    }
    unset($p);
    return $points;
}

/** Selfie of the user's latest Attendance In on the day, or ''. */
function trackingLatestCheckInImage($userId, $date)
{
    $date = trackingParseDate($date);
    $res = getDBConnection()->query(
        "SELECT check_in_image FROM attendance_punches
         WHERE user_id = " . (int) $userId . " AND attendance_date = '{$date}' AND status = 'active'
           AND check_in IS NOT NULL AND check_in <> '00:00:00' AND check_in_image IS NOT NULL AND check_in_image <> ''
         ORDER BY check_in DESC, id DESC"
    );
    while ($res && ($r = $res->fetch_assoc())) {
        $url = trackingFileUrl($r['check_in_image']);
        if ($url !== '') {
            return $url;
        }
    }
    return '';
}

/**
 * Map data for a filter mode:
 *  route      — selected user's full day (route line + all pins)
 *  visit      — selected user's visit pins + auto "Visit In Process" locations
 *  attendance — selected user's attendance in/out pins + punch table
 *  last       — today's latest user_tracking location of the selected user (date ignored)
 *
 * @param int[] $allowedIds
 * @return array{mode:string,points:array<int,array<string,mixed>>,last_update:string,users:array<int,array{name:string,image:string}>}
 */
function trackingModeData($mode, $userId, $date, array $allowedIds)
{
    $mode = in_array($mode, ['route', 'visit', 'attendance', 'last'], true) ? $mode : 'route';
    $userId = in_array((int) $userId, array_map('intval', $allowedIds), true) ? (int) $userId : 0;
    $ids = [$userId];
    if ($mode === 'last') {
        $date = date('Y-m-d');
    }

    $types = [];
    if ($mode === 'visit') {
        $types = array_merge(trackingPinGroups()['visit']['types'], trackingPinGroups()['visit_end']['types'], [25]);
    } elseif ($mode === 'attendance') {
        $types = array_merge(trackingPinGroups()['attendance_in']['types'], trackingPinGroups()['attendance_out']['types']);
    }
    $points = trackingAttachAttendanceImages(trackingFetchPoints($ids, $date, $types), $userId, $date);

    if ($mode === 'last') {
        $points = $points ? [end($points)] : [];
    }

    $lastUpdate = '';
    foreach ($points as $p) {
        if ($lastUpdate === '' || strtotime($p['time']) > strtotime($lastUpdate)) {
            $lastUpdate = $p['time'];
        }
    }
    $out = [
        'mode'        => $mode,
        'points'      => $points,
        'last_update' => $lastUpdate,
        'users'       => trackingUserCards([$userId]),
    ];
    if ($mode === 'route' || $mode === 'last') {
        $out['checkin_image'] = trackingLatestCheckInImage($userId, $date);
    }
    if ($mode === 'visit') {
        $out['visits'] = trackingVisitRows($userId, $date);
    } elseif ($mode === 'attendance') {
        $out['attendance'] = trackingAttendanceRows($userId, $date);
    }
    return $out;
}
