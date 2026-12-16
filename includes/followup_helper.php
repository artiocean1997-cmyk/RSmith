<?php
/**
 * Follow-Up helper — CRUD + reminder notifications
 */

function getFollowUpThroughOptions()
{
    return [
        'Call'  => 'Call',
        'SMS'   => 'SMS',
        'Email' => 'Email',
    ];
}

function normalizeFollowupType($type)
{
    $type = strtolower(trim((string) $type));
    return $type === 'customer' ? 'customer' : 'inquiry';
}

function getFollowUps($inquiryId, $limit = 50)
{
    $conn = getDBConnection();
    $inquiryId = (int) $inquiryId;
    if ($inquiryId <= 0) {
        return [];
    }
    $typeSql = " AND (IFNULL(f.followup_type, 'inquiry') = 'inquiry')";
    $cols = dbTableColumns($conn, 'inquiry_follow_ups');
    if (!in_array('followup_type', $cols, true)) {
        $typeSql = '';
    }
    $res = $conn->query(
        "SELECT f.*,
                u.full_name AS created_by_name,
                fs.name AS fu_status_name,
                ins.name AS inq_status_name,
                fr.name AS reason_name,
                COALESCE(NULLIF(f.follow_up_through, ''), ft.name) AS through_name
         FROM inquiry_follow_ups f
         LEFT JOIN users u ON u.id = f.created_by
         LEFT JOIN master_follow_up_statuses fs ON fs.id = f.follow_up_status_id AND fs.status = 'active'
         LEFT JOIN master_inquiry_statuses ins ON ins.id = f.inquiry_status_id AND ins.status = 'active'
         LEFT JOIN master_follow_up_reasons fr ON fr.id = f.follow_up_reason_id AND fr.status = 'active'
         LEFT JOIN master_follow_up_through ft ON ft.id = f.follow_up_through_id AND ft.status = 'active'
         WHERE f.inquiry_id = " . $inquiryId . " AND f.status = 'active'" . $typeSql . "
         ORDER BY f.id DESC
         LIMIT " . max(1, (int) $limit)
    );
    $rows = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function getCustomerFollowUps($customerId, $limit = 50)
{
    $conn = getDBConnection();
    $customerId = (int) $customerId;
    if ($customerId <= 0) {
        return [];
    }
    $cols = dbTableColumns($conn, 'inquiry_follow_ups');
    if (!in_array('customer_id', $cols, true)) {
        return [];
    }
    $res = $conn->query(
        "SELECT f.*,
                u.full_name AS created_by_name,
                fs.name AS fu_status_name,
                fr.name AS reason_name,
                COALESCE(NULLIF(f.follow_up_through, ''), ft.name) AS through_name
         FROM inquiry_follow_ups f
         LEFT JOIN users u ON u.id = f.created_by
         LEFT JOIN master_follow_up_statuses fs ON fs.id = f.follow_up_status_id AND fs.status = 'active'
         LEFT JOIN master_follow_up_reasons fr ON fr.id = f.follow_up_reason_id AND fr.status = 'active'
         LEFT JOIN master_follow_up_through ft ON ft.id = f.follow_up_through_id AND ft.status = 'active'
         WHERE f.customer_id = " . $customerId . "
           AND IFNULL(f.followup_type, '') = 'customer'
           AND f.status = 'active'
         ORDER BY f.id DESC
         LIMIT " . max(1, (int) $limit)
    );
    $rows = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

/**
 * Alias used by inquiry save / older callers.
 */
function saveFollowUp(array $data)
{
    return addFollowUp($data);
}

function addFollowUp(array $data)
{
    $conn = getDBConnection();
    $followupType = normalizeFollowupType($data['followup_type'] ?? 'inquiry');
    $inquiryId = (int) ($data['inquiry_id'] ?? 0);
    $customerId = (int) ($data['customer_id'] ?? 0);
    $date = trim((string) ($data['follow_up_date'] ?? ''));
    if ($date === '') {
        return 0;
    }
    if ($followupType === 'customer') {
        if ($customerId <= 0) {
            return 0;
        }
        $inquiryId = 0;
    } elseif ($inquiryId <= 0) {
        return 0;
    }

    $time = trim((string) ($data['follow_up_time'] ?? ''));
    $statusId = (int) ($data['follow_up_status_id'] ?? 0);
    $reasonId = (int) ($data['follow_up_reason_id'] ?? 0);
    $throughId = (int) ($data['follow_up_through_id'] ?? 0);
    $throughOpts = getFollowUpThroughOptions();
    $throughRaw = trim((string) ($data['follow_up_through'] ?? ($data['through'] ?? '')));
    $throughVal = isset($throughOpts[$throughRaw]) ? $throughOpts[$throughRaw] : $throughRaw;
    $inqStatusId = $followupType === 'customer' ? 0 : (int) ($data['inquiry_status_id'] ?? 0);
    $details = trim((string) ($data['follow_up_details'] ?? ($data['details'] ?? '')));
    $notes = trim((string) ($data['notes'] ?? ''));
    if ($details === '' && $notes !== '') {
        $details = $notes;
    } elseif ($notes === '' && $details !== '') {
        $notes = $details;
    }
    $createdBy = (int) ($data['created_by'] ?? 0);
    $platform = function_exists('normalizeApiPlatform')
        ? normalizeApiPlatform($data['platform'] ?? 'web')
        : trim((string) ($data['platform'] ?? 'web'));

    $reminderAt = null;
    if ($date !== '') {
        $reminderAt = $date . ' ' . ($time !== '' ? $time : '09:00:00');
    }

    $timeSql = $time !== '' ? "'" . $conn->real_escape_string($time) . "'" : 'NULL';
    $reminderSql = $reminderAt !== null && $reminderAt !== ''
        ? "'" . $conn->real_escape_string($reminderAt) . "'"
        : 'NULL';

    $cols = dbTableColumns($conn, 'inquiry_follow_ups');
    $hasType = in_array('followup_type', $cols, true);
    $hasCustomer = in_array('customer_id', $cols, true);
    $hasPlatform = in_array('platform', $cols, true);

    $colList = [];
    $valList = [];
    if ($hasType) {
        $colList[] = 'followup_type';
        $valList[] = "'" . $conn->real_escape_string($followupType) . "'";
    }
    $colList[] = 'inquiry_id';
    $valList[] = (string) (int) $inquiryId;
    if ($hasCustomer) {
        $colList[] = 'customer_id';
        $valList[] = (string) (int) $customerId;
    }
    $colList = array_merge($colList, [
        'follow_up_date', 'follow_up_time', 'follow_up_status_id',
        'follow_up_reason_id', 'follow_up_through_id', 'follow_up_through', 'follow_up_details',
        'inquiry_status_id', 'notes', 'reminder_at', 'status', 'created_by', 'updated_by',
    ]);
    $valList = array_merge($valList, [
        "'" . $conn->real_escape_string($date) . "'",
        $timeSql,
        (string) (int) $statusId,
        (string) (int) $reasonId,
        (string) (int) $throughId,
        "'" . $conn->real_escape_string($throughVal) . "'",
        "'" . $conn->real_escape_string($details) . "'",
        (string) (int) $inqStatusId,
        "'" . $conn->real_escape_string($notes) . "'",
        $reminderSql,
        "'active'",
        (string) (int) $createdBy,
        (string) (int) $createdBy,
    ]);
    if ($hasPlatform) {
        $colList[] = 'platform';
        $valList[] = "'" . $conn->real_escape_string($platform) . "'";
    }

    $sql = 'INSERT INTO inquiry_follow_ups (' . implode(', ', $colList) . ') VALUES (' . implode(', ', $valList) . ')';
    $ok = $conn->query($sql);
    $id = (int) $conn->insert_id;

    if ($ok && $id > 0 && $followupType === 'inquiry' && $inquiryId > 0) {
        $fromStatusId = 0;
        if ($inqStatusId > 0) {
            $cur = $conn->query('SELECT inquiry_status_id FROM inquiries WHERE id = ' . (int) $inquiryId . ' LIMIT 1');
            if ($cur && ($cr = $cur->fetch_assoc())) {
                $fromStatusId = (int) ($cr['inquiry_status_id'] ?? 0);
            }
        }
        $sets = [
            "follow_up_date = '" . $conn->real_escape_string($date) . "'",
            'updated_by = ' . (int) $createdBy,
        ];
        if ($statusId > 0) {
            $sets[] = 'follow_up_status_id = ' . (int) $statusId;
        }
        if ($inqStatusId > 0) {
            $sets[] = 'inquiry_status_id = ' . (int) $inqStatusId;
        }
        $conn->query('UPDATE inquiries SET ' . implode(', ', $sets) . ' WHERE id = ' . (int) $inquiryId);
        if ($inqStatusId > 0) {
            if (!function_exists('logInquiryStatusHistory')) {
                require_once __DIR__ . '/inquiry_helper.php';
            }
            logInquiryStatusHistory($inquiryId, $fromStatusId, $inqStatusId, $createdBy, $conn);
        }
    }

    return $ok ? $id : 0;
}

function deleteFollowUp($id, $userId = 0)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $userId = (int) $userId;
    if ($id <= 0) {
        return false;
    }
    if ($userId <= 0 && function_exists('auditUserId')) {
        $userId = (int) auditUserId();
    }
    $ok = $conn->query(
        "UPDATE inquiry_follow_ups
         SET status = 'inactive', deleted_at = NOW(), deleted_by = " . (int) $userId
        . ', updated_by = ' . (int) $userId . '
         WHERE id = ' . (int) $id . " AND status = 'active'"
    );
    $n = $conn->affected_rows;
    return $ok && $n > 0;
}

/**
 * Restore soft-deleted follow-up (admin / delete permission)
 */
function restoreFollowUp($id, $userId = 0)
{
    $conn = getDBConnection();
    $id = (int) $id;
    $userId = (int) $userId;
    if ($id <= 0) {
        return false;
    }
    if ($userId <= 0 && function_exists('auditUserId')) {
        $userId = (int) auditUserId();
    }
    $ok = $conn->query(
        "UPDATE inquiry_follow_ups
         SET status = 'active', deleted_at = NULL, deleted_by = 0, updated_by = " . (int) $userId . '
         WHERE id = ' . (int) $id . " AND status = 'inactive'"
    );
    $n = $conn->affected_rows;
    return $ok && $n > 0;
}

/**
 * Check for due follow-ups and create reminder notifications.
 * Call this on page load (dashboard/header) — idempotent via reminder_sent flag.
 */
function processFollowUpReminders()
{
    $conn = getDBConnection();
    $now = date('Y-m-d H:i:s');

    $res = $conn->query(
        "SELECT f.id, f.inquiry_id, f.follow_up_date, f.follow_up_time, f.follow_up_details, f.notes,
                f.follow_up_through, f.created_by AS fu_created_by,
                i.inquiry_no, i.customer_name, i.assign_to, i.created_by
         FROM inquiry_follow_ups f
         JOIN inquiries i ON i.id = f.inquiry_id AND i.status = 'active'
         WHERE f.status = 'active'
           AND f.reminder_sent = 0
           AND f.reminder_at IS NOT NULL
           AND f.reminder_at <= '{$conn->real_escape_string($now)}'
         ORDER BY f.reminder_at ASC
         LIMIT 50"
    );
    if (!$res) {
        return 0;
    }

    if (!function_exists('notifyUsersAbout') || !function_exists('inquiryNotificationLink')) {
        require_once __DIR__ . '/notification_helper.php';
    }
    if (!function_exists('app_url')) {
        require_once __DIR__ . '/../config/app.php';
    }

    $count = 0;
    while ($row = $res->fetch_assoc()) {
        $fuId = (int) $row['id'];
        // Claim row atomically so concurrent 1s polls never send duplicate reminders
        $claim = $conn->query(
            'UPDATE inquiry_follow_ups SET reminder_sent = 1 WHERE id = ' . (int) $fuId . ' AND reminder_sent = 0'
        );
        if ($claim) {
            $claimed = $conn->affected_rows > 0;
            if (!$claimed) {
                continue;
            }
        }

        $inquiryId = (int) $row['inquiry_id'];
        $inquiryNo = trim((string) ($row['inquiry_no'] ?? ''));
        $custName = trim((string) ($row['customer_name'] ?? ''));
        $assignTo = (int) ($row['assign_to'] ?? 0);
        $createdBy = (int) ($row['created_by'] ?? 0);
        $fuCreatedBy = (int) ($row['fu_created_by'] ?? 0);
        $fuDate = (string) ($row['follow_up_date'] ?? '');
        $fuTime = trim((string) ($row['follow_up_time'] ?? ''));
        $through = trim((string) ($row['follow_up_through'] ?? ''));
        $notes = trim((string) ($row['follow_up_details'] ?? ''));
        if ($notes === '') {
            $notes = trim((string) ($row['notes'] ?? ''));
        }

        // Person = assign_to, else inquiry creator, else follow-up creator
        $primaryUserId = $assignTo > 0 ? $assignTo : ($createdBy > 0 ? $createdBy : $fuCreatedBy);

        $dateDisplay = $fuDate !== '' ? date('d-m-Y', strtotime($fuDate)) : '';
        $timeDisplay = $fuTime !== '' ? date('h:i A', strtotime($fuTime)) : '';

        $title = 'Follow-up reminder';
        $message = 'Follow-up due'
            . ($inquiryNo !== '' ? ' for ' . $inquiryNo : '')
            . ($custName !== '' ? ' (' . $custName . ')' : '')
            . ($dateDisplay !== '' ? ' on ' . $dateDisplay : '')
            . ($timeDisplay !== '' ? ' at ' . $timeDisplay : '')
            . ($through !== '' ? ' via ' . $through : '')
            . '.';
        if ($notes !== '') {
            $message .= ' Note: ' . mb_substr($notes, 0, 100);
        }

        $link = inquiryNotificationLink($inquiryId, true);
        $primaryName = function_exists('notificationUserDisplayName')
            ? notificationUserDisplayName($primaryUserId, $conn)
            : '';

        notifyUsersAbout($primaryUserId, [
            'type'           => 'follow_up_reminder',
            'title'          => $title,
            'message'        => $message,
            'title_others'   => $title,
            'message_others' => $message . ($primaryName !== '' ? ' (for ' . $primaryName . ')' : ''),
            'link'           => $link,
            'ref_type'       => 'inquiry',
            'ref_id'         => $inquiryId,
            'created_by'     => $fuCreatedBy,
        ]);

        $count++;
    }
    return $count;
}