<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/customer_helper.php';
require_once __DIR__ . '/../includes/master_helper.php';
require_once __DIR__ . '/../includes/followup_helper.php';
require_once __DIR__ . '/../includes/inquiry_helper.php';

requireLogin();
requireAccess('customers', 'view');
ensureCustomerTables();
ensureMasterTables();

$canAdd = canAccess('customers', 'add');
$canEdit = canAccess('customers', 'edit');
$canDelete = canAccess('customers', 'delete');
$fuStatuses = getFollowUpStatuses();
$fuReasons = getMasterSelectOptions('follow_up_reasons', 'sort_order ASC, name ASC');
$fuThrough = getFollowUpThroughOptions();

$pageTitle = 'Customers';
$extraCss = [
    'https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css',
];
$useSidebar = true;
$sidebarActive = 'customers';
require_once __DIR__ . '/../includes/header.php';

$toastMsg = '';
if (isset($_GET['msg'])) {
    $map = [
        'added' => 'Customer added successfully.',
        'updated' => 'Customer updated successfully.',
        'deleted' => 'Customer deleted successfully.',
        'restored' => 'Customer restored successfully.',
        'converted' => 'Inquiry converted to customer successfully.',
        'already_customer' => 'This inquiry was already converted to a customer.',
    ];
    $toastMsg = $map[$_GET['msg']] ?? '';
}

$countries = getMasterSelectOptions('countries');
$customerTypes = getCustomerTypeOptions();
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link">
            <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
        </a>
        <div class="toolbar-actions crm-list-tools">
            <button type="button" class="crm-tool-btn" id="customerFilterToggle" title="Filters" aria-expanded="false" aria-controls="customerFilterCard">
                <i class="fa-solid fa-filter"></i>
            </button>
            <div class="crm-tool-dropdown" id="customerSettingsMenu">
                <button type="button" class="crm-tool-btn" id="customerSettingsBtn" title="Settings" aria-expanded="false" aria-haspopup="true">
                    <i class="fa-solid fa-gear"></i>
                </button>
                <div class="crm-tool-menu" role="menu" hidden>
                    <button type="button" class="crm-tool-menu-item" id="customerExportExcel" role="menuitem">
                        <i class="fa-solid fa-file-excel"></i> Export Excel
                    </button>
                    <button type="button" class="crm-tool-menu-item" id="customerPrintBtn" role="menuitem">
                        <i class="fa-solid fa-print"></i> Print
                    </button>
                </div>
            </div>
            <?php if ($canAdd): ?>
            <a href="<?php echo app_url('customers/add.php'); ?>" class="btn-primary">
                <i class="fa-solid fa-plus"></i> Add Customer
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="list-header">
        <div class="master-list-title">
            <div class="master-list-icon master-list-icon--brand">
                <i class="fa-solid fa-users"></i>
            </div>
            <div>
                <h1>Customers</h1>
                <p>Customer master &amp; converted inquiries</p>
            </div>
        </div>
    </div>

    <div class="data-card data-card-pad crm-filter-card" id="customerFilterCard" hidden>
        <form id="customerFilterForm" class="crm-filter-bar" autocomplete="off">
            <div class="crm-row">
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_q">Search</label>
                        <input type="text" id="flt_q" name="q" class="form-control" placeholder="No / Name / Phone / Email">
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_customer_type_id">Customer Type</label>
                        <select id="flt_customer_type_id" name="customer_type_id" class="form-control js-select2">
                            <option value="">All</option>
                            <?php foreach ($customerTypes as $k => $v): ?>
                                <option value="<?php echo (int) $k; ?>"><?php echo htmlspecialchars($v); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_country_id">Country</label>
                        <select id="flt_country_id" name="country_id" class="form-control js-select2">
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
                        <select id="flt_state_id" name="state_id" class="form-control js-select2"></select>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_city_id">City</label>
                        <select id="flt_city_id" name="city_id" class="form-control js-select2"></select>
                    </div>
                </div>
                <?php if ($canDelete): ?>
                <div class="col-md-3">
                    <div class="form-group crm-filter-item">
                        <label for="flt_record_status">Status</label>
                        <select id="flt_record_status" name="record_status" class="form-control js-select2">
                            <option value="all">All</option>
                            <option value="active" selected>Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <?php endif; ?>
                <div class="col-md-3 crm-filter-actions">
                    <button type="submit" class="btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                    <button type="button" class="btn-secondary" id="customerFilterReset"><i class="fa-solid fa-rotate-left"></i> Reset</button>
                </div>
            </div>
        </form>
    </div>

    <div class="data-card data-card-pad crm-dt-shell">
        <div class="table-wrap crm-dt-wrap">
            <table id="customerTable" class="display data-table crm-dt-table w-full">
                <thead>
                    <tr>
                        <th>Sr.</th>
                        <th>Customer Code</th>
                        <th>Type</th>
                        <th>Name</th>
                        <th>Company</th>
                        <th>Phone</th>
                        <th>City</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</main>

<?php if ($canEdit): ?>
<div class="confirm-modal is-brand" id="customerFollowupModal" hidden aria-hidden="true" role="dialog" aria-labelledby="customerFollowupTitle">
    <div class="confirm-modal-backdrop" data-close-cust-fu></div>
    <div class="confirm-modal-box is-followup-modal">
        <div class="fu-modal-head">
            <div class="fu-modal-title-wrap">
                <div class="fu-modal-icon"><i class="fa-solid fa-clock-rotate-left"></i></div>
                <div>
                    <h3 id="customerFollowupTitle">Add Follow-Up</h3>
                    <p id="custFuModalMeta" class="fu-modal-sub">Customer follow-up</p>
                </div>
            </div>
            <button type="button" class="fu-modal-close" data-close-cust-fu aria-label="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <form id="customerFollowupForm" autocomplete="off">
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="customer_id" id="custFuModalCustomerId" value="0">
            <div class="fu-modal-info">
                <div class="fu-modal-info-row"><span>Customer Code :-</span> <strong id="custFuInfoCode">—</strong></div>
                <div class="fu-modal-info-row"><span>Customer Name :-</span> <strong id="custFuInfoName">—</strong></div>
                <div class="fu-modal-info-row"><span>Company :-</span> <strong id="custFuInfoCompany">—</strong></div>
                <div class="fu-modal-info-row"><span>Mobile No :-</span> <strong id="custFuInfoMobile">—</strong></div>
            </div>
            <div class="fu-modal-grid">
                <div class="form-group">
                    <label for="custFuModalDate">Follow-Up Date <span class="req">*</span></label>
                    <input type="date" id="custFuModalDate" name="follow_up_date" class="form-control" required value="<?php echo date('Y-m-d'); ?>">
                </div>
                <div class="form-group">
                    <label for="custFuModalTime">Follow-Up Time</label>
                    <input type="time" id="custFuModalTime" name="follow_up_time" class="form-control" value="<?php echo date('H:i'); ?>">
                </div>
                <div class="form-group">
                    <label for="custFuModalStatus">Follow-Up Status</label>
                    <select id="custFuModalStatus" name="follow_up_status_id" class="form-control js-select2 w-full">
                        <option value="0">Select Status</option>
                        <?php foreach ($fuStatuses as $k => $v): ?>
                            <option value="<?php echo (int) $k; ?>"><?php echo htmlspecialchars((string) $v); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="custFuModalReason">Follow-Up Reason</label>
                    <select id="custFuModalReason" name="follow_up_reason_id" class="form-control js-select2 w-full">
                        <option value="0">Select Reason</option>
                        <?php foreach ($fuReasons as $k => $v): ?>
                            <option value="<?php echo (int) $k; ?>"><?php echo htmlspecialchars((string) $v); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="custFuModalThrough">Follow-Up Through</label>
                    <select id="custFuModalThrough" name="follow_up_through" class="form-control js-select2 w-full">
                        <option value="">Select</option>
                        <?php foreach ($fuThrough as $k => $v): ?>
                            <option value="<?php echo htmlspecialchars((string) $k); ?>"><?php echo htmlspecialchars((string) $v); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group fu-modal-span-2">
                    <label for="custFuModalDetails">Follow-Up Details</label>
                    <textarea id="custFuModalDetails" name="follow_up_details" class="form-control" rows="3" maxlength="1000" placeholder="Enter discussion summary / next action..."></textarea>
                </div>
            </div>
            <div class="confirm-modal-actions fu-modal-actions">
                <button type="button" class="btn-secondary" data-close-cust-fu>Cancel</button>
                <button type="submit" class="btn-primary" id="custFuModalSubmitBtn">
                    <i class="fa-solid fa-floppy-disk"></i> Save Follow-Up
                </button>
            </div>
        </form>
    </div>
</div>

<div class="confirm-modal is-brand" id="custFuListModal" hidden aria-hidden="true" role="dialog" aria-labelledby="custFuListTitle">
    <div class="confirm-modal-backdrop" data-close-cust-fulist></div>
    <div class="confirm-modal-box is-followup-modal is-fu-list-modal">
        <div class="fu-modal-head">
            <div class="fu-modal-title-wrap">
                <div class="fu-modal-icon"><i class="fa-solid fa-list"></i></div>
                <div>
                    <h3 id="custFuListTitle">Follow-Up List</h3>
                </div>
            </div>
            <div class="flex-center-gap10">
                <button type="button" class="btn-primary btn-sm" id="custFuListAddBtn"><i class="fa-solid fa-plus"></i> Add Followup</button>
                <button type="button" class="fu-modal-close" data-close-cust-fulist aria-label="Close">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
        </div>
        <div class="fu-modal-info" id="custFuListInfo"></div>
        <div id="custFuListContent" class="fu-list-content">
            <p class="crm-view-empty">Loading...</p>
        </div>
    </div>
</div>

<div class="confirm-modal is-brand" id="custFuResponseModal" hidden aria-hidden="true" role="dialog" aria-labelledby="custFuResponseTitle">
    <div class="confirm-modal-backdrop" data-close-cust-furesp></div>
    <div class="confirm-modal-box is-followup-modal modal-wide-650">
        <div class="fu-modal-head">
            <div class="fu-modal-title-wrap">
                <div class="fu-modal-icon"><i class="fa-solid fa-reply"></i></div>
                <div>
                    <h3 id="custFuResponseTitle">Add Followup Response</h3>
                </div>
            </div>
            <button type="button" class="fu-modal-close" data-close-cust-furesp aria-label="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <div class="fu-modal-info" id="custFuRespInfo"></div>
        <form id="custFuResponseForm" autocomplete="off" class="p-16">
            <input type="hidden" name="action" value="add_response">
            <input type="hidden" name="customer_id" id="custFuRespCustomerId" value="0">
            <input type="hidden" name="id" id="custFuRespFuId" value="0">
            <div class="form-group">
                <label for="custFuRespText">Response <span class="req">*</span></label>
                <textarea id="custFuRespText" name="response" class="form-control" rows="4" required placeholder="Response"></textarea>
            </div>
            <div class="form-group">
                <label for="custFuRespAction">Follow-up Action</label>
                <select id="custFuRespAction" name="follow_up_action" class="form-control">
                    <option value="">Follow-up Action</option>
                    <option value="Next Follow-up">Next Follow-up</option>
                    <option value="End Follow up">End Follow up</option>
                </select>
            </div>
            <div class="form-group" id="custFuRespStatusWrap">
                <label for="custFuRespStatus">Follow-Up Status <span class="req">*</span></label>
                <select id="custFuRespStatus" name="follow_up_status_id" class="form-control" required>
                    <option value="0">Select Status</option>
                    <?php foreach ($fuStatuses as $k => $v): ?>
                        <option value="<?php echo (int) $k; ?>"><?php echo htmlspecialchars((string) $v); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="confirm-modal-actions fu-modal-actions">
                <button type="button" class="btn-secondary" data-close-cust-furesp>Close</button>
                <button type="submit" class="btn-primary" id="custFuRespSubmitBtn"><i class="fa-solid fa-paper-plane"></i> Submit</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
    window.CRM_TOAST_MSG = <?php echo json_encode($toastMsg); ?>;
    window.CRM_TOAST_MAP = {
        added: 'Customer added successfully.',
        updated: 'Customer updated successfully.',
        deleted: 'Customer deleted successfully.',
        restored: 'Customer restored successfully.',
        converted: 'Inquiry converted to customer successfully.',
        already_customer: 'This inquiry was already converted to a customer.'
    };
    window.CUSTOMER_TOAST_MSG = window.CRM_TOAST_MSG;
    window.CUSTOMER_AJAX_URL = <?php echo json_encode(app_url('customers/ajax_list.php')); ?>;
    window.CUSTOMER_FOLLOWUP_URL = <?php echo json_encode(app_url('customers/ajax_followup.php')); ?>;
    window.CUSTOMER_CAN_EDIT = <?php echo $canEdit ? 'true' : 'false'; ?>;
    window.LOCATION_OPTIONS_URL = <?php echo json_encode(app_url('api/location/options.php')); ?>;
</script>
<?php
$extraJs = [
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js',
    'assets/js/location_cascade.js',
    'assets/js/customer_list.js',
];
require_once __DIR__ . '/../includes/footer.php';
