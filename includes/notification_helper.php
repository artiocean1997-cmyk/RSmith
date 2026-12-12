<?php
/**
 * In-app notifications (header bell)
 */

function ensureNotificationTables($conn = null)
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

/**
 * Inquiry / Follow-Ups URL for notifications.
 * Follow-up types open the Follow-Ups list page.
 */
function inquiryNotificationLink($inquiryId, $toFollowUp = false)
{
    if (!function_exists('app_url')) {
        require_once __DIR__ . '/../config/app.php';
    }
    if ($toFollowUp) {
        return app_url('inquiry/followups.php');
    }
    $inquiryId = (int) $inquiryId;
    if ($inquiryId <= 0) {
        return '';
    }
    return app_url('inquiry/view.php?id=' . $inquiryId);
}

/**
 * Ensure stored / API notification links point at the right page.
 */
function normalizeNotificationLink($link, $type = '', $refType = '', $refId = 0)
{
    $link = trim((string) $link);
    $type = trim((string) $type);
    $refType = trim((string) $refType);
    $refId = (int) $refId;
    $toFollowUp = ($type === 'follow_up_added' || $type === 'follow_up_reminder');

    if ($toFollowUp) {
        return inquiryNotificationLink($refId, true);
    }

    if ($link === '' || $link === '#') {
        if ($refType === 'inquiry' && $refId > 0) {
            return inquiryNotificationLink($refId, false);
        }
        return '';
    }

    return $link;
}

/**
 * Create one notification for a user.
 *
 * @return int new id (0 on fail)
 */
function createNotification(array $data)
{
    ensureNotificationTables();
    $conn = getDBConnection();

    $userId = (int) ($data['user_id'] ?? 0);
    $title = trim((string) ($data['title'] ?? ''));
    if ($userId <= 0 || $title === '') {
        return 0;
    }

    $type = trim((string) ($data['type'] ?? 'general'));
    if ($type === '') {
        $type = 'general';
    }
    $message = trim((string) ($data['message'] ?? ''));
    $refType = trim((string) ($data['ref_type'] ?? ''));
    $refId = (int) ($data['ref_id'] ?? 0);
    $link = normalizeNotificationLink((string) ($data['link'] ?? ''), $type, $refType, $refId);
    $createdBy = (int) ($data['created_by'] ?? 0);

    $typeEsc = $conn->real_escape_string($type);
    $titleEsc = $conn->real_escape_string($title);
    $messageEsc = $conn->real_escape_string($message);
    $linkEsc = $conn->real_escape_string($link);
    $refTypeEsc = $conn->real_escape_string($refType);
    $ok = $conn->query(
        "INSERT INTO notifications
         (user_id, type, title, message, link, ref_type, ref_id, is_read, created_by)
         VALUES (" . (int) $userId . ", '{$typeEsc}', '{$titleEsc}', '{$messageEsc}', '{$linkEsc}', '{$refTypeEsc}', " . (int) $refId . ', 0, ' . (int) $createdBy . ')'
    );
    $id = (int) $conn->insert_id;
    return $ok ? $id : 0;
}

/**
 * Main Admin user ids (username ADMIN only).
 *
 * @return int[]
 */
function getAdminUserIds($conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $ids = [];
    $res = $conn->query(
        "SELECT id FROM users
         WHERE status = 'active' AND UPPER(TRIM(username)) = 'ADMIN'
         ORDER BY id ASC"
    );
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $ids[] = (int) $row['id'];
        }
    }
    return $ids;
}

/**
 * Direct parent (manager) user id from users.reports_to.
 */
function getUserParentId($userId, $conn = null)
{
    $userId = (int) $userId;
    if ($userId <= 0) {
        return 0;
    }
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $st = $conn->query(
        'SELECT reports_to FROM users WHERE id = ' . (int) $userId . " AND status = 'active' LIMIT 1"
    );
    $row = ($st && ($srow = $st->fetch_assoc())) ? $srow : null;
    $parentId = (int) ($row['reports_to'] ?? 0);
    if ($parentId <= 0 || $parentId === $userId) {
        return 0;
    }
    $chk = $conn->query(
        'SELECT id FROM users WHERE id = ' . (int) $parentId . " AND status = 'active' LIMIT 1"
    );
    return ($chk && $chk->fetch_assoc()) ? $parentId : 0;
}

/**
 * Standard recipients for any notification about a person:
 * 1) that person
 * 2) main ADMIN
 * 3) that person's parent (reports_to)
 *
 * @param int   $primaryUserId Person the notification is about
 * @param int[] $excludeUserIds Optional ids to skip
 * @return int[]
 */
function resolveNotificationRecipientIds($primaryUserId, $conn = null, array $excludeUserIds = [])
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $primaryUserId = (int) $primaryUserId;
    $exclude = [];
    foreach ($excludeUserIds as $ex) {
        $ex = (int) $ex;
        if ($ex > 0) {
            $exclude[$ex] = true;
        }
    }

    $ids = [];
    if ($primaryUserId > 0) {
        $ids[] = $primaryUserId;
        $parentId = getUserParentId($primaryUserId, $conn);
        if ($parentId > 0) {
            $ids[] = $parentId;
        }
    }
    foreach (getAdminUserIds($conn) as $adminId) {
        if ($adminId > 0) {
            $ids[] = $adminId;
        }
    }

    $ids = array_values(array_unique(array_map('intval', $ids)));
    $out = [];
    foreach ($ids as $uid) {
        if ($uid <= 0 || isset($exclude[$uid])) {
            continue;
        }
        $out[] = $uid;
    }

    if ($out === []) {
        return $out;
    }

    // Keep only active users
    $idList = implode(',', array_map('intval', $out));
    $active = [];
    $res = $conn->query("SELECT id FROM users WHERE id IN ({$idList}) AND status = 'active'");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $active[(int) $row['id']] = true;
        }
    }
    $filtered = [];
    foreach ($out as $uid) {
        if (isset($active[$uid])) {
            $filtered[] = $uid;
        }
    }
    return $filtered;
}

/**
 * Fan-out one notification to person + main admin + parent.
 * Optional title_others / message_others for non-primary recipients.
 *
 * @return int number of notifications created
 */
function notifyUsersAbout($primaryUserId, array $data)
{
    $primaryUserId = (int) $primaryUserId;
    $recipients = resolveNotificationRecipientIds($primaryUserId);
    if ($recipients === []) {
        return 0;
    }

    $titlePrimary = trim((string) ($data['title'] ?? ''));
    $messagePrimary = trim((string) ($data['message'] ?? ''));
    $titleOthers = trim((string) ($data['title_others'] ?? $titlePrimary));
    $messageOthers = trim((string) ($data['message_others'] ?? $messagePrimary));

    $count = 0;
    foreach ($recipients as $uid) {
        $isPrimary = ($primaryUserId > 0 && $uid === $primaryUserId);
        $payload = $data;
        unset($payload['title_others'], $payload['message_others']);
        $payload['user_id'] = $uid;
        $payload['title'] = $isPrimary ? $titlePrimary : $titleOthers;
        $payload['message'] = $isPrimary ? $messagePrimary : $messageOthers;
        if (createNotification($payload) > 0) {
            $count++;
        }
    }
    return $count;
}

/**
 * Recipients for a new inquiry notification (person + ADMIN + parent).
 * Primary person = assign_to when set, otherwise creator.
 *
 * @return int[]
 */
function getNewInquiryNotifyUserIds($createdByUserId, $assignToUserId = 0, $conn = null)
{
    $createdByUserId = (int) $createdByUserId;
    $assignToUserId = (int) $assignToUserId;
    $primary = $assignToUserId > 0 ? $assignToUserId : $createdByUserId;
    return resolveNotificationRecipientIds($primary, $conn);
}

/**
 * When any user adds an inquiry → notify person + main admin + parent.
 */
function notifyAdminsNewInquiry($inquiryId, $inquiryNo, $customerName, $createdByUserId, $assignToUserId = 0)
{
    return notifyNewInquiryCreated($inquiryId, $inquiryNo, $customerName, $createdByUserId, $assignToUserId);
}

/**
 * Display name helper for notification copy.
 */
function notificationUserDisplayName($userId, $conn = null)
{
    $userId = (int) $userId;
    if ($userId <= 0) {
        return '';
    }
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $st = $conn->query('SELECT full_name, username FROM users WHERE id = ' . (int) $userId . ' LIMIT 1');
    $urow = ($st && ($u = $st->fetch_assoc())) ? $u : null;
    if (!$urow) {
        return '';
    }
    $name = trim((string) ($urow['full_name'] ?? ''));
    if ($name === '') {
        $name = trim((string) ($urow['username'] ?? ''));
    }
    return $name;
}

/**
 * When any person creates an inquiry → notify assign_to (or creator) + ADMIN + parent.
 */
function notifyNewInquiryCreated($inquiryId, $inquiryNo, $customerName, $createdByUserId, $assignToUserId = 0)
{
    $inquiryId = (int) $inquiryId;
    $createdByUserId = (int) $createdByUserId;
    $assignToUserId = (int) $assignToUserId;
    if ($inquiryId <= 0) {
        return 0;
    }

    ensureNotificationTables();
    $conn = getDBConnection();

    $creatorName = notificationUserDisplayName($createdByUserId, $conn);
    if ($creatorName === '') {
        $creatorName = 'Someone';
    }

    $primaryUserId = $assignToUserId > 0 ? $assignToUserId : $createdByUserId;
    $primaryName = notificationUserDisplayName($primaryUserId, $conn);
    if ($primaryName === '') {
        $primaryName = 'user';
    }

    $inquiryNo = trim((string) $inquiryNo);
    $customerName = trim((string) $customerName);
    $body = $creatorName . ' added inquiry'
        . ($inquiryNo !== '' ? ' ' . $inquiryNo : '')
        . ($customerName !== '' ? ' for ' . $customerName : '')
        . '.';

    $link = inquiryNotificationLink($inquiryId, false);

    return notifyUsersAbout($primaryUserId, [
        'type'           => 'inquiry_added',
        'title'          => 'New inquiry added',
        'message'        => $body,
        'title_others'   => 'New inquiry added',
        'message_others' => $body . ($assignToUserId > 0 ? ' Assigned to ' . $primaryName . '.' : ''),
        'link'           => $link,
        'ref_type'       => 'inquiry',
        'ref_id'         => $inquiryId,
        'created_by'     => $createdByUserId,
    ]);
}

/**
 * Notify assigned person + main admin + that person's parent.
 * Skips if assignToUserId is empty or same as actor (self-assign).
 *
 * @return int number of notifications created
 */
function notifyInquiryAssigned($inquiryId, $inquiryNo, $customerName, $assignToUserId, $assignedByUserId = 0, $extraNote = '')
{
    $inquiryId = (int) $inquiryId;
    $assignToUserId = (int) $assignToUserId;
    $assignedByUserId = (int) $assignedByUserId;
    if ($inquiryId <= 0 || $assignToUserId <= 0) {
        return 0;
    }
    if ($assignToUserId === $assignedByUserId) {
        return 0;
    }

    ensureNotificationTables();
    $conn = getDBConnection();

    $assigneeName = notificationUserDisplayName($assignToUserId, $conn);
    if ($assigneeName === '') {
        return 0;
    }

    $actorName = notificationUserDisplayName($assignedByUserId, $conn);
    if ($actorName === '') {
        $actorName = 'Admin';
    }

    $inquiryNo = trim((string) $inquiryNo);
    $customerName = trim((string) $customerName);
    $extraNote = trim((string) $extraNote);
    $tail = ($inquiryNo !== '' ? ' ' . $inquiryNo : '')
        . ($customerName !== '' ? ' (' . $customerName . ')' : '')
        . ($extraNote !== '' ? ' ' . $extraNote : '');

    $link = inquiryNotificationLink($inquiryId, false);

    return notifyUsersAbout($assignToUserId, [
        'type'           => 'inquiry_assigned',
        'title'          => 'Inquiry assigned to you',
        'message'        => $actorName . ' assigned inquiry' . $tail . ' to you.',
        'title_others'   => 'Inquiry assigned',
        'message_others' => $actorName . ' assigned inquiry' . $tail . ' to ' . $assigneeName . '.',
        'link'           => $link,
        'ref_type'       => 'inquiry',
        'ref_id'         => $inquiryId,
        'created_by'     => $assignedByUserId,
    ]);
}

/**
 * Bulk transfer: notify receiving user + main admin + parent.
 *
 * @return int number of notifications created
 */
function notifyInquiryBulkAssigned($toUserId, $fromUserId, $count, $batchId = '', $assignedByUserId = 0)
{
    $toUserId = (int) $toUserId;
    $fromUserId = (int) $fromUserId;
    $assignedByUserId = (int) $assignedByUserId;
    $count = (int) $count;
    if ($toUserId <= 0 || $count <= 0) {
        return 0;
    }
    if ($toUserId === $assignedByUserId) {
        return 0;
    }

    ensureNotificationTables();
    $conn = getDBConnection();

    $toName = notificationUserDisplayName($toUserId, $conn);
    if ($toName === '') {
        return 0;
    }

    $actorName = notificationUserDisplayName($assignedByUserId, $conn);
    if ($actorName === '') {
        $actorName = 'Admin';
    }

    if (!function_exists('app_url')) {
        require_once __DIR__ . '/../config/app.php';
    }

    $noun = $count === 1 ? 'y' : 'ies';
    $batchTail = $batchId !== '' ? ' Batch: ' . $batchId : '';

    return notifyUsersAbout($toUserId, [
        'type'           => 'inquiry_assigned',
        'title'          => 'Inquiries assigned to you',
        'message'        => $actorName . ' transferred ' . $count . ' inquir' . $noun . ' to you.' . $batchTail,
        'title_others'   => 'Inquiries assigned',
        'message_others' => $actorName . ' transferred ' . $count . ' inquir' . $noun . ' to ' . $toName . '.' . $batchTail,
        'link'           => app_url('inquiry/index.php'),
        'ref_type'       => 'inquiry_transfer',
        'ref_id'         => 0,
        'created_by'     => $assignedByUserId,
    ]);
}

/**
 * Notifications for current (or given) user.
 *
 * @return array{items:array,unread:int}
 */
function fetchUserNotifications($userId = null, $limit = 20)
{
    ensureNotificationTables();
    $userId = $userId !== null ? (int) $userId : (int) ($_SESSION['user_id'] ?? 0);
    $limit = max(1, min(50, (int) $limit));
    $out = ['items' => [], 'unread' => 0];
    if ($userId <= 0) {
        return $out;
    }

    $conn = getDBConnection();
    $cntRes = $conn->query(
        'SELECT COUNT(*) AS c FROM notifications WHERE user_id = ' . (int) $userId . ' AND is_read = 0'
    );
    $out['unread'] = ($cntRes && ($cntRow = $cntRes->fetch_assoc())) ? (int) ($cntRow['c'] ?? 0) : 0;

    $res = $conn->query(
        'SELECT id, type, title, message, link, ref_type, ref_id, is_read, created_at
         FROM notifications
         WHERE user_id = ' . (int) $userId . '
         ORDER BY created_at DESC, id DESC
         LIMIT ' . (int) $limit
    );
    if ($res) {
    while ($row = $res->fetch_assoc()) {
        $type = (string) $row['type'];
        $refType = (string) ($row['ref_type'] ?? '');
        $refId = (int) ($row['ref_id'] ?? 0);
        $out['items'][] = [
            'id'         => (int) $row['id'],
            'type'       => $type,
            'title'      => (string) $row['title'],
            'message'    => (string) ($row['message'] ?? ''),
            'link'       => normalizeNotificationLink((string) ($row['link'] ?? ''), $type, $refType, $refId),
            'ref_type'   => $refType,
            'ref_id'     => $refId,
            'is_read'    => (int) ($row['is_read'] ?? 0) === 1,
            'created_at' => (string) ($row['created_at'] ?? ''),
            'time_ago'   => notificationTimeAgo((string) ($row['created_at'] ?? '')),
        ];
    }
    }
    return $out;
}

function notificationTimeAgo($datetime)
{
    $ts = strtotime($datetime);
    if ($ts <= 0) {
        return '';
    }
    $diff = time() - $ts;
    if ($diff < 60) {
        return 'Just now';
    }
    if ($diff < 3600) {
        $m = (int) floor($diff / 60);
        return $m . ' min ago';
    }
    if ($diff < 86400) {
        $h = (int) floor($diff / 3600);
        return $h . ' hour' . ($h === 1 ? '' : 's') . ' ago';
    }
    if ($diff < 86400 * 7) {
        $d = (int) floor($diff / 86400);
        return $d . ' day' . ($d === 1 ? '' : 's') . ' ago';
    }
    return date('d-m-Y H:i', $ts);
}

function markNotificationRead($notificationId, $userId = null)
{
    ensureNotificationTables();
    $notificationId = (int) $notificationId;
    $userId = $userId !== null ? (int) $userId : (int) ($_SESSION['user_id'] ?? 0);
    if ($notificationId <= 0 || $userId <= 0) {
        return false;
    }
    $conn = getDBConnection();
    $ok = $conn->query(
        'UPDATE notifications SET is_read = 1 WHERE id = ' . (int) $notificationId . ' AND user_id = ' . (int) $userId
    );
    return (bool) $ok;
}

function markAllNotificationsRead($userId = null)
{
    ensureNotificationTables();
    $userId = $userId !== null ? (int) $userId : (int) ($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return false;
    }
    $conn = getDBConnection();
    $ok = $conn->query(
        'UPDATE notifications SET is_read = 1 WHERE user_id = ' . (int) $userId . ' AND is_read = 0'
    );
    return (bool) $ok;
}

/**
 * Notify inquiry person + main admin + parent when a follow-up is added.
 * Primary person = assign_to when set, otherwise inquiry created_by.
 *
 * @return int number of notifications created
 */
function notifyFollowUpAdded(array $inquiryRow, $followUpDate, $followUpTime = '', $actorUserId = 0, $through = '')
{
    $inquiryId = (int) ($inquiryRow['id'] ?? 0);
    if ($inquiryId <= 0) {
        return 0;
    }

    ensureNotificationTables();
    $conn = getDBConnection();

    $actorUserId = (int) $actorUserId;
    $assignTo = (int) ($inquiryRow['assign_to'] ?? 0);
    $inqCreatedBy = (int) ($inquiryRow['created_by'] ?? 0);
    $primaryUserId = $assignTo > 0 ? $assignTo : $inqCreatedBy;
    if ($primaryUserId <= 0) {
        $primaryUserId = $actorUserId;
    }

    $actorName = notificationUserDisplayName($actorUserId, $conn);
    if ($actorName === '') {
        $actorName = 'Someone';
    }
    $primaryName = notificationUserDisplayName($primaryUserId, $conn);
    if ($primaryName === '') {
        $primaryName = 'user';
    }

    $inquiryNo = trim((string) ($inquiryRow['inquiry_no'] ?? ''));
    $custName = trim((string) ($inquiryRow['customer_name'] ?? ''));
    $dateDisplay = $followUpDate !== '' ? date('d-m-Y', strtotime((string) $followUpDate)) : '';
    $timeDisplay = trim((string) $followUpTime) !== '' ? date('h:i A', strtotime((string) $followUpTime)) : '';
    $through = trim((string) $through);

    $tail = ($inquiryNo !== '' ? ' for ' . $inquiryNo : '')
        . ($custName !== '' ? ' (' . $custName . ')' : '')
        . ($dateDisplay !== '' ? ' on ' . $dateDisplay : '')
        . ($timeDisplay !== '' ? ' at ' . $timeDisplay : '')
        . ($through !== '' ? ' via ' . $through : '')
        . '.';

    $link = inquiryNotificationLink($inquiryId, true);
    $isSelfPrimary = ($actorUserId > 0 && $actorUserId === $primaryUserId);

    return notifyUsersAbout($primaryUserId, [
        'type'           => 'follow_up_added',
        'title'          => $isSelfPrimary ? 'Follow-up scheduled' : 'New follow-up added',
        'message'        => ($isSelfPrimary ? 'You' : $actorName) . ' added a follow-up' . $tail,
        'title_others'   => 'New follow-up added',
        'message_others' => $actorName . ' added a follow-up' . $tail
            . ($primaryUserId > 0 ? ' (for ' . $primaryName . ')' : ''),
        'link'           => $link,
        'ref_type'       => 'inquiry',
        'ref_id'         => $inquiryId,
        'created_by'     => $actorUserId,
    ]);
}
