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

function getFollowUps($inquiryId, $limit = 50)
{
    $conn = getDBConnection();
    $inquiryId = (int) $inquiryId;
    if ($inquiryId <= 0) {
        return [];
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
         WHERE f.inquiry_id = " . $inquiryId . " AND f.status = 'active'
         ORDER BY f.follow_up_date DESC, f.follow_up_time DESC, f.id DESC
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

function addFollowUp(array $data)
{
    $conn = getDBConnection();
    $inquiryId = (int) ($data['inquiry_id'] ?? 0);
    $date = trim((string) ($data['follow_up_date'] ?? ''));
    if ($inquiryId <= 0 || $date === '') {
        return 0;
    }

    $time = trim((string) ($data['follow_up_time'] ?? ''));
    $statusId = (int) ($data['follow_up_status_id'] ?? 0);
    $reasonId = (int) ($data['follow_up_reason_id'] ?? 0);
    $throughId = (int) ($data['follow_up_through_id'] ?? 0);
    $throughOpts = getFollowUpThroughOptions();
    $throughRaw = trim((string) ($data['follow_up_through'] ?? ''));
    $throughVal = isset($throughOpts[$throughRaw]) ? $throughOpts[$throughRaw] : '';
    $inqStatusId = (int) ($data['inquiry_status_id'] ?? 0);
    $details = trim((string) ($data['follow_up_details'] ?? ''));
    $notes = trim((string) ($data['notes'] ?? ''));
    if ($details === '' && $notes !== '') {
        $details = $notes;
    } elseif ($notes === '' && $details !== '') {
        $notes = $details;
    }
    $createdBy = (int) ($data['created_by'] ?? 0);

    $reminderAt = null;
    if ($date !== '') {
        $reminderAt = $date . ' ' . ($time !== '' ? $time : '09:00:00');
    }

    $timeSql = $time !== '' ? "'" . $conn->real_escape_string($time) . "'" : 'NULL';
    $reminderSql = $reminderAt !== null && $reminderAt !== ''
        ? "'" . $conn->real_escape_string($reminderAt) . "'"
        : 'NULL';

    $sql = 'INSERT INTO inquiry_follow_ups
         (inquiry_id, follow_up_date, follow_up_time, follow_up_status_id,
          follow_up_reason_id, follow_up_through_id, follow_up_through, follow_up_details,
          inquiry_status_id, notes, reminder_at, created_by, updated_by)
         VALUES ('
        . (int) $inquiryId . ", '"
        . $conn->real_escape_string($date) . "', "
        . $timeSql . ', '
        . (int) $statusId . ', '
        . (int) $reasonId . ', '
        . (int) $throughId . ", '"
        . $conn->real_escape_string($throughVal) . "', '"
        . $conn->real_escape_string($details) . "', "
        . (int) $inqStatusId . ", '"
        . $conn->real_escape_string($notes) . "', "
        . $reminderSql . ', '
        . (int) $createdBy . ', '
        . (int) $createdBy . ')';

    $ok = $conn->query($sql);
    $id = (int) $conn->insert_id;

    if ($ok && $id > 0) {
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

    if (!function_exists('createNotification') || !function_exists('getAdminUserIds')) {
        require_once __DIR__ . '/notification_helper.php';
    }
    if (!function_exists('app_url')) {
        require_once __DIR__ . '/../config/app.php';
    }

    $adminIds = function_exists('getAdminUserIds') ? getAdminUserIds($conn) : [];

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

        if (!function_exists('inquiryNotificationLink')) {
            require_once __DIR__ . '/notification_helper.php';
        }
        $link = inquiryNotificationLink($inquiryId, true);

        // Notify all Admins + inquiry assign_to + inquiry created_by + follow-up creator
        $candidates = $adminIds;
        foreach ([$assignTo, $createdBy, $fuCreatedBy] as $uid) {
            if ($uid > 0) {
                $candidates[] = $uid;
            }
        }
        $candidates = array_values(array_unique(array_map('intval', $candidates)));
        $notifyUsers = [];
        if ($candidates !== []) {
            $idList = implode(',', $candidates);
            $resU = $conn->query("SELECT id FROM users WHERE id IN ({$idList}) AND status = 'active'");
            if ($resU) {
                while ($ur = $resU->fetch_assoc()) {
                    $notifyUsers[] = (int) $ur['id'];
                }
            }
        }

        foreach ($notifyUsers as $uid) {
            createNotification([
                'user_id'    => $uid,
                'type'       => 'follow_up_reminder',
                'title'      => $title,
                'message'    => $message,
                'link'       => $link,
                'ref_type'   => 'inquiry',
                'ref_id'     => $inquiryId,
                'created_by' => $fuCreatedBy,
            ]);
        }

        $count++;
    }
    return $count;
}