<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permission_helper.php';
require_once __DIR__ . '/../includes/attendance_helper.php';
require_once __DIR__ . '/../includes/list_filter_ui.php';

requireLogin();
requireAccess('attendance', 'view');
ensureAttendanceTables();

// Web Mark/Edit hidden — attendance via mobile punch only
$canAdd = false;
$canDelete = canAccess('attendance', 'delete');
$userOptions = getAttendanceUserOptions();
$showUserFilter = isAdmin() || canAccess('attendance', 'all_data');
$pageTitle = 'Attendance';
$extraCss = ['https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css', 'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css'];
$useSidebar = true;
$sidebarActive = 'attendance';
require_once __DIR__ . '/../includes/header.php';
$toastMsg = isset($_GET['msg']) ? (['added' => 'Attendance saved.', 'updated' => 'Attendance updated.', 'deleted' => 'Attendance deleted.', 'restored' => 'Attendance restored.'][$_GET['msg']] ?? '') : '';
$today = date('Y-m-d');
$monthStart = date('Y-m-01');
?>
<main class="dashboard-main">
    <div class="page-toolbar flex-between">
        <a href="<?php echo app_url('dashboard.php'); ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <div class="toolbar-actions crm-list-tools">
            <?php echo crmListFilterToggleHtml('attFilterToggle', 'attFilterCard'); ?>
            <?php if ($canAdd): ?><a href="<?php echo app_url('attendance/add.php'); ?>" class="btn-primary"><i class="fa-solid fa-plus"></i> Mark Attendance</a><?php endif; ?>
        </div>
    </div>
    <div class="list-header"><div class="master-list-title"><div class="master-list-icon master-list-icon--teal"><i class="fa-solid fa-user-clock"></i></div><div><h1>Attendance</h1><p>Team attendance by date</p></div></div></div>
    <div class="data-card data-card-pad crm-filter-card" id="attFilterCard" hidden>
        <form id="attFilterForm" class="crm-filter-bar" data-default-from="<?php echo htmlspecialchars($monthStart); ?>" data-default-to="<?php echo htmlspecialchars($today); ?>">
            <div class="crm-row">
                <div class="col-md-2"><div class="form-group crm-filter-item"><label for="flt_date_from">From</label><input type="date" id="flt_date_from" class="form-control" value="<?php echo htmlspecialchars($monthStart); ?>"></div></div>
                <div class="col-md-2"><div class="form-group crm-filter-item"><label for="flt_date_to">To</label><input type="date" id="flt_date_to" class="form-control" value="<?php echo htmlspecialchars($today); ?>"></div></div>
                <?php if ($showUserFilter): ?>
                <div class="col-md-3"><div class="form-group crm-filter-item"><label for="flt_user_id">Employee</label>
                    <select id="flt_user_id" class="form-control js-select2"><option value="">All</option>
                        <?php foreach ($userOptions as $uid => $label): ?>
                            <option value="<?php echo (int) $uid; ?>"><?php echo htmlspecialchars($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div></div>
                <?php endif; ?>
                <div class="col-md-3"><div class="form-group crm-filter-item"><label for="flt_q">Search</label><input type="text" id="flt_q" class="form-control" placeholder="Status / remarks"></div></div>
                <?php if ($canDelete): ?><div class="col-md-2"><div class="form-group crm-filter-item"><label for="flt_record_status">Status</label><select id="flt_record_status" class="form-control"><option value="active" selected>Active</option><option value="inactive">Inactive</option><option value="all">All</option></select></div></div><?php endif; ?>
                <div class="col-md-2 crm-filter-actions"><button type="submit" class="btn-primary"><i class="fa-solid fa-filter"></i> Apply</button><button type="button" class="btn-secondary" id="attFilterReset"><i class="fa-solid fa-rotate-left"></i> Reset</button></div>
            </div>
        </form>
    </div>
    <div class="data-card data-card-pad crm-dt-shell"><table id="attTable" class="display data-table crm-dt-table w-full"><thead><tr><th>Sr.</th><th>Date</th><th>Employee</th><th>Status</th><th>In</th><th>Out</th><th>Worked</th><th>Remarks</th><th>Active</th><th>Action</th></tr></thead><tbody></tbody></table></div>
</main>

<div class="confirm-modal is-brand" id="attPunchModal" hidden aria-hidden="true" role="dialog" aria-labelledby="attPunchTitle">
    <div class="confirm-modal-backdrop" data-close-att-punch></div>
    <div class="confirm-modal-box is-wide" style="max-width:860px;width:94%;text-align:left;">
        <div class="flex-between" style="align-items:flex-start;gap:12px;margin-bottom:12px;">
            <div>
                <h2 id="attPunchTitle" style="margin:0;font-size:1.15rem;">Punch sessions</h2>
                <p id="attPunchSub" class="confirm-modal-msg" style="margin:6px 0 0;opacity:.8;"></p>
            </div>
            <button type="button" class="btn-secondary" data-close-att-punch aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div id="attPunchBody" style="max-height:65vh;overflow:auto;">
            <p class="crm-cell-empty">Loading…</p>
        </div>
    </div>
</div>

<script>
window.CRM_TOAST_MSG = <?php echo json_encode($toastMsg); ?>;
window.ATT_AJAX_URL = <?php echo json_encode(app_url('attendance/ajax_list.php')); ?>;
window.ATT_PUNCHES_URL = <?php echo json_encode(app_url('attendance/ajax_punches.php')); ?>;
</script>
<?php
$extraJs = ['https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js', 'https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js', 'assets/js/attendance_list.js'];
require_once __DIR__ . '/../includes/footer.php';