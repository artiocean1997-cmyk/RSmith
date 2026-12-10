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
$no = (string) ($row['leave_no'] ?? '');
if ($no === '' && !$isEdit && isLeaveNoAuto()) {
    $no = generateLeaveNo();
}
$empId = (int) ($row['user_id'] ?? 0);
$typeId = (int) ($row['leave_type_id'] ?? 0);
if ($leaveTypeRows === [] && $leaveTypeOptions !== []) {
    foreach ($leaveTypeOptions as $tid => $tlbl) {
        $leaveTypeRows[] = ['id' => (int) $tid, 'name' => (string) $tlbl, 'days_allowed' => 0];
    }
}
?>
<form method="post" action="<?php echo app_url('leave_applications/save.php'); ?>" class="crm-form" id="leaveForm" autocomplete="off">
    <input type="hidden" name="id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
    <div class="crm-row">
        <div class="col-md-3"><div class="form-group"><label>Leave No</label><input type="text" name="leave_no" class="form-control" value="<?php echo htmlspecialchars($no); ?>" <?php echo isLeaveNoAuto() ? 'readonly' : ''; ?>></div></div>
        <div class="col-md-4"><div class="form-group"><label>Employee</label>
            <?php if ($canPickUser): ?>
            <select name="user_id" class="form-control js-select2">
                <?php foreach ($userOptions as $uid => $label): ?>
                    <option value="<?php echo (int) $uid; ?>"<?php echo $empId === (int) $uid ? ' selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                <?php endforeach; ?>
            </select>
            <?php else: ?>
                <input type="hidden" name="user_id" value="<?php echo (int) ($empId > 0 ? $empId : (int) ($_SESSION['user_id'] ?? 0)); ?>">
                <input type="text" class="form-control" readonly value="<?php echo htmlspecialchars($userOptions[(int) ($_SESSION['user_id'] ?? 0)] ?? 'Me'); ?>">
            <?php endif; ?>
        </div></div>
        <div class="col-md-4"><div class="form-group"><label>Leave Type <span class="req">*</span></label>
            <select name="leave_type_id" id="leave_type_id" class="form-control js-select2" required>
                <option value="">Select</option>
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
        <div class="col-md-3"><div class="form-group"><label>From <span class="req">*</span></label><input type="date" name="from_date" id="leave_from_date" class="form-control" required value="<?php echo htmlspecialchars((string) ($row['from_date'] ?? '')); ?>"></div></div>
        <div class="col-md-3"><div class="form-group"><label>To <span class="req">*</span></label><input type="date" name="to_date" id="leave_to_date" class="form-control" required value="<?php echo htmlspecialchars((string) ($row['to_date'] ?? '')); ?>"></div></div>
    </div>
    <div class="form-group"><label>Reason</label><textarea name="reason" class="form-control" rows="3"><?php echo htmlspecialchars((string) ($row['reason'] ?? '')); ?></textarea></div>
    <p><button type="submit" class="btn-primary"><i class="fa-solid fa-check"></i> Submit Leave</button></p>
</form>
