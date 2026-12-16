<?php
/**
 * Inquiry — List (index)
 * Table data: AJAX → ajax_list.php
 * Delete / Restore: AJAX from list actions
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/inquiry_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';
require_once __DIR__ . '/../includes/followup_helper.php';

requireLogin();
requireAccess('inquiry', 'view');
ensureInquiryTables();
ensureMasterTables();

$canAdd = canAccess('inquiry', 'add');
$canEdit = canAccess('inquiry', 'edit');
$canDelete = canAccess('inquiry', 'delete');
$canBulkTransfer = isAdmin() && $canEdit;

$pageTitle = 'Inquiry';
$extraCss = [
    'https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css',
];
$useSidebar = true;
$sidebarActive = 'inquiry';
require_once __DIR__ . '/../includes/header.php';

$toastMsg = '';
if (isset($_GET['msg'])) {
    $map = [
        'added'    => 'Inquiry added successfully.',
        'updated'  => 'Inquiry updated successfully.',
        'deleted'  => 'Inquiry deleted successfully.',
        'restored' => 'Inquiry restored successfully.',
    ];
    $toastMsg = $map[$_GET['msg']] ?? '';
}

$countries = getMasterSelectOptions('countries');
$inqStatuses = getInquiryStatuses();
$fuStatuses = getFollowUpStatuses();
$fuReasons = getMasterSelectOptions('follow_up_reasons', 'sort_order ASC, name ASC');
$fuThrough = getFollowUpThroughOptions();
$inqSources = getInquirySources();
$assignUsers = getInquiryUserOptions();
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
        </a>
        <div class="toolbar-actions crm-list-tools">
            <button type="button" class="crm-tool-btn" id="inquiryFilterToggle" title="Filters" aria-expanded="false" aria-controls="inquiryFilterCard">
                <i class="fa-solid fa-filter"></i>
            </button>
            <div class="crm-tool-dropdown" id="inquirySettingsMenu">
                <button type="button" class="crm-tool-btn" id="inquirySettingsBtn" title="Settings" aria-expanded="false" aria-haspopup="true">
                    <i class="fa-solid fa-gear"></i>
                </button>
                <div class="crm-tool-menu" role="menu" hidden>
                    <button type="button" class="crm-tool-menu-item" id="inquiryExportExcel" role="menuitem">
                        <i class="fa-solid fa-file-excel"></i> Export Excel
                    </button>
                    <button type="button" class="crm-tool-menu-item" id="inquiryPrintBtn" role="menuitem">
                        <i class="fa-solid fa-print"></i> Print
                    </button>
                    <?php if ($canBulkTransfer): ?>
                    <a href="<?php echo app_url('inquiry/transfer.php'); ?>" class="crm-tool-menu-item" role="menuitem">
                        <i class="fa-solid fa-right-left"></i> Bulk Transfer
                    </a>
                    <a href="<?php echo app_url('inquiry/assign_history.php'); ?>" class="crm-tool-menu-item" role="menuitem">
                        <i class="fa-solid fa-clock-rotate-left"></i> Assign History
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($canBulkTransfer): ?>
            <button type="button" class="btn-secondary" id="inquiryTransferSelectedBtn" title="Transfer selected inquiries" disabled>
                <i class="fa-solid fa-right-left"></i> Transfer <span class="js-inq-sel-count" hidden>(0)</span>
            </button>
            <a href="<?php echo app_url('inquiry/assign_history.php'); ?>" class="btn-secondary" title="Assign History">
                <i class="fa-solid fa-clock-rotate-left"></i> History
            </a>
            <?php endif; ?>
            <?php if ($canAdd): ?>
            <a href="<?php echo app_url('inquiry/add.php'); ?>" class="btn-primary">
                <i class="fa-solid fa-plus"></i> Add Inquiry
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--brand">
                <i class="fa-solid fa-clipboard-question"></i>
            </div>
            <div>
                <h1>Inquiry</h1>
                <p>Customer inquiries</p>
            </div>
        </div>
    </div>

    <div class="data-card data-card-pad crm-filter-card" id="inquiryFilterCard" hidden>
        <form id="inquiryFilterForm" class="crm-filter-bar" autocomplete="off">
            <div class="crm-row">
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_q">Search</label>
                        <input type="text" id="flt_q" name="q" class="form-control" placeholder="No / Name / Contact / Phone / Email / Website">
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_country_id">Country</label>
                        <select id="flt_country_id" name="country_id" class="form-control js-select2 js-inq-filter">
                            <option value="">All</option>
                            <?php foreach ($countries as $oid => $olabel): ?>
                                <option value="<?php echo (int) $oid; ?>"><?php echo htmlspecialchars((string) $olabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_state_id">State</label>
                        <select id="flt_state_id" name="state_id" class="form-control js-select2 js-inq-filter" data-parent="country_id"></select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_city_id">City</label>
                        <select id="flt_city_id" name="city_id" class="form-control js-select2 js-inq-filter" data-parent="state_id"></select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_inquiry_source_id">Source of Inquiry</label>
                        <select id="flt_inquiry_source_id" name="inquiry_source_id" class="form-control js-select2 js-inq-filter">
                            <option value="">All</option>
                            <?php foreach ($inqSources as $k => $v): ?>
                                <option value="<?php echo (int) $k; ?>"><?php echo htmlspecialchars($v); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_inquiry_status_id">Inquiry Status</label>
                        <select id="flt_inquiry_status_id" name="inquiry_status_id" class="form-control js-select2 js-inq-filter">
                            <option value="">All</option>
                            <?php foreach ($inqStatuses as $k => $v): ?>
                                <option value="<?php echo (int) $k; ?>"><?php echo htmlspecialchars($v); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_follow_up_status_id">Follow Up Status</label>
                        <select id="flt_follow_up_status_id" name="follow_up_status_id" class="form-control js-select2 js-inq-filter">
                            <option value="">All</option>
                            <?php foreach ($fuStatuses as $k => $v): ?>
                                <option value="<?php echo (int) $k; ?>"><?php echo htmlspecialchars($v); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_created_by">Created By</label>
                        <select id="flt_created_by" name="created_by" class="form-control js-select2 js-inq-filter">
                            <option value="">All</option>
                            <?php foreach ($assignUsers as $uid => $ulabel): ?>
                                <option value="<?php echo (int) $uid; ?>"><?php echo htmlspecialchars((string) $ulabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_assign_to">Assign To</label>
                        <select id="flt_assign_to" name="assign_to" class="form-control js-select2 js-inq-filter">
                            <option value="">All</option>
                            <?php foreach ($assignUsers as $uid => $ulabel): ?>
                                <option value="<?php echo (int) $uid; ?>"><?php echo htmlspecialchars((string) $ulabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <?php if ($canDelete): ?>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_record_status">Status</label>
                        <select id="flt_record_status" name="record_status" class="form-control js-select2 js-inq-filter">
                            <option value="all">All</option>
                            <option value="active" selected>Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <?php endif; ?>
                <div class="col-md-3 crm-filter-actions">
                    <button type="submit" class="btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                    <button type="button" class="btn-secondary" id="inquiryFilterReset"><i class="fa-solid fa-rotate-left"></i> Reset</button>
                </div>
            </div>
        </form>
    </div>

    <div class="data-card data-card-pad crm-dt-shell">
        <div class="table-wrap crm-dt-wrap">
            <table id="inquiryTable" class="display data-table crm-dt-table w-full">
                <thead>
                    <tr>
                        <?php if ($canBulkTransfer): ?>
                        <th class="crm-col-check">
                            <label class="crm-inq-check-wrap" title="Select all on this page">
                                <input type="checkbox" id="inquirySelectAll" aria-label="Select all">
                            </label>
                        </th>
                        <?php endif; ?>
                        <th>Sr.</th>
                        <th>Inquiry No</th>
                        <th>Date</th>
                        <th>Customer / Company</th>
                        <th>Contact Person</th>
                        <th>Website</th>
                        <th>Phone / Location</th>
                        <th>Source</th>
                        <th>Inquiry Status</th>
                        <th>Follow Up</th>
                        <th>Created By</th>
                        <th>Assign To</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</main>

<?php if ($canBulkTransfer): ?>
<div class="confirm-modal" id="inquiryTransferModal" hidden aria-hidden="true" role="dialog" aria-labelledby="inquiryTransferTitle">
    <div class="confirm-modal-backdrop" data-close-transfer></div>
    <div class="confirm-modal-box is-wide">
        <div class="confirm-modal-icon"><i class="fa-solid fa-right-left"></i></div>
        <h3 id="inquiryTransferTitle">Transfer selected inquiries</h3>
        <p class="confirm-modal-msg">
            <span id="inquiryTransferCountLabel">0</span> inquir<span id="inquiryTransferCountPlural">ies</span> will move to the selected person (Created By + Assign To).
        </p>
        <div class="form-group form-group-left-my">
            <label for="inquiryTransferToUser">Transfer to</label>
            <select id="inquiryTransferToUser" class="form-control js-select2 w-full">
                <option value="">Select sales person</option>
                <?php foreach ($assignUsers as $uid => $ulabel): ?>
                    <option value="<?php echo (int) $uid; ?>"><?php echo htmlspecialchars((string) $ulabel); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="confirm-modal-actions">
            <button type="button" class="btn-secondary" data-close-transfer>Cancel</button>
            <button type="button" class="btn-primary" id="inquiryTransferConfirmBtn">
                <i class="fa-solid fa-right-left"></i> Transfer now
            </button>
        </div>
    </div>
</div>
<?php endif; ?>
<?php if ($canEdit): ?>
<div class="confirm-modal is-brand" id="inquiryFollowupModal" hidden aria-hidden="true" role="dialog" aria-labelledby="inquiryFollowupTitle">
    <div class="confirm-modal-backdrop" data-close-followup></div>
    <div class="confirm-modal-box is-followup-modal">
        <div class="fu-modal-head">
            <div class="fu-modal-title-wrap">
                <div class="fu-modal-icon"><i class="fa-solid fa-clock-rotate-left"></i></div>
                <div>
                    <h3 id="inquiryFollowupTitle">Add Follow-Up</h3>
                    <p id="fuModalMeta" class="fu-modal-sub">—</p>
                </div>
            </div>
            <button type="button" class="fu-modal-close" data-close-followup aria-label="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <form id="inquiryFollowupForm" autocomplete="off">
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="inquiry_id" id="fuModalInquiryId" value="0">
            <div class="fu-modal-info">
                <div class="fu-modal-info-row"><span>Inquiry :-</span> <strong id="fuInfoInqNo">—</strong></div>
                <div class="fu-modal-info-row"><span>Inquiry Date :-</span> <strong id="fuInfoInqDate">—</strong></div>
                <div class="fu-modal-info-row"><span>Contact Person Name :-</span> <strong id="fuInfoContact">—</strong></div>
                <div class="fu-modal-info-row"><span>Mobile No :-</span> <strong id="fuInfoMobile">—</strong></div>
            </div>
            <div class="fu-modal-grid">
                <div class="form-group">
                    <label for="fuModalDate">Follow-Up Date <span class="req">*</span></label>
                    <input type="date" id="fuModalDate" name="follow_up_date" class="form-control" required value="<?php echo date('Y-m-d'); ?>">
                </div>
                <div class="form-group">
                    <label for="fuModalTime">Follow-Up Time</label>
                    <input type="time" id="fuModalTime" name="follow_up_time" class="form-control" value="<?php echo date('H:i'); ?>">
                </div>
                <div class="form-group">
                    <label for="fuModalInqStatus">Inquiry Status</label>
                    <select id="fuModalInqStatus" name="inquiry_status_id" class="form-control js-select2 w-full">
                        <option value="0">Keep Current</option>
                        <?php foreach ($inqStatuses as $k => $v): ?>
                            <option value="<?php echo (int) $k; ?>"><?php echo htmlspecialchars((string) $v); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="fuModalStatus">Follow-Up Status</label>
                    <select id="fuModalStatus" name="follow_up_status_id" class="form-control js-select2 w-full">
                        <option value="0">Select Status</option>
                        <?php foreach ($fuStatuses as $k => $v): ?>
                            <option value="<?php echo (int) $k; ?>"><?php echo htmlspecialchars((string) $v); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="fuModalReason">Follow-Up Reason</label>
                    <select id="fuModalReason" name="follow_up_reason_id" class="form-control js-select2 w-full">
                        <option value="0">Select Reason</option>
                        <?php foreach ($fuReasons as $k => $v): ?>
                            <option value="<?php echo (int) $k; ?>"><?php echo htmlspecialchars((string) $v); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="fuModalThrough">Follow-Up Through</label>
                    <select id="fuModalThrough" name="follow_up_through" class="form-control js-select2 w-full">
                        <option value="">Select</option>
                        <?php foreach ($fuThrough as $k => $v): ?>
                            <option value="<?php echo htmlspecialchars((string) $k); ?>"><?php echo htmlspecialchars((string) $v); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group fu-modal-span-2">
                    <label for="fuModalDetails">Follow-Up Details</label>
                    <textarea id="fuModalDetails" name="follow_up_details" class="form-control" rows="3" maxlength="1000" placeholder="Enter discussion summary / next action..."></textarea>
                </div>
            </div>
            <div class="confirm-modal-actions fu-modal-actions">
                <button type="button" class="btn-secondary" data-close-followup>Cancel</button>
                <button type="submit" class="btn-primary" id="fuModalSubmitBtn">
                    <i class="fa-solid fa-floppy-disk"></i> Save Follow-Up
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($canEdit): ?>
<!-- Follow-Up List Modal -->
<div class="confirm-modal is-brand" id="fuListModal" hidden aria-hidden="true" role="dialog" aria-labelledby="fuListTitle">
    <div class="confirm-modal-backdrop" data-close-fulist></div>
    <div class="confirm-modal-box is-followup-modal is-fu-list-modal">
        <div class="fu-modal-head">
            <div class="fu-modal-title-wrap">
                <div class="fu-modal-icon"><i class="fa-solid fa-list"></i></div>
                <div>
                    <h3 id="fuListTitle">Followup List</h3>
                </div>
            </div>
            <div class="flex-center-gap10">
                <button type="button" class="btn-primary btn-sm" id="fuListAddBtn"><i class="fa-solid fa-plus"></i> Add Followup</button>
                <button type="button" class="fu-modal-close" data-close-fulist aria-label="Close">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
        </div>
        <div class="fu-modal-info" id="fuListInfo"></div>
        <div id="fuListContent" class="fu-list-content">
            <p class="crm-view-empty">Loading...</p>
        </div>
    </div>
</div>

<!-- Follow-Up Response Modal -->
<div class="confirm-modal is-brand" id="fuResponseModal" hidden aria-hidden="true" role="dialog" aria-labelledby="fuResponseTitle">
    <div class="confirm-modal-backdrop" data-close-furesp></div>
    <div class="confirm-modal-box is-followup-modal modal-wide-650">
        <div class="fu-modal-head">
            <div class="fu-modal-title-wrap">
                <div class="fu-modal-icon"><i class="fa-solid fa-reply"></i></div>
                <div>
                    <h3 id="fuResponseTitle">Add Followup Response</h3>
                </div>
            </div>
            <button type="button" class="fu-modal-close" data-close-furesp aria-label="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <div class="fu-modal-info" id="fuRespInfo"></div>
        <form id="fuResponseForm" autocomplete="off" class="p-16">
            <input type="hidden" name="action" value="add_response">
            <input type="hidden" name="inquiry_id" id="fuRespInquiryId" value="0">
            <input type="hidden" name="id" id="fuRespFuId" value="0">
            <div class="form-group">
                <label for="fuRespText">Response <span class="req">*</span></label>
                <textarea id="fuRespText" name="response" class="form-control" rows="4" required placeholder="Response"></textarea>
            </div>
            <div class="form-group">
                <label for="fuRespAction">Follow-up Action</label>
                <select id="fuRespAction" name="follow_up_action" class="form-control">
                    <option value="">Follow-up Action</option>
                    <option value="Next Follow-up">Next Follow-up</option>
                    <option value="End Follow up">End Follow up</option>
                </select>
            </div>
            <div class="form-group" id="fuRespStatusWrap">
                <label for="fuRespStatus">Follow-Up Status <span class="req">*</span></label>
                <select id="fuRespStatus" name="follow_up_status_id" class="form-control" required>
                    <option value="0">Select Status</option>
                    <?php foreach ($fuStatuses as $k => $v): ?>
                        <option value="<?php echo (int) $k; ?>"><?php echo htmlspecialchars((string) $v); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="confirm-modal-actions fu-modal-actions">
                <button type="button" class="btn-secondary" data-close-furesp>Close</button>
                <button type="submit" class="btn-primary" id="fuRespSubmitBtn"><i class="fa-solid fa-paper-plane"></i> Submit</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
    window.CRM_TOAST_MSG = <?php echo json_encode($toastMsg); ?>;
    window.CRM_TOAST_MAP = {
        added: 'Inquiry added successfully.',
        updated: 'Inquiry updated successfully.',
        deleted: 'Inquiry deleted successfully.',
        restored: 'Inquiry restored successfully.'
    };
    window.INQUIRY_TOAST_MSG = window.CRM_TOAST_MSG;
    window.INQUIRY_AJAX_URL = <?php echo json_encode(app_url('inquiry/ajax_list.php')); ?>;
    window.INQUIRY_STATUS_URL = <?php echo json_encode(app_url('inquiry/ajax_status.php')); ?>;
    window.INQUIRY_TRANSFER_URL = <?php echo json_encode(app_url('inquiry/ajax_transfer_selected.php')); ?>;
    window.INQUIRY_FOLLOWUP_URL = <?php echo json_encode(app_url('inquiry/ajax_followup.php')); ?>;
    window.INQUIRY_CAN_EDIT = <?php echo $canEdit ? 'true' : 'false'; ?>;
    window.INQUIRY_CAN_TRANSFER = <?php echo $canBulkTransfer ? 'true' : 'false'; ?>;
    window.LOCATION_OPTIONS_URL = <?php echo json_encode(app_url('api/location/options.php')); ?>;
</script>
<?php
$extraJs = [
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/location_cascade.js',
    'assets/js/inquiry_list.js',
];
require_once __DIR__ . '/../includes/footer.php';
