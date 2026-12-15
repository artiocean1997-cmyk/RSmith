<?php
/**
 * AJAX — Customer follow-ups (add / list / response / delete / restore)
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/followup_helper.php';
require_once __DIR__ . '/../includes/customer_helper.php';
require_once __DIR__ . '/../includes/inquiry_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';
require_once __DIR__ . '/../includes/date_helper.php';
require_once __DIR__ . '/../includes/dbsync.php';

requireLogin();

$action = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
$customerId = (int) ($_POST['customer_id'] ?? $_GET['customer_id'] ?? 0);

if ($customerId <= 0) {
    jsonResponse(['ok' => false, 'error' => 'Invalid customer.'], 400);
}

ensureCustomerTables();
syncDatabase(getDBConnection(), false);

$cust = getCustomerRow($customerId);
if (!$cust || !dbIsStatusActive($cust['status'] ?? 0) || !canAccessCustomerRecord($cust)) {
    jsonResponse(['ok' => false, 'error' => 'Customer not found or access denied.'], 403);
}

if ($action === 'add') {
    requireAccess('customers', 'edit');

    $rawDate = trim((string) ($_POST['follow_up_date'] ?? ''));
    $date = $rawDate !== '' ? (parseDateInput($rawDate) ?: $rawDate) : '';
    if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        jsonResponse(['ok' => false, 'error' => 'Valid follow-up date is required.'], 400);
    }

    $followUpDetails = trim((string) ($_POST['follow_up_details'] ?? ''));
    $notes = trim((string) ($_POST['notes'] ?? ''));
    if ($followUpDetails === '' && $notes !== '') {
        $followUpDetails = $notes;
    } elseif ($notes === '' && $followUpDetails !== '') {
        $notes = $followUpDetails;
    }

    $id = addFollowUp([
        'followup_type'        => 'customer',
        'customer_id'          => $customerId,
        'inquiry_id'           => 0,
        'follow_up_date'       => $date,
        'follow_up_time'       => trim((string) ($_POST['follow_up_time'] ?? '')),
        'follow_up_status_id'  => (int) ($_POST['follow_up_status_id'] ?? 0),
        'follow_up_reason_id'  => (int) ($_POST['follow_up_reason_id'] ?? 0),
        'follow_up_through_id' => (int) ($_POST['follow_up_through_id'] ?? 0),
        'follow_up_through'    => trim((string) ($_POST['follow_up_through'] ?? '')),
        'follow_up_details'    => $followUpDetails,
        'inquiry_status_id'    => 0,
        'notes'                => $notes,
        'created_by'           => (int) ($_SESSION['user_id'] ?? 0),
    ]);

    if ($id > 0) {
        jsonResponse([
            'ok'      => true,
            'id'      => $id,
            'message' => 'Follow-up added successfully.',
        ]);
    }
    jsonResponse(['ok' => false, 'error' => 'Failed to add follow-up.'], 500);
}

if ($action === 'list') {
    requireAccess('customers', 'view');
    $fuStatuses = getFollowUpStatuses();
    $rows = getCustomerFollowUps($customerId);
    $canEdit = canAccess('customers', 'edit');
    $html = '';
    if (empty($rows)) {
        $html = '<p class="crm-view-empty">No follow-ups yet.</p>';
    } else {
        $html .= '<div class="table-wrap fu-list-wrap"><table class="data-table fu-list-table">';
        $html .= '<thead><tr><th>No.</th><th>Response</th><th>Date</th><th>Sales Person</th><th>Through</th><th>Detail</th><th>Status</th></tr></thead><tbody>';
        $sr = 0;
        foreach ($rows as $r) {
            $sr++;
            $fId = (int) $r['id'];
            $fDate = $r['follow_up_date'] !== null ? date('d-m-Y', strtotime($r['follow_up_date'])) : '—';
            $fTime = trim((string) ($r['follow_up_time'] ?? ''));
            $fTimeDisplay = $fTime !== '' ? date('h:i A', strtotime($fTime)) : '';
            $dateDetails = $fDate . ($fTimeDisplay !== '' ? ' ' . $fTimeDisplay : '');
            $person = trim((string) ($r['created_by_name'] ?? ''));
            $through = trim((string) ($r['through_name'] ?? ''));
            $detailRaw = trim((string) ($r['follow_up_details'] ?? ''));
            if ($detailRaw === '') {
                $detailRaw = trim((string) ($r['notes'] ?? ''));
            }
            $stId = (int) ($r['follow_up_status_id'] ?? 0);
            $stName = $fuStatuses[$stId] ?? (string) ($r['fu_status_name'] ?? '—');
            $response = trim((string) ($r['response'] ?? ''));
            $hasResponse = $response !== '';

            if ($hasResponse) {
                $responseCell = '<div class="fu-response-text">' . htmlspecialchars($response) . '</div>';
            } elseif ($canEdit) {
                $responseCell = '<button type="button" class="btn-sm btn-primary js-cust-fu-response" data-id="' . $fId
                    . '" data-status-id="' . $stId . '" title="Add Response">'
                    . '<i class="fa-solid fa-reply"></i> Response</button>';
            } else {
                $responseCell = '<span class="crm-cell-empty">—</span>';
            }

            $html .= '<tr>'
                . '<td>' . $sr . '</td>'
                . '<td>' . $responseCell . '</td>'
                . '<td>' . htmlspecialchars($dateDetails) . '</td>'
                . '<td>' . htmlspecialchars($person !== '' ? $person : '—') . '</td>'
                . '<td>' . htmlspecialchars($through !== '' ? $through : '—') . '</td>'
                . '<td>' . ($detailRaw !== '' ? htmlspecialchars($detailRaw) : '<span class="crm-cell-empty">—</span>') . '</td>'
                . '<td>' . htmlspecialchars($stName !== '' ? $stName : '—') . '</td>'
                . '</tr>';
        }
        $html .= '</tbody></table></div>';
    }
    jsonResponse(['ok' => true, 'html' => $html, 'count' => count($rows)]);
}

if ($action === 'add_response') {
    requireAccess('customers', 'edit');
    $fuId = (int) ($_POST['id'] ?? 0);
    if ($fuId <= 0) {
        jsonResponse(['ok' => false, 'error' => 'Invalid follow-up.'], 400);
    }
    $response = trim((string) ($_POST['response'] ?? ''));
    if ($response === '') {
        jsonResponse(['ok' => false, 'error' => 'Response is required.'], 400);
    }
    $followUpAction = trim((string) ($_POST['follow_up_action'] ?? ''));
    $fuStatusId = (int) ($_POST['follow_up_status_id'] ?? 0);
    $userId = (int) ($_SESSION['user_id'] ?? 0);

    if ($followUpAction === 'Next Follow-up' && $fuStatusId <= 0) {
        jsonResponse(['ok' => false, 'error' => 'Follow-Up Status is required for Next Follow-up.'], 400);
    }

    $conn = getDBConnection();
    $escResponse = $conn->real_escape_string($response);
    $escAction = $conn->real_escape_string($followUpAction);
    $typeSql = " AND IFNULL(followup_type, '') = 'customer' AND customer_id = " . (int) $customerId;
    if ($fuStatusId > 0) {
        $ok = $conn->query(
            'UPDATE inquiry_follow_ups
             SET response = \'' . $escResponse . '\', follow_up_action = \'' . $escAction . '\',
                 follow_up_status_id = ' . (int) $fuStatusId . ', response_at = NOW(), response_by = ' . (int) $userId
            . ', updated_by = ' . (int) $userId . '
             WHERE id = ' . (int) $fuId . $typeSql
        );
    } else {
        $ok = $conn->query(
            'UPDATE inquiry_follow_ups
             SET response = \'' . $escResponse . '\', follow_up_action = \'' . $escAction . '\',
                 response_at = NOW(), response_by = ' . (int) $userId . ', updated_by = ' . (int) $userId . '
             WHERE id = ' . (int) $fuId . $typeSql
        );
    }

    jsonResponse([
        'ok' => (bool) $ok,
        'message' => 'Response saved.',
        'follow_up_action' => $followUpAction,
        'follow_up_status_id' => $fuStatusId,
    ]);
}

if ($action === 'delete') {
    requireAccess('customers', 'edit');
    $fuId = (int) ($_POST['id'] ?? 0);
    if ($fuId <= 0) {
        jsonResponse(['ok' => false, 'error' => 'Invalid follow-up.'], 400);
    }
    $ok = deleteFollowUp($fuId, (int) ($_SESSION['user_id'] ?? 0));
    jsonResponse([
        'ok' => (bool) $ok,
        'message' => $ok ? 'Follow-up deleted.' : 'Delete failed.',
    ], $ok ? 200 : 500);
}

jsonResponse(['ok' => false, 'error' => 'Unknown action.'], 400);
