<?php
/**
 * Follow-Ups — Inquiry follow-up list (collapsible filters)
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dbsync.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/inquiry_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';
require_once __DIR__ . '/../includes/followup_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';

requireLogin();
requireAccess('inquiry', 'view');
ensureInquiryTables();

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
$canEdit = canAccess('inquiry', 'edit');
$canDelete = canAccess('inquiry', 'delete');

$inqStatuses = getActiveMasterRows('inquiry_statuses', 'sort_order ASC, name ASC');
$fuStatuses = getActiveMasterRows('follow_up_statuses', 'sort_order ASC, name ASC');
$fuStatusOptions = getFollowUpStatuses();

// Filter params
$filterStatus = trim($_GET['status'] ?? 'upcoming');
$filterInqStatusId = (int) ($_GET['inq_status_id'] ?? 0);
$filterFuStatusId = (int) ($_GET['fu_status_id'] ?? 0);
$recordStatus = apiNormalizeRecordStatusFilter($_GET['record_status'] ?? 'active');
if (!$canDelete && $recordStatus !== 'active') {
    $recordStatus = 'active';
}

$today = date('Y-m-d');

$where = ["i.status = 'active'"];
$todayEsc = $conn->real_escape_string($today);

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

if ($filterInqStatusId > 0) {
    $where[] = 'COALESCE(NULLIF(f.inquiry_status_id, 0), i.inquiry_status_id) = ' . (int) $filterInqStatusId;
}

if ($filterFuStatusId > 0) {
    $where[] = 'f.follow_up_status_id = ' . (int) $filterFuStatusId;
}

if (!$isAdm) {
    $where[] = '(i.assign_to = ' . (int) $userId . ' OR i.created_by = ' . (int) $userId . ')';
}

$sql = "SELECT f.*,
               i.inquiry_no, i.customer_name, i.company_name AS inq_company_name,
               i.phone AS inq_phone, i.whatsapp AS inq_whatsapp, i.assign_to,
               fs.name AS fu_status_name, fs.color AS fu_status_color,
               COALESCE(NULLIF(f.inquiry_status_id, 0), i.inquiry_status_id) AS eff_inq_status_id,
               ins.name AS inq_status_name,
               fr.name AS reason_name,
               COALESCE(NULLIF(f.follow_up_through, ''), ft.name) AS through_name,
               COALESCE(NULLIF(TRIM(ua.full_name), ''), NULLIF(TRIM(ua.username), ''), '') AS team_person_name,
               COALESCE(NULLIF(TRIM(uc.full_name), ''), NULLIF(TRIM(uc.username), ''), '') AS created_by_name
        FROM inquiry_follow_ups f
        JOIN inquiries i ON i.id = f.inquiry_id
        LEFT JOIN master_follow_up_statuses fs ON fs.id = f.follow_up_status_id AND fs.status = 'active'
        LEFT JOIN master_inquiry_statuses ins ON ins.id = COALESCE(NULLIF(f.inquiry_status_id, 0), i.inquiry_status_id) AND ins.status = 'active'
        LEFT JOIN master_follow_up_reasons fr ON fr.id = f.follow_up_reason_id AND fr.status = 'active'
        LEFT JOIN master_follow_up_through ft ON ft.id = f.follow_up_through_id AND ft.status = 'active'
        LEFT JOIN users ua ON ua.id = i.assign_to
        LEFT JOIN users uc ON uc.id = f.created_by
        WHERE " . implode(' AND ', $where) . "
        ORDER BY f.follow_up_date ASC, f.follow_up_time ASC, f.id DESC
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
                <p>Inquiry follow-up list</p>
            </div>
        </div>
    </div>

    <?php
    $hasActiveFilters = ($filterStatus !== 'upcoming')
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
            <table class="display data-table crm-dt-table nowrap fu-board-table w-full" id="followupsTable">
                <thead>
                    <tr>
                        <th>Response</th>
                        <th>Inq / Cus</th>
                        <th>Inquiry Status</th>
                        <th>Followup Status</th>
                        <th>Team Person Name</th>
                        <th>Customer Details</th>
                        <th>Description</th>
                        <th>Date &amp; Time</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r):
                        $fuDate = (string) ($r['follow_up_date'] ?? '');
                        $fuTime = (string) ($r['follow_up_time'] ?? '');
                        $isToday = ($fuDate === $today);
                        $isOverdue = ($fuDate !== '' && $fuDate < $today);
                        $rowClass = $isToday ? 'fu-row-today' : ($isOverdue ? 'fu-row-overdue' : '');

                        $inqId = (int) ($r['inquiry_id'] ?? 0);
                        $fuId = (int) ($r['id'] ?? 0);
                        $inqStId = (int) ($r['eff_inq_status_id'] ?? 0);
                        $stId = (int) ($r['follow_up_status_id'] ?? 0);
                        $inqNo = trim((string) ($r['inquiry_no'] ?? ''));
                        $custName = trim((string) ($r['customer_name'] ?? ''));
                        $compShow = trim((string) ($r['inq_company_name'] ?? ''));
                        $phone = trim((string) ($r['inq_phone'] ?? ''));
                        if ($phone === '') {
                            $phone = trim((string) ($r['inq_whatsapp'] ?? ''));
                        }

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
                    ?>
                    <tr class="<?php echo $rowClass; ?>"
                        data-inquiry-id="<?php echo $inqId; ?>"
                        data-fu-id="<?php echo $fuId; ?>"
                        data-status-id="<?php echo $stId; ?>"
                        data-inquiry-no="<?php echo htmlspecialchars($inqNo); ?>"
                        data-customer="<?php echo htmlspecialchars($custName); ?>"
                        data-phone="<?php echo htmlspecialchars($phone); ?>">
                        <td class="fu-col-response">
                            <?php if ($hasResponse): ?>
                                <div class="fu-response-text"><?php echo htmlspecialchars($responseText); ?></div>
                                <?php if ($rdDisplay !== ''): ?>
                                    <div class="fu-response-rd">RD : <?php echo htmlspecialchars($rdDisplay); ?></div>
                                <?php endif; ?>
                            <?php elseif ($canEdit && $recordStatus !== 'inactive'): ?>
                                <button type="button" class="btn-sm btn-primary js-fu-board-response" title="Add Response">
                                    <i class="fa-solid fa-reply"></i> Response
                                </button>
                            <?php else: ?>
                                <span class="crm-cell-empty">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="<?php echo app_url('inquiry/view.php?id=' . $inqId); ?>" class="crm-link fu-ref-link">
                                <?php echo htmlspecialchars($inqNo !== '' ? $inqNo : ('#' . $inqId)); ?>
                            </a>
                        </td>
                        <td>
                            <?php echo inquiryStatusBadge($inqStId > 0 ? $inqStId : ($r['inq_status_name'] ?? '')); ?>
                        </td>
                        <td>
                            <?php echo followUpStatusBadge($stId > 0 ? $stId : ($r['fu_status_name'] ?? '')); ?>
                        </td>
                        <td><?php echo htmlspecialchars($teamName !== '' ? $teamName : '—'); ?></td>
                        <td class="fu-cust-cell">
                            <div class="fu-cust-name">
                                <?php echo htmlspecialchars($custName !== '' ? $custName : '—'); ?>
                                <?php if ($compShow !== '' && strcasecmp($compShow, $custName) !== 0): ?>
                                    <span class="fu-cust-company">, <?php echo htmlspecialchars($compShow); ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if ($phone !== ''): ?>
                                <a class="fu-cust-phone" href="tel:<?php echo htmlspecialchars(preg_replace('/\s+/', '', $phone)); ?>">
                                    <i class="fa-solid fa-phone"></i> <?php echo htmlspecialchars($phone); ?>
                                </a>
                            <?php endif; ?>
                        </td>
                        <td class="fu-desc-cell">
                            <?php if ($through !== ''): ?>
                                <div class="fu-desc-by">By: <?php echo htmlspecialchars($through); ?></div>
                            <?php endif; ?>
                            <?php if ($detShow !== ''): ?>
                                <div class="fu-desc-note"><?php echo htmlspecialchars(mb_substr($detShow, 0, 160)); ?></div>
                            <?php elseif ($through === ''): ?>
                                <span class="crm-cell-empty">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="fu-dt-cell">
                            <?php if ($hasResponse && $rdDisplay !== ''): ?>
                                <div class="fu-dt-line is-alert">RD :- <?php echo htmlspecialchars($rdDisplay); ?></div>
                            <?php endif; ?>
                            <?php if ($fdDisplay !== ''): ?>
                                <div class="fu-dt-line <?php echo $hasResponse ? 'is-muted' : 'is-alert'; ?>">
                                    FD :- <?php echo htmlspecialchars($fdDisplay); ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($cdDisplay !== ''): ?>
                                <div class="fu-dt-line is-muted">CD :- <?php echo htmlspecialchars($cdDisplay); ?></div>
                            <?php endif; ?>
                            <?php if ($fdDisplay === '' && $cdDisplay === '' && $rdDisplay === ''): ?>
                                <span class="crm-cell-empty">—</span>
                            <?php endif; ?>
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
            <input type="hidden" name="id" id="fuBoardRespFuId" value="0">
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
            <div class="form-group" id="fuBoardRespStatusWrap" hidden>
                <label for="fuBoardRespStatus">Follow-Up Status <span class="req">*</span></label>
                <select id="fuBoardRespStatus" name="follow_up_status_id" class="form-control">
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
<?php endif; ?>
<script>
window.CRM_TOAST_MSG = <?php echo json_encode($toastMsg); ?>;
window.MASTER_TOAST_MSG = window.CRM_TOAST_MSG;
window.CRM_TOAST_MAP = {
    restored: 'Follow-up restored successfully.',
    error: 'Restore failed.'
};
window.INQUIRY_FOLLOWUP_URL = <?php echo json_encode(app_url('inquiry/ajax_followup.php')); ?>;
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
            order: [],
            columnDefs: [{ orderable: false, targets: [0, 6] }],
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

    var $modal = $('#fuBoardResponseModal');
    if (!$modal.length) return;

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

    function closeModal() {
        $modal.prop('hidden', true).attr('aria-hidden', 'true');
        document.body.classList.remove('confirm-modal-open');
    }

    function toggleStatus() {
        var show = $('#fuBoardRespAction').val() === 'Next Follow-up';
        $('#fuBoardRespStatusWrap').prop('hidden', !show);
        $('#fuBoardRespStatus').prop('required', show);
    }

    function openModal($row) {
        var inqId = parseInt($row.attr('data-inquiry-id'), 10) || 0;
        var fuId = parseInt($row.attr('data-fu-id'), 10) || 0;
        var statusId = parseInt($row.attr('data-status-id'), 10) || 0;
        var inqNo = $row.attr('data-inquiry-no') || '';
        var cust = $row.attr('data-customer') || '';
        var phone = $row.attr('data-phone') || '';

        var info = '';
        if (inqNo) info += '<div class="fu-modal-info-row"><span>Inquiry :-</span> <strong>' + $('<div>').text(inqNo).html() + '</strong></div>';
        if (cust) info += '<div class="fu-modal-info-row"><span>Customer :-</span> <strong>' + $('<div>').text(cust).html() + '</strong></div>';
        if (phone) info += '<div class="fu-modal-info-row"><span>Phone :-</span> <strong>' + $('<div>').text(phone).html() + '</strong></div>';
        $('#fuBoardRespInfo').html(info);
        $('#fuBoardRespInquiryId').val(inqId);
        $('#fuBoardRespFuId').val(fuId);
        $('#fuBoardRespText').val('');
        $('#fuBoardRespAction').val('');
        $('#fuBoardRespStatus').val(statusId > 0 ? String(statusId) : '0');
        toggleStatus();
        $modal.prop('hidden', false).attr('aria-hidden', 'false');
        document.body.classList.add('confirm-modal-open');
    }

    $table.on('click', '.js-fu-board-response', function (e) {
        e.preventDefault();
        openModal($(this).closest('tr'));
    });

    $modal.on('click', '[data-close-fu-board-resp]', closeModal);
    $('#fuBoardRespAction').on('change', toggleStatus);

    $(document).on('keydown.fuBoardResp', function (e) {
        if (e.key === 'Escape' && !$modal.prop('hidden')) {
            closeModal();
        }
    });

    $('#fuBoardResponseForm').on('submit', function (e) {
        e.preventDefault();
        if ($('#fuBoardRespAction').val() === 'Next Follow-up' && parseInt($('#fuBoardRespStatus').val(), 10) <= 0) {
            toast('error', 'Please select Follow-Up Status.');
            return;
        }
        var $btn = $('#fuBoardRespSubmitBtn');
        $btn.prop('disabled', true);
        var fd = new FormData(this);
        fd.append('ajax', '1');
        fetch(window.INQUIRY_FOLLOWUP_URL, {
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
                closeModal();
                window.location.reload();
            })
            .catch(function () {
                $btn.prop('disabled', false);
                toast('error', 'Network error.');
            });
    });
});
</script>
