<?php
/**
 * Follow-Ups — Inquiry + Customer follow-up list (collapsible filters)
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dbsync.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/inquiry_helper.php';
require_once __DIR__ . '/../includes/customer_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';
require_once __DIR__ . '/../includes/followup_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';

requireLogin();
$canViewInq = canAccess('inquiry', 'view');
$canViewCust = canAccess('customers', 'view');
if (!$canViewInq && !$canViewCust) {
    requireAccess('inquiry', 'view');
}
ensureInquiryTables();
ensureCustomerTables();
syncDatabase(getDBConnection(), false);

$pageTitle = 'Follow-Ups';
$extraCss = [
    'https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css',
];
$useSidebar = true;
$sidebarActive = 'followups';

require_once __DIR__ . '/../includes/header.php';

$conn = getDBConnection();
$userId = (int) ($_SESSION['user_id'] ?? 0);
$isAdm = isAdmin();
$canEditInq = canAccess('inquiry', 'edit');
$canEditCust = canAccess('customers', 'edit');
$canEdit = $canEditInq || $canEditCust;
$canDelete = canAccess('inquiry', 'delete') || canAccess('customers', 'delete');

$inqStatuses = getActiveMasterRows('inquiry_statuses', 'sort_order ASC, name ASC');
$fuStatuses = getActiveMasterRows('follow_up_statuses', 'sort_order ASC, name ASC');
$fuStatusOptions = getFollowUpStatuses();
$inqStatusOptions = getInquiryStatuses();
$fuReasons = getMasterSelectOptions('follow_up_reasons', 'sort_order ASC, name ASC');
$fuThrough = getFollowUpThroughOptions();

// Filter params
$filterStatus = trim($_GET['status'] ?? 'upcoming');
$filterType = strtolower(trim((string) ($_GET['followup_type'] ?? 'all')));
if (!in_array($filterType, ['all', 'inquiry', 'customer'], true)) {
    $filterType = 'all';
}
$filterInqStatusId = (int) ($_GET['inq_status_id'] ?? 0);
$filterFuStatusId = (int) ($_GET['fu_status_id'] ?? 0);
$recordStatus = apiNormalizeRecordStatusFilter($_GET['record_status'] ?? 'active');
if (!$canDelete && $recordStatus !== 'active') {
    $recordStatus = 'active';
}

$today = date('Y-m-d');
$todayEsc = $conn->real_escape_string($today);

$typeExpr = "IFNULL(NULLIF(TRIM(f.followup_type), ''), 'inquiry')";

$where = [];
if ($recordStatus === 'active') {
    $where[] = "f.status = 'active'";
} elseif ($recordStatus === 'inactive') {
    $where[] = "f.status = 'inactive'";
}

if ($recordStatus !== 'inactive') {
    if ($filterStatus === 'upcoming') {
        $where[] = "f.follow_up_date >= '" . $todayEsc . "'";
    } elseif ($filterStatus === 'overdue') {
        $where[] = "f.follow_up_date < '" . $todayEsc . "'";
    } elseif ($filterStatus === 'today') {
        $where[] = "f.follow_up_date = '" . $todayEsc . "'";
    }
}

if ($filterType === 'inquiry') {
    $where[] = $typeExpr . " = 'inquiry'";
} elseif ($filterType === 'customer') {
    $where[] = $typeExpr . " = 'customer'";
}

if ($filterInqStatusId > 0) {
    $where[] = '(' . $typeExpr . " = 'inquiry' AND COALESCE(NULLIF(f.inquiry_status_id, 0), i.inquiry_status_id) = "
        . (int) $filterInqStatusId . ')';
}

if ($filterFuStatusId > 0) {
    $where[] = 'f.follow_up_status_id = ' . (int) $filterFuStatusId;
}

// Parent record must exist + module visibility
$parentParts = [];
if ($canViewInq && $filterType !== 'customer') {
    $inqAccess = "i.id IS NOT NULL AND i.status = 'active'";
    if (!$isAdm) {
        $inqAccess .= ' AND (i.assign_to = ' . (int) $userId . ' OR i.created_by = ' . (int) $userId . ')';
    }
    $parentParts[] = '(' . $typeExpr . " = 'inquiry' AND " . $inqAccess . ')';
}
if ($canViewCust && $filterType !== 'inquiry') {
    $custAccess = "c.id IS NOT NULL AND c.status = 'active'";
    if (!$isAdm && function_exists('teamScopeSql')) {
        $custAccess .= ' AND ' . teamScopeSql('c.created_by');
    } elseif (!$isAdm) {
        $custAccess .= ' AND c.created_by = ' . (int) $userId;
    }
    $parentParts[] = '(' . $typeExpr . " = 'customer' AND " . $custAccess . ')';
}
if (empty($parentParts)) {
    $where[] = '1=0';
} else {
    $where[] = '(' . implode(' OR ', $parentParts) . ')';
}

$sql = "SELECT f.*,
               {$typeExpr} AS followup_type_norm,
               CASE WHEN {$typeExpr} = 'customer' THEN c.customer_code ELSE i.inquiry_no END AS ref_no,
               CASE WHEN {$typeExpr} = 'customer' THEN DATE(c.created_at) ELSE i.inquiry_date END AS ref_date,
               CASE WHEN {$typeExpr} = 'customer' THEN c.customer_name ELSE i.customer_name END AS customer_name,
               CASE WHEN {$typeExpr} = 'customer' THEN c.company_name ELSE i.company_name END AS company_name,
               CASE WHEN {$typeExpr} = 'customer' THEN c.phone ELSE i.phone END AS phone,
               CASE WHEN {$typeExpr} = 'customer' THEN c.whatsapp ELSE i.whatsapp END AS whatsapp,
               CASE WHEN {$typeExpr} = 'customer' THEN 0 ELSE i.assign_to END AS assign_to,
               CASE WHEN {$typeExpr} = 'customer' THEN 0 ELSE i.inquiry_status_id END AS inq_current_status_id,
               fs.name AS fu_status_name, fs.color AS fu_status_color,
               CASE WHEN {$typeExpr} = 'customer' THEN 0
                    ELSE COALESCE(NULLIF(f.inquiry_status_id, 0), i.inquiry_status_id) END AS eff_inq_status_id,
               ins.name AS inq_status_name,
               fr.name AS reason_name,
               COALESCE(NULLIF(f.follow_up_through, ''), ft.name) AS through_name,
               CASE WHEN {$typeExpr} = 'customer' THEN
                    COALESCE(NULLIF(TRIM(uc.full_name), ''), NULLIF(TRIM(uc.username), ''), '')
                    ELSE COALESCE(NULLIF(TRIM(ua.full_name), ''), NULLIF(TRIM(ua.username), ''),
                         NULLIF(TRIM(uc.full_name), ''), NULLIF(TRIM(uc.username), ''), '')
               END AS team_person_name,
               COALESCE(NULLIF(TRIM(uc.full_name), ''), NULLIF(TRIM(uc.username), ''), '') AS created_by_name
        FROM inquiry_follow_ups f
        LEFT JOIN inquiries i ON i.id = f.inquiry_id AND {$typeExpr} = 'inquiry'
        LEFT JOIN customers c ON c.id = f.customer_id AND {$typeExpr} = 'customer'
        LEFT JOIN master_follow_up_statuses fs ON fs.id = f.follow_up_status_id AND fs.status = 'active'
        LEFT JOIN master_inquiry_statuses ins ON ins.id = COALESCE(NULLIF(f.inquiry_status_id, 0), i.inquiry_status_id) AND ins.status = 'active'
        LEFT JOIN master_follow_up_reasons fr ON fr.id = f.follow_up_reason_id AND fr.status = 'active'
        LEFT JOIN master_follow_up_through ft ON ft.id = f.follow_up_through_id AND ft.status = 'active'
        LEFT JOIN users ua ON ua.id = i.assign_to
        LEFT JOIN users uc ON uc.id = f.created_by
        WHERE " . implode(' AND ', $where) . "
        ORDER BY f.id DESC
        LIMIT 500";

$res = $conn->query($sql);
$rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];

$msg = trim((string) ($_GET['msg'] ?? ''));
$toastMsg = '';
if ($msg === 'restored') {
    $toastMsg = 'Follow-up restored successfully.';
} elseif ($msg === 'error') {
    $toastMsg = 'Restore failed.';
}

/**
 * Format datetime for FD / CD / RD display.
 */
function fuListFormatDt($date, $time = '')
{
    $date = trim((string) $date);
    if ($date === '' || $date === '0000-00-00' || $date === '0000-00-00 00:00:00') {
        return '';
    }
    $time = trim((string) $time);
    $ts = false;
    if (strpos($date, ' ') !== false) {
        $ts = strtotime($date);
    } elseif ($time !== '') {
        $ts = strtotime($date . ' ' . $time);
    } else {
        $ts = strtotime($date);
    }
    if ($ts === false || $ts <= 0) {
        return '';
    }
    return date('d-m-Y h:i A', $ts);
}
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
        </a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('fuFilterToggle', 'fuFilterCard'); ?>
        </div>
    </div>

    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--brand">
                <i class="fa-solid fa-clock-rotate-left"></i>
            </div>
            <div>
                <h1>Follow-Ups</h1>
                <p>Inquiry &amp; Customer follow-up list</p>
            </div>
        </div>
    </div>

    <?php
    $hasActiveFilters = ($filterStatus !== 'upcoming')
        || ($filterType !== 'all')
        || $filterInqStatusId > 0
        || $filterFuStatusId > 0
        || ($canDelete && $recordStatus !== 'active');
    ?>
    <div class="data-card data-card-pad crm-filter-card" id="fuFilterCard"<?php echo $hasActiveFilters ? '' : ' hidden'; ?>>
        <form method="get" class="crm-filter-bar" id="fuFilterForm" autocomplete="off">
            <div class="crm-row">
                <?php if ($canDelete): ?>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_record_status">Status</label>
                        <select id="flt_record_status" name="record_status" class="form-control">
                            <option value="all" <?php echo $recordStatus === 'all' ? 'selected' : ''; ?>>All</option>
                            <option value="active" <?php echo $recordStatus === 'active' ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo $recordStatus === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                </div>
                <?php else: ?>
                <input type="hidden" name="record_status" value="active">
                <?php endif; ?>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_followup_type">Type</label>
                        <select id="flt_followup_type" name="followup_type" class="form-control" data-reset-value="all">
                            <option value="all" <?php echo $filterType === 'all' ? 'selected' : ''; ?>>All</option>
                            <option value="inquiry" <?php echo $filterType === 'inquiry' ? 'selected' : ''; ?>>Inquiry</option>
                            <option value="customer" <?php echo $filterType === 'customer' ? 'selected' : ''; ?>>Customer</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_status">Period</label>
                        <select id="flt_status" name="status" class="form-control" data-reset-value="upcoming">
                            <option value="all" <?php echo $filterStatus === 'all' ? 'selected' : ''; ?>>All</option>
                            <option value="today" <?php echo $filterStatus === 'today' ? 'selected' : ''; ?>>Today</option>
                            <option value="upcoming" <?php echo $filterStatus === 'upcoming' ? 'selected' : ''; ?>>Upcoming</option>
                            <option value="overdue" <?php echo $filterStatus === 'overdue' ? 'selected' : ''; ?>>Overdue</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_inq_status_id">Inquiry Status</label>
                        <select id="flt_inq_status_id" name="inq_status_id" class="form-control">
                            <option value="">All</option>
                            <?php foreach ($inqStatuses as $is): ?>
                            <option value="<?php echo (int) $is['id']; ?>" <?php echo $filterInqStatusId === (int) $is['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($is['name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_fu_status_id">Follow-Up Status</label>
                        <select id="flt_fu_status_id" name="fu_status_id" class="form-control">
                            <option value="">All</option>
                            <?php foreach ($fuStatuses as $fs): ?>
                            <option value="<?php echo (int) $fs['id']; ?>" <?php echo $filterFuStatusId === (int) $fs['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($fs['name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3 crm-filter-actions">
                    <button type="submit" class="btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                    <button type="button" class="btn-secondary" id="fuFilterReset"><i class="fa-solid fa-rotate-left"></i> Reset</button>
                </div>
            </div>
        </form>
    </div>

    <div class="data-card data-card-pad">
        <div class="table-wrap">
            <table class="display data-table crm-dt-table fu-board-table w-full" id="followupsTable">
                <thead>
                    <tr>
                        <th class="fu-th-type">Type</th>
                        <th class="fu-th-inq">Ref / Response</th>
                        <th>Inquiry Status</th>
                        <th>Followup Status</th>
                        <th>Team Person</th>
                        <th>Customer</th>
                        <th>Through</th>
                        <th>Detail</th>
                        <th class="fu-th-dt">Date &amp; Time</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r):
                        $fuDate = (string) ($r['follow_up_date'] ?? '');
                        $fuTime = (string) ($r['follow_up_time'] ?? '');
                        $isToday = ($fuDate === $today);
                        $isOverdue = ($fuDate !== '' && $fuDate < $today);
                        $rowClass = $isToday ? 'fu-row-today' : ($isOverdue ? 'fu-row-overdue' : '');

                        $fuType = strtolower(trim((string) ($r['followup_type_norm'] ?? $r['followup_type'] ?? 'inquiry')));
                        if ($fuType !== 'customer') {
                            $fuType = 'inquiry';
                        }
                        $inqId = (int) ($r['inquiry_id'] ?? 0);
                        $custId = (int) ($r['customer_id'] ?? 0);
                        $fuId = (int) ($r['id'] ?? 0);
                        $inqStId = (int) ($r['eff_inq_status_id'] ?? 0);
                        $stId = (int) ($r['follow_up_status_id'] ?? 0);
                        $refNo = trim((string) ($r['ref_no'] ?? ''));
                        $refDateRaw = trim((string) ($r['ref_date'] ?? ''));
                        $refDateDisp = '';
                        if ($refDateRaw !== '' && $refDateRaw !== '0000-00-00') {
                            $tsRef = strtotime($refDateRaw);
                            $refDateDisp = $tsRef ? date('d-m-Y', $tsRef) : $refDateRaw;
                        }
                        $custName = trim((string) ($r['customer_name'] ?? ''));
                        $compShow = trim((string) ($r['company_name'] ?? ''));
                        $phone = trim((string) ($r['phone'] ?? ''));
                        $whatsapp = trim((string) ($r['whatsapp'] ?? ''));
                        if ($phone === '') {
                            $phone = $whatsapp;
                        }
                        $inqCurrentStatusId = (int) ($r['inq_current_status_id'] ?? 0);
                        $rowCanEdit = ($fuType === 'customer') ? $canEditCust : $canEditInq;

                        $teamName = trim((string) ($r['team_person_name'] ?? ''));
                        if ($teamName === '') {
                            $teamName = trim((string) ($r['created_by_name'] ?? ''));
                        }

                        $through = trim((string) ($r['through_name'] ?? ''));
                        $detShow = trim((string) ($r['follow_up_details'] ?? ''));
                        if ($detShow === '') {
                            $detShow = trim((string) ($r['notes'] ?? ''));
                        }

                        $responseText = trim((string) ($r['response'] ?? ''));
                        $hasResponse = $responseText !== '';
                        $fdDisplay = fuListFormatDt($fuDate, $fuTime);
                        $cdDisplay = fuListFormatDt((string) ($r['created_at'] ?? ''));
                        $rdDisplay = fuListFormatDt((string) ($r['response_at'] ?? ''));

                        if ($fuType === 'customer') {
                            $refUrl = app_url('customers/view.php?id=' . $custId);
                            $refLabel = $refNo !== '' ? $refNo : ('#' . $custId);
                        } else {
                            $refUrl = app_url('inquiry/view.php?id=' . $inqId);
                            $refLabel = $refNo !== '' ? $refNo : ('#' . $inqId);
                        }
                    ?>
                    <tr class="<?php echo $rowClass; ?>"
                        data-followup-type="<?php echo htmlspecialchars($fuType); ?>"
                        data-inquiry-id="<?php echo $inqId; ?>"
                        data-customer-id="<?php echo $custId; ?>"
                        data-fu-id="<?php echo $fuId; ?>"
                        data-status-id="<?php echo $stId; ?>"
                        data-inquiry-status-id="<?php echo $inqCurrentStatusId; ?>"
                        data-inquiry-no="<?php echo htmlspecialchars($refNo); ?>"
                        data-inquiry-date="<?php echo htmlspecialchars($refDateDisp); ?>"
                        data-customer="<?php echo htmlspecialchars($custName); ?>"
                        data-company="<?php echo htmlspecialchars($compShow); ?>"
                        data-phone="<?php echo htmlspecialchars($phone); ?>"
                        data-whatsapp="<?php echo htmlspecialchars($whatsapp); ?>">
                        <td class="fu-col-type">
                            <?php if ($fuType === 'customer'): ?>
                                <span class="fu-type-badge is-customer">Customer</span>
                            <?php else: ?>
                                <span class="fu-type-badge is-inquiry">Inquiry</span>
                            <?php endif; ?>
                        </td>
                        <td class="fu-col-inq">
                            <div class="fu-inq-stack">
                                <a href="<?php echo htmlspecialchars($refUrl); ?>" class="fu-inq-no">
                                    <?php echo htmlspecialchars($refLabel); ?>
                                </a>
                                <?php if ($hasResponse): ?>
                                    <div class="fu-response-box">
                                        <span class="fu-response-label">Response</span>
                                        <div class="fu-response-text"><?php echo htmlspecialchars($responseText); ?></div>
                                    </div>
                                <?php elseif ($rowCanEdit && $recordStatus !== 'inactive'): ?>
                                    <button type="button" class="fu-response-btn js-fu-board-response" title="Add Response">
                                        <i class="fa-solid fa-reply"></i>
                                        <span>Response</span>
                                    </button>
                                <?php else: ?>
                                    <span class="fu-response-empty">No response</span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="fu-col-badge fu-col-inq-status">
                            <?php if ($fuType === 'customer'): ?>
                                <span class="crm-cell-empty">—</span>
                            <?php else: ?>
                                <?php echo inquiryStatusBadge($inqStId > 0 ? $inqStId : ($r['inq_status_name'] ?? '')); ?>
                            <?php endif; ?>
                        </td>
                        <td class="fu-col-badge fu-col-fu-status">
                            <?php echo followUpStatusBadge($stId > 0 ? $stId : ($r['fu_status_name'] ?? '')); ?>
                        </td>
                        <td class="fu-col-team"><?php echo htmlspecialchars($teamName !== '' ? $teamName : '—'); ?></td>
                        <td class="fu-cust-cell">
                            <div class="fu-cust-name">
                                <?php echo htmlspecialchars($custName !== '' ? $custName : '—'); ?>
                            </div>
                            <?php if ($compShow !== '' && strcasecmp($compShow, $custName) !== 0): ?>
                                <div class="fu-cust-company"><?php echo htmlspecialchars($compShow); ?></div>
                            <?php endif; ?>
                            <?php if ($phone !== ''): ?>
                                <a class="fu-cust-phone" href="tel:<?php echo htmlspecialchars(preg_replace('/\s+/', '', $phone)); ?>">
                                    <i class="fa-solid fa-phone"></i>
                                    <span><?php echo htmlspecialchars($phone); ?></span>
                                </a>
                            <?php endif; ?>
                        </td>
                        <td class="fu-through-cell">
                            <?php echo htmlspecialchars($through !== '' ? $through : '—'); ?>
                        </td>
                        <td class="fu-detail-cell">
                            <?php if ($detShow !== ''): ?>
                                <div class="fu-desc-note"><?php echo htmlspecialchars(mb_substr($detShow, 0, 160)); ?></div>
                            <?php else: ?>
                                <span class="crm-cell-empty">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="fu-dt-cell">
                            <div class="fu-dt-stack">
                                <?php if ($hasResponse && $rdDisplay !== ''): ?>
                                    <div class="fu-dt-row is-rd">
                                        <span class="fu-dt-tag">RD</span>
                                        <span class="fu-dt-val"><?php echo htmlspecialchars($rdDisplay); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if ($fdDisplay !== ''): ?>
                                    <div class="fu-dt-row <?php echo $hasResponse ? 'is-muted' : 'is-fd'; ?>">
                                        <span class="fu-dt-tag">FD</span>
                                        <span class="fu-dt-val"><?php echo htmlspecialchars($fdDisplay); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if ($cdDisplay !== ''): ?>
                                    <div class="fu-dt-row is-muted">
                                        <span class="fu-dt-tag">CD</span>
                                        <span class="fu-dt-val"><?php echo htmlspecialchars($cdDisplay); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if ($fdDisplay === '' && $cdDisplay === '' && $rdDisplay === ''): ?>
                                    <span class="crm-cell-empty">—</span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<?php if ($canEdit): ?>
<div class="confirm-modal is-brand" id="fuBoardResponseModal" hidden aria-hidden="true" role="dialog" aria-labelledby="fuBoardResponseTitle">
    <div class="confirm-modal-backdrop" data-close-fu-board-resp></div>
    <div class="confirm-modal-box is-followup-modal modal-wide-650">
        <div class="fu-modal-head">
            <div class="fu-modal-title-wrap">
                <div class="fu-modal-icon"><i class="fa-solid fa-reply"></i></div>
                <div>
                    <h3 id="fuBoardResponseTitle">Add Followup Response</h3>
                </div>
            </div>
            <button type="button" class="fu-modal-close" data-close-fu-board-resp aria-label="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <div class="fu-modal-info" id="fuBoardRespInfo"></div>
        <form id="fuBoardResponseForm" autocomplete="off" class="p-16">
            <input type="hidden" name="action" value="add_response">
            <input type="hidden" name="inquiry_id" id="fuBoardRespInquiryId" value="0">
            <input type="hidden" name="customer_id" id="fuBoardRespCustomerId" value="0">
            <input type="hidden" name="id" id="fuBoardRespFuId" value="0">
            <input type="hidden" id="fuBoardRespType" value="inquiry">
            <div class="form-group">
                <label for="fuBoardRespText">Response <span class="req">*</span></label>
                <textarea id="fuBoardRespText" name="response" class="form-control" rows="4" required placeholder="Response"></textarea>
            </div>
            <div class="form-group">
                <label for="fuBoardRespAction">Follow-up Action</label>
                <select id="fuBoardRespAction" name="follow_up_action" class="form-control">
                    <option value="">Follow-up Action</option>
                    <option value="Next Follow-up">Next Follow-up</option>
                    <option value="End Follow up">End Follow up</option>
                </select>
            </div>
            <div class="form-group" id="fuBoardRespStatusWrap">
                <label for="fuBoardRespStatus">Follow-Up Status <span class="req">*</span></label>
                <select id="fuBoardRespStatus" name="follow_up_status_id" class="form-control" required>
                    <option value="0">Select Status</option>
                    <?php foreach ($fuStatusOptions as $sid => $sname): ?>
                        <option value="<?php echo (int) $sid; ?>"><?php echo htmlspecialchars((string) $sname); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="confirm-modal-actions fu-modal-actions">
                <button type="button" class="btn-secondary" data-close-fu-board-resp>Close</button>
                <button type="submit" class="btn-primary" id="fuBoardRespSubmitBtn"><i class="fa-solid fa-paper-plane"></i> Submit</button>
            </div>
        </form>
    </div>
</div>

<div class="confirm-modal is-brand" id="fuBoardAddFollowupModal" hidden aria-hidden="true" role="dialog" aria-labelledby="fuBoardAddFollowupTitle">
    <div class="confirm-modal-backdrop" data-close-fu-board-add></div>
    <div class="confirm-modal-box is-followup-modal">
        <div class="fu-modal-head">
            <div class="fu-modal-title-wrap">
                <div class="fu-modal-icon"><i class="fa-solid fa-clock-rotate-left"></i></div>
                <div>
                    <h3 id="fuBoardAddFollowupTitle">Add Follow-Up</h3>
                    <p id="fuBoardAddMeta" class="fu-modal-sub">Schedule next follow-up</p>
                </div>
            </div>
            <button type="button" class="fu-modal-close" data-close-fu-board-add aria-label="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <form id="fuBoardAddFollowupForm" autocomplete="off">
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="inquiry_id" id="fuBoardAddInquiryId" value="0">
            <input type="hidden" name="customer_id" id="fuBoardAddCustomerId" value="0">
            <input type="hidden" id="fuBoardAddType" value="inquiry">
            <div class="fu-modal-info">
                <div class="fu-modal-info-row"><span id="fuBoardAddRefLabel">Inquiry :-</span> <strong id="fuBoardAddInqNo">—</strong></div>
                <div class="fu-modal-info-row" id="fuBoardAddDateRow"><span id="fuBoardAddDateLabel">Inquiry Date :-</span> <strong id="fuBoardAddInqDate">—</strong></div>
                <div class="fu-modal-info-row"><span>Contact Person Name :-</span> <strong id="fuBoardAddContact">—</strong></div>
                <div class="fu-modal-info-row"><span>Mobile No :-</span> <strong id="fuBoardAddMobile">—</strong></div>
            </div>
            <div class="fu-modal-grid">
                <div class="form-group">
                    <label for="fuBoardAddDate">Follow-Up Date <span class="req">*</span></label>
                    <input type="date" id="fuBoardAddDate" name="follow_up_date" class="form-control" required value="<?php echo date('Y-m-d'); ?>">
                </div>
                <div class="form-group">
                    <label for="fuBoardAddTime">Follow-Up Time</label>
                    <input type="time" id="fuBoardAddTime" name="follow_up_time" class="form-control" value="<?php echo date('H:i'); ?>">
                </div>
                <div class="form-group" id="fuBoardAddInqStatusWrap">
                    <label for="fuBoardAddInqStatus">Inquiry Status</label>
                    <select id="fuBoardAddInqStatus" name="inquiry_status_id" class="form-control js-select2 w-full">
                        <option value="0">Keep Current</option>
                        <?php foreach ($inqStatusOptions as $k => $v): ?>
                            <option value="<?php echo (int) $k; ?>"><?php echo htmlspecialchars((string) $v); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="fuBoardAddStatus">Follow-Up Status</label>
                    <select id="fuBoardAddStatus" name="follow_up_status_id" class="form-control js-select2 w-full">
                        <option value="0">Select Status</option>
                        <?php foreach ($fuStatusOptions as $k => $v): ?>
                            <option value="<?php echo (int) $k; ?>"><?php echo htmlspecialchars((string) $v); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="fuBoardAddReason">Follow-Up Reason</label>
                    <select id="fuBoardAddReason" name="follow_up_reason_id" class="form-control js-select2 w-full">
                        <option value="0">Select Reason</option>
                        <?php foreach ($fuReasons as $k => $v): ?>
                            <option value="<?php echo (int) $k; ?>"><?php echo htmlspecialchars((string) $v); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="fuBoardAddThrough">Follow-Up Through</label>
                    <select id="fuBoardAddThrough" name="follow_up_through" class="form-control js-select2 w-full">
                        <option value="">Select</option>
                        <?php foreach ($fuThrough as $k => $v): ?>
                            <option value="<?php echo htmlspecialchars((string) $k); ?>"><?php echo htmlspecialchars((string) $v); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group fu-modal-span-2">
                    <label for="fuBoardAddDetails">Follow-Up Details</label>
                    <textarea id="fuBoardAddDetails" name="follow_up_details" class="form-control" rows="3" maxlength="1000" placeholder="Enter discussion summary / next action..."></textarea>
                </div>
            </div>
            <div class="confirm-modal-actions fu-modal-actions">
                <button type="button" class="btn-secondary" data-close-fu-board-add>Cancel</button>
                <button type="submit" class="btn-primary" id="fuBoardAddSubmitBtn">
                    <i class="fa-solid fa-floppy-disk"></i> Save Follow-Up
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<script>
window.CRM_TOAST_MSG = <?php echo json_encode($toastMsg); ?>;
window.MASTER_TOAST_MSG = window.CRM_TOAST_MSG;
window.CRM_TOAST_MAP = {
    restored: 'Follow-up restored successfully.',
    error: 'Restore failed.'
};
window.INQUIRY_FOLLOWUP_URL = <?php echo json_encode(app_url('inquiry/ajax_followup.php')); ?>;
window.CUSTOMER_FOLLOWUP_URL = <?php echo json_encode(app_url('customers/ajax_followup.php')); ?>;
</script>
<?php
$extraJs = [
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
];
require_once __DIR__ . '/../includes/footer.php';
?>
<script>
jQuery(function ($) {
    var $table = $('#followupsTable');
    if ($.fn.DataTable && $table.length) {
        $table.DataTable({
            paging: true,
            pageLength: 25,
            autoWidth: false,
            scrollX: false,
            order: [],
            columns: [
                { width: '7%' },
                { width: '18%' },
                { width: '9%' },
                { width: '9%' },
                { width: '9%' },
                { width: '14%' },
                { width: '8%' },
                { width: '12%' },
                { width: '14%' }
            ],
            columnDefs: [
                { orderable: false, targets: [0, 1, 6, 7] },
                { className: 'fu-td-type', targets: 0 },
                { className: 'fu-td-inq', targets: 1 },
                { className: 'fu-td-dt', targets: 8 }
            ],
            language: {
                search: '', searchPlaceholder: 'Search...',
                lengthMenu: '_MENU_ per page',
                emptyTable: 'No follow-ups found',
                zeroRecords: 'No matching follow-ups'
            },
            dom: '<"crm-dt-toolbar"<"crm-dt-left"l><"crm-dt-right"f>>rt<"crm-dt-footer"<"crm-dt-info"i><"crm-dt-pager"p>>'
        });
    }

    $('#fuFilterReset').on('click', function () {
        if (window.CrmListFilter) {
            CrmListFilter.resetFormFields('#fuFilterForm');
        }
        var form = document.getElementById('fuFilterForm');
        if (form) form.submit();
    });

    var $respModal = $('#fuBoardResponseModal');
    var $addModal = $('#fuBoardAddFollowupModal');
    var $addForm = $('#fuBoardAddFollowupForm');
    if (!$respModal.length) return;

    var _fuCtx = {};

    function toast(type, msg) {
        if (window.toastr) {
            toastr.options = { closeButton: true, progressBar: true, positionClass: 'toast-top-right', timeOut: 3500 };
            toastr[type](msg);
        } else if (window.Toast) {
            Toast[type](msg);
        } else {
            alert(msg);
        }
    }

    function pad2(n) {
        return n < 10 ? '0' + n : String(n);
    }

    function closeRespModal() {
        $respModal.prop('hidden', true).attr('aria-hidden', 'true');
        document.body.classList.remove('confirm-modal-open');
    }

    function closeAddModal() {
        $addModal.prop('hidden', true).attr('aria-hidden', 'true');
        document.body.classList.remove('confirm-modal-open');
    }

    function setBoardRespStatus(statusId) {
        var $status = $('#fuBoardRespStatus');
        var id = parseInt(statusId, 10) || 0;
        $status.val(id > 0 ? String(id) : '0');
        if ($status.data('select2')) {
            $status.trigger('change.select2');
            try { $status.select2('close'); } catch (e) { /* ignore */ }
        }
    }

    function toggleStatus() {
        var $status = $('#fuBoardRespStatus');
        $('#fuBoardRespStatusWrap').prop('hidden', false);
        $status.prop('required', true);
        var lastId = parseInt(_fuCtx.statusId || 0, 10) || 0;
        var cur = parseInt($status.val(), 10) || 0;
        if (lastId > 0 && cur <= 0) {
            setBoardRespStatus(lastId);
        }
    }

    function readRowCtx($row) {
        var type = ($row.attr('data-followup-type') || 'inquiry').toLowerCase();
        if (type !== 'customer') type = 'inquiry';
        return {
            type: type,
            id: parseInt($row.attr('data-inquiry-id'), 10) || 0,
            customerId: parseInt($row.attr('data-customer-id'), 10) || 0,
            fuId: parseInt($row.attr('data-fu-id'), 10) || 0,
            statusId: parseInt($row.attr('data-status-id'), 10) || 0,
            inquiryStatusId: parseInt($row.attr('data-inquiry-status-id'), 10) || 0,
            inqNo: $row.attr('data-inquiry-no') || '',
            inqDate: $row.attr('data-inquiry-date') || '',
            customer: $row.attr('data-customer') || '',
            company: $row.attr('data-company') || '',
            phone: $row.attr('data-phone') || '',
            whatsapp: $row.attr('data-whatsapp') || ''
        };
    }

    function followupAjaxUrl(type) {
        return type === 'customer'
            ? (window.CUSTOMER_FOLLOWUP_URL || '')
            : (window.INQUIRY_FOLLOWUP_URL || '');
    }

    function openRespModal($row) {
        _fuCtx = readRowCtx($row);
        var isCust = _fuCtx.type === 'customer';
        var info = '';
        if (_fuCtx.inqNo) {
            info += '<div class="fu-modal-info-row"><span>' + (isCust ? 'Customer Code :-' : 'Inquiry :-') + '</span> <strong>'
                + $('<div>').text(_fuCtx.inqNo).html() + '</strong></div>';
        }
        if (_fuCtx.customer) {
            info += '<div class="fu-modal-info-row"><span>Customer :-</span> <strong>' + $('<div>').text(_fuCtx.customer).html() + '</strong></div>';
        }
        if (_fuCtx.phone) {
            info += '<div class="fu-modal-info-row"><span>Phone :-</span> <strong>' + $('<div>').text(_fuCtx.phone).html() + '</strong></div>';
        }
        $('#fuBoardRespInfo').html(info);
        $('#fuBoardRespType').val(_fuCtx.type);
        $('#fuBoardRespInquiryId').val(isCust ? 0 : _fuCtx.id);
        $('#fuBoardRespCustomerId').val(isCust ? _fuCtx.customerId : 0);
        $('#fuBoardRespFuId').val(_fuCtx.fuId);
        $('#fuBoardRespText').val('');
        $('#fuBoardRespAction').val('');
        if ($('#fuBoardRespAction').data('select2')) {
            $('#fuBoardRespAction').trigger('change.select2');
        }
        setBoardRespStatus(_fuCtx.statusId);
        toggleStatus();
        $respModal.prop('hidden', false).attr('aria-hidden', 'false');
        document.body.classList.add('confirm-modal-open');
    }

    function openAddFollowupModal(followUpStatusId) {
        if (!$addModal.length || !$addForm.length) {
            window.location.reload();
            return;
        }
        var now = new Date();
        var todayStr = now.getFullYear() + '-' + pad2(now.getMonth() + 1) + '-' + pad2(now.getDate());
        var timeStr = pad2(now.getHours()) + ':' + pad2(now.getMinutes());
        var fuStatusId = parseInt(followUpStatusId, 10) || _fuCtx.statusId || 0;
        var inqStatusId = parseInt(_fuCtx.inquiryStatusId, 10) || 0;
        var isCust = _fuCtx.type === 'customer';

        $addForm[0].reset();
        $('#fuBoardAddType').val(_fuCtx.type || 'inquiry');
        $('#fuBoardAddInquiryId').val(isCust ? 0 : (_fuCtx.id || 0));
        $('#fuBoardAddCustomerId').val(isCust ? (_fuCtx.customerId || 0) : 0);
        $('#fuBoardAddDate').val(todayStr);
        $('#fuBoardAddTime').val(timeStr);
        $('#fuBoardAddDetails').val('');
        $('#fuBoardAddRefLabel').text(isCust ? 'Customer Code :-' : 'Inquiry :-');
        $('#fuBoardAddDateLabel').text(isCust ? 'Created Date :-' : 'Inquiry Date :-');
        $('#fuBoardAddInqNo').text(_fuCtx.inqNo || '—');
        $('#fuBoardAddInqDate').text(_fuCtx.inqDate || '—');
        $('#fuBoardAddContact').text(_fuCtx.customer || '—');
        $('#fuBoardAddMobile').text(_fuCtx.phone || '—');
        $('#fuBoardAddMeta').text(_fuCtx.company || 'Schedule next follow-up');
        $('#fuBoardAddInqStatusWrap').prop('hidden', isCust);

        if (window.CrmSelect2 && typeof window.CrmSelect2.init === 'function') {
            window.CrmSelect2.init($addModal);
        }
        if (!isCust) {
            $('#fuBoardAddInqStatus').val(inqStatusId > 0 ? String(inqStatusId) : '0').trigger('change');
        } else {
            $('#fuBoardAddInqStatus').val('0').trigger('change');
        }
        $('#fuBoardAddStatus').val(fuStatusId > 0 ? String(fuStatusId) : '0').trigger('change');
        $('#fuBoardAddReason').val('0').trigger('change');
        $('#fuBoardAddThrough').val('').trigger('change');

        $addModal.prop('hidden', false).attr('aria-hidden', 'false');
        document.body.classList.add('confirm-modal-open');
    }

    $table.on('click', '.js-fu-board-response', function (e) {
        e.preventDefault();
        openRespModal($(this).closest('tr'));
    });

    $respModal.on('click', '[data-close-fu-board-resp]', closeRespModal);
    $('#fuBoardRespAction').on('change', toggleStatus);

    if ($addModal.length) {
        $addModal.on('click', '[data-close-fu-board-add]', closeAddModal);
    }

    $(document).on('keydown.fuBoardModals', function (e) {
        if (e.key !== 'Escape') return;
        if ($addModal.length && !$addModal.prop('hidden')) {
            closeAddModal();
            return;
        }
        if (!$respModal.prop('hidden')) {
            closeRespModal();
        }
    });

    $('#fuBoardResponseForm').on('submit', function (e) {
        e.preventDefault();
        if (parseInt($('#fuBoardRespStatus').val(), 10) <= 0) {
            toast('error', 'Please select Follow-Up Status.');
            return;
        }
        var $btn = $('#fuBoardRespSubmitBtn');
        $btn.prop('disabled', true);
        var fd = new FormData(this);
        fd.append('ajax', '1');
        var nextStatusId = parseInt($('#fuBoardRespStatus').val(), 10) || 0;
        var type = $('#fuBoardRespType').val() || _fuCtx.type || 'inquiry';
        var url = followupAjaxUrl(type);
        if (!url) {
            $btn.prop('disabled', false);
            toast('error', 'Follow-up URL missing.');
            return;
        }

        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: fd
        })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                $btn.prop('disabled', false);
                if (!data || !data.ok) {
                    toast('error', (data && data.error) ? data.error : 'Failed to save response.');
                    return;
                }
                toast('success', data.message || 'Response saved.');
                closeRespModal();

                if (data.follow_up_action === 'Next Follow-up') {
                    openAddFollowupModal(data.follow_up_status_id || nextStatusId);
                } else {
                    window.location.reload();
                }
            })
            .catch(function () {
                $btn.prop('disabled', false);
                toast('error', 'Network error.');
            });
    });

    if ($addForm.length) {
        $addForm.on('submit', function (e) {
            e.preventDefault();
            var type = $('#fuBoardAddType').val() || _fuCtx.type || 'inquiry';
            var url = followupAjaxUrl(type);
            if (!url) {
                toast('error', 'Follow-up URL missing.');
                return;
            }
            var $btn = $('#fuBoardAddSubmitBtn');
            $btn.prop('disabled', true);
            var fd = new FormData($addForm[0]);
            fd.append('ajax', '1');
            if (type === 'customer') {
                fd.set('inquiry_id', '0');
                fd.delete('inquiry_status_id');
            }

            fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    $btn.prop('disabled', false);
                    if (!data || !data.ok) {
                        toast('error', (data && data.error) ? data.error : 'Failed to save follow-up.');
                        return;
                    }
                    toast('success', data.message || 'Follow-up added successfully.');
                    closeAddModal();
                    window.location.reload();
                })
                .catch(function () {
                    $btn.prop('disabled', false);
                    toast('error', 'Network error.');
                });
        });
    }
});
</script>
