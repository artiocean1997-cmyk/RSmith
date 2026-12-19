<?php
$row = $row ?? [];
$userOptions = $userOptions ?? [];
$leaveTypeOptions = $leaveTypeOptions ?? [];
$leaveTypeRows = $leaveTypeRows ?? [];
$formError = $formError ?? '';
$isEdit = !empty($isEdit);
$canPickUser = !empty($canPickUser);
if (!function_exists('isLeaveNoAuto')) {
    require_once __DIR__ . '/../includes/settings.php';
}
$leaveNoAuto = isLeaveNoAuto();
$no = (string) ($row['leave_no'] ?? '');
$empId = (int) ($row['user_id'] ?? 0);
$typeId = (int) ($row['leave_type_id'] ?? 0);
if ($leaveTypeRows === [] && $leaveTypeOptions !== []) {
    foreach ($leaveTypeOptions as $tid => $tlbl) {
        $leaveTypeRows[] = ['id' => (int) $tid, 'name' => (string) $tlbl, 'days_allowed' => 0];
    }
}
$halfFull = strtolower((string) ($row['halfday_fullday'] ?? 'fullday')) === 'halfday' ? 'halfday' : 'fullday';
$firstSecond = strtolower((string) ($row['firsthalf_secondhalf'] ?? ''));
$fmtDt = static function ($v) {
    $norm = normalizeLeaveDateTime($v);
    return $norm !== '' ? date('d-m-Y H:i', strtotime($norm)) : '';
};
$fromVal = $fmtDt($row['fromdate_time'] ?? ($row['from_date'] ?? ''));
$toVal = $fmtDt($row['todate_time'] ?? '');
if ($toVal === '' && $halfFull === 'fullday' && !empty($row['to_date'])) {
    $toVal = $fmtDt($row['to_date']);
}
$reason = (string) ($row['leave_reason'] ?? ($row['reason'] ?? ''));
$leaveStatus = ucfirst(strtolower((string) ($row['leave_status'] ?? 'Pending')));
$rejectReason = (string) ($row['reject_reason'] ?? '');
$attachment = trim(str_replace('\\', '/', (string) ($row['attachment'] ?? '')));
?>
<form method="post" action="<?php echo app_url('leave_applications/save.php'); ?>" class="crm-form" id="leaveForm" autocomplete="off" enctype="multipart/form-data">
    <input type="hidden" name="id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
    <div class="crm-row">
        <?php if (!$leaveNoAuto): ?>
        <div class="col-md-4"><div class="form-group"><label>Leave No <span class="req">*</span></label><input type="text" name="leave_no" class="form-control" required value="<?php echo htmlspecialchars($no); ?>"<?php echo $isEdit ? ' readonly' : ''; ?>></div></div>
        <?php endif; ?>
        <?php if ($canPickUser): ?>
        <div class="col-md-4"><div class="form-group"><label>Team Person <span class="req">*</span></label>
            <select name="user_id" class="form-control js-select2" required>
                <option value="">Select Team Person</option>
                <?php foreach ($userOptions as $uid => $label): ?>
                    <option value="<?php echo (int) $uid; ?>"<?php echo $empId === (int) $uid ? ' selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                <?php endforeach; ?>
            </select>
        </div></div>
        <?php endif; ?>
        <div class="col-md-4"><div class="form-group"><label>Select Leave Type <span class="req">*</span></label>
            <select name="leave_type_id" id="leave_type_id" class="form-control js-select2" required>
                <option value="">Select Leave Type</option>
                <?php foreach ($leaveTypeRows as $lt): ?>
                    <option
                        value="<?php echo (int) ($lt['id'] ?? 0); ?>"
                        data-days-allowed="<?php echo htmlspecialchars((string) ($lt['days_allowed'] ?? '0')); ?>"
                        <?php echo $typeId === (int) ($lt['id'] ?? 0) ? ' selected' : ''; ?>
                    ><?php echo htmlspecialchars((string) ($lt['name'] ?? '')); ?></option>
                <?php endforeach; ?>
            </select>
            <small class="form-help" id="leave_type_hint"></small>
        </div></div>
        <div class="col-md-4"><div class="form-group"><label>Select Day <span class="req">*</span></label>
            <select name="halfday_fullday" id="leave_halfday_fullday" class="form-control" required>
                <option value="fullday"<?php echo $halfFull === 'fullday' ? ' selected' : ''; ?>>Full Day</option>
                <option value="halfday"<?php echo $halfFull === 'halfday' ? ' selected' : ''; ?>>Half Day</option>
            </select>
        </div></div>
        <div class="col-md-4" id="leave_first_second_wrap"<?php echo $halfFull === 'halfday' ? '' : ' hidden'; ?>><div class="form-group"><label>First Half / Second Half <span class="req">*</span></label>
            <select name="firsthalf_secondhalf" id="leave_firsthalf_secondhalf" class="form-control">
                <option value="">Select Day</option>
                <option value="firsthalf"<?php echo $firstSecond === 'firsthalf' ? ' selected' : ''; ?>>First Half</option>
                <option value="secondhalf"<?php echo $firstSecond === 'secondhalf' ? ' selected' : ''; ?>>Second Half</option>
            </select>
        </div></div>
        <div class="col-md-4"><div class="form-group"><label>From Date <span class="req">*</span></label>
            <input type="text" name="fromdate_time" id="leave_from_date" class="form-control js-leave-datetime" placeholder="DD-MM-YYYY HH:MM" required value="<?php echo htmlspecialchars($fromVal); ?>">
        </div></div>
        <div class="col-md-4" id="leave_to_wrap"<?php echo $halfFull === 'halfday' ? ' hidden' : ''; ?>><div class="form-group"><label>To Date <span class="req">*</span></label>
            <input type="text" name="todate_time" id="leave_to_date" class="form-control js-leave-datetime" placeholder="DD-MM-YYYY HH:MM" value="<?php echo htmlspecialchars($toVal); ?>">
        </div></div>
        <?php if ($canPickUser): ?>
        <div class="col-md-4"><div class="form-group"><label>Status</label>
            <select name="leave_status" id="leave_status" class="form-control">
                <?php foreach (['Pending', 'Approved', 'Rejected'] as $st): ?>
                    <option value="<?php echo $st; ?>"<?php echo $leaveStatus === $st ? ' selected' : ''; ?>><?php echo $st; ?></option>
                <?php endforeach; ?>
            </select>
        </div></div>
        <?php endif; ?>
        <div class="col-md-4"><div class="form-group"><label>Leave Reason <span class="req">*</span></label>
            <textarea name="leave_reason" class="form-control" rows="3" placeholder="Enter Leave Reason" required><?php echo htmlspecialchars($reason); ?></textarea>
        </div></div>
        <?php if ($canPickUser): ?>
        <div class="col-md-4" id="leave_reject_wrap"<?php echo $leaveStatus === 'Rejected' ? '' : ' hidden'; ?>><div class="form-group"><label>Rejection Reason</label>
            <textarea name="reject_reason" class="form-control" rows="3" placeholder="Enter Rejection Reason"><?php echo htmlspecialchars($rejectReason); ?></textarea>
        </div></div>
        <?php endif; ?>
        <div class="col-md-4"><div class="form-group"><label>Attachment</label>
            <input type="file" name="attachment" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf,image/*">
            <?php if ($attachment !== ''): ?>
                <small class="form-help">Current: <a href="<?php echo htmlspecialchars(app_url($attachment)); ?>" target="_blank" rel="noopener">View file</a></small>
            <?php endif; ?>
        </div></div>
    </div>
    <p><button type="submit" class="btn-primary"><i class="fa-solid fa-check"></i> Submit Leave</button></p>
</form>
