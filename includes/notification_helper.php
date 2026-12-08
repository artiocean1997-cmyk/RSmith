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
 * Active admin user ids.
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
         WHERE status = 'active' AND (role_id IS NULL OR role_id = 0)
           AND (employee_id IS NULL OR employee_id = 0)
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
 * Recipients for a new inquiry notification:
 * - All admins
 * - Creator's Reports To (manager)
 * - Assign To user
 * Creator is never notified for their own inquiry.
 *
 * @return int[]
 */
function getNewInquiryNotifyUserIds($createdByUserId, $assignToUserId = 0, $conn = null)
{
    if ($conn === null) {
        $conn = getDBConnection();
    }
    $createdByUserId = (int) $createdByUserId;
    $assignToUserId = (int) $assignToUserId;
    $ids = getAdminUserIds($conn);

    if ($createdByUserId > 0) {
        $st = $conn->query(
            "SELECT reports_to FROM users WHERE id = " . (int) $createdByUserId . " AND status = 'active' LIMIT 1"
        );
        $row = ($st && ($srow = $st->fetch_assoc())) ? $srow : null;
        $managerId = (int) ($row['reports_to'] ?? 0);
        if ($managerId > 0) {
            $ids[] = $managerId;
        }
    }

    if ($assignToUserId > 0) {
        $ids[] = $assignToUserId;
    }

    $ids = array_values(array_unique(array_map('intval', $ids)));
    $out = [];
    foreach ($ids as $uid) {
        if ($uid <= 0 || $uid === $createdByUserId) {
            continue;
        }
        $out[] = $uid;
    }
    return $out;
}

/**
 * When any user adds an inquiry → notify admins + manager + assign-to.
 */
function notifyAdminsNewInquiry($inquiryId, $inquiryNo, $customerName, $createdByUserId, $assignToUserId = 0)
{
    return notifyNewInquiryCreated($inquiryId, $inquiryNo, $customerName, $createdByUserId, $assignToUserId);
}

/**
 * When any person creates an inquiry → push in-app notifications.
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

    $creatorName = '';
    if ($createdByUserId > 0) {
        $st = $conn->query('SELECT full_name, username FROM users WHERE id = ' . (int) $createdByUserId . ' LIMIT 1');
        $urow = ($st && ($u = $st->fetch_assoc())) ? $u : null;
        if ($urow) {
            $creatorName = trim((string) ($urow['full_name'] ?? ''));
            if ($creatorName === '') {
                $creatorName = trim((string) ($urow['username'] ?? ''));
            }
        }
    }
    if ($creatorName === '') {
        $creatorName = 'Someone';
    }

    $inquiryNo = trim((string) $inquiryNo);
    $customerName = trim((string) $customerName);
    $title = 'New inquiry added';
    $message = $creatorName . ' added inquiry'
        . ($inquiryNo !== '' ? ' ' . $inquiryNo : '')
        . ($customerName !== '' ? ' for ' . $customerName : '')
        . '.';

    $link = inquiryNotificationLink($inquiryId, false);

    $count = 0;
    foreach (getNewInquiryNotifyUserIds($createdByUserId, $assignToUserId, $conn) as $uid) {
        $nid = createNotification([
            'user_id'    => $uid,
            'type'       => 'inquiry_added',
            'title'      => $title,
            'message'    => $message,
            'link'       => $link,
            'ref_type'   => 'inquiry',
            'ref_id'     => $inquiryId,
            'created_by' => $createdByUserId,
        ]);
        if ($nid > 0) {
            $count++;
        }
    }
    return $count;
}

/**
 * Notify the person who was assigned an inquiry (create / reassign / transfer).
 * Skips if assignToUserId is empty or same as actor (self-assign).
 *
 * @return int notification id (0 on skip/fail)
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

    // Only notify active users
    $st = $conn->query(
        "SELECT id FROM users WHERE id = " . (int) $assignToUserId . " AND status = 'active' LIMIT 1"
    );
    $exists = (bool) ($st && $st->fetch_assoc());
    if (!$exists) {
        return 0;
    }

    $actorName = '';
    if ($assignedByUserId > 0) {
        $st = $conn->query('SELECT full_name, username FROM users WHERE id = ' . (int) $assignedByUserId . ' LIMIT 1');
        $urow = ($st && ($u = $st->fetch_assoc())) ? $u : null;
        if ($urow) {
            $actorName = trim((string) ($urow['full_name'] ?? ''));
            if ($actorName === '') {
                $actorName = trim((string) ($urow['username'] ?? ''));
            }
        }
    }
    if ($actorName === '') {
        $actorName = 'Admin';
    }

    $inquiryNo = trim((string) $inquiryNo);
    $customerName = trim((string) $customerName);
    $extraNote = trim((string) $extraNote);

    $title = 'Inquiry assigned to you';
    $message = $actorName . ' assigned inquiry'
        . ($inquiryNo !== '' ? ' ' . $inquiryNo : '')
        . ($customerName !== '' ? ' (' . $customerName . ')' : '')
        . ' to you.'
        . ($extraNote !== '' ? ' ' . $extraNote : '');

    $link = inquiryNotificationLink($inquiryId, false);

    return createNotification([
        'user_id'    => $assignToUserId,
        'type'       => 'inquiry_assigned',
        'title'      => $title,
        'message'    => $message,
        'link'       => $link,
        'ref_type'   => 'inquiry',
        'ref_id'     => $inquiryId,
        'created_by' => $assignedByUserId,
    ]);
}

/**
 * Bulk transfer: one summary notification to the receiving user.
 *
 * @return int notification id (0 on skip/fail)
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

    $actorName = '';
    if ($assignedByUserId > 0) {
        $conn = getDBConnection();
        $st = $conn->query('SELECT full_name, username FROM users WHERE id = ' . (int) $assignedByUserId . ' LIMIT 1');
        $urow = ($st && ($u = $st->fetch_assoc())) ? $u : null;
        if ($urow) {
            $actorName = trim((string) ($urow['full_name'] ?? ''));
            if ($actorName === '') {
                $actorName = trim((string) ($urow['username'] ?? ''));
            }
        }
    }
    if ($actorName === '') {
        $actorName = 'Admin';
    }

    if (!function_exists('app_url')) {
        require_once __DIR__ . '/../config/app.php';
    }

    $title = 'Inquiries assigned to you';
    $message = $actorName . ' transferred ' . $count . ' inquir'
        . ($count === 1 ? 'y' : 'ies')
        . ' to you.'
        . ($batchId !== '' ? ' Batch: ' . $batchId : '');

    return createNotification([
        'user_id'    => $toUserId,
        'type'       => 'inquiry_assigned',
        'title'      => $title,
        'message'    => $message,
        'link'       => app_url('inquiry/index.php'),
        'ref_type'   => 'inquiry_transfer',
        'ref_id'     => 0,
        'created_by' => $assignedByUserId,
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
 * Notify Admins + Inquiry Assign To / Creator + Actor when a follow-up is added.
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

    $actorName = '';
    if ($actorUserId > 0) {
        $st = $conn->query('SELECT full_name, username FROM users WHERE id = ' . (int) $actorUserId . ' LIMIT 1');
        $urow = ($st && ($u = $st->fetch_assoc())) ? $u : null;
        if ($urow) {
            $actorName = trim((string) ($urow['full_name'] ?? ''));
            if ($actorName === '') {
                $actorName = trim((string) ($urow['username'] ?? ''));
            }
        }
    }
    if ($actorName === '') {
        $actorName = 'Someone';
    }

    $candidates = getAdminUserIds($conn);
    foreach ([$assignTo, $inqCreatedBy, $actorUserId] as $uid) {
        if ($uid > 0) {
            $candidates[] = $uid;
        }
    }
    $candidates = array_values(array_unique(array_map('intval', $candidates)));
    if ($candidates === []) {
        return 0;
    }

    // Filter to active users only
    $idList = implode(',', array_map('intval', $candidates));
    $resUsers = $conn->query("SELECT id FROM users WHERE id IN ({$idList}) AND status = 'active'");
    $recipients = [];
    if ($resUsers) {
        while ($r = $resUsers->fetch_assoc()) {
            $recipients[] = (int) $r['id'];
        }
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

    $count = 0;
    foreach ($recipients as $uid) {
        $isSelf = ($actorUserId > 0 && $uid === $actorUserId);
        $nid = createNotification([
            'user_id'    => $uid,
            'type'       => 'follow_up_added',
            'title'      => $isSelf ? 'Follow-up scheduled' : 'New follow-up added',
            'message'    => ($isSelf ? 'You' : $actorName) . ' added a follow-up' . $tail,
            'link'       => $link,
            'ref_type'   => 'inquiry',
            'ref_id'     => $inquiryId,
            'created_by' => $actorUserId,
        ]);
        if ($nid > 0) {
            $count++;
        }
    }
    return $count;
}
