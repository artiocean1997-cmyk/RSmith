<?php
$row = $row ?? [];
$userOptions = $userOptions ?? [];
$statusOptions = $statusOptions ?? getAttendanceStatusOptions();
$formError = $formError ?? '';
$isEdit = !empty($isEdit);
$canPickUser = !empty($canPickUser);
$empId = (int) ($row['user_id'] ?? 0);
$attStatus = (string) ($row['attendance_status'] ?? 'Present');
?>
<form method="post" action="<?php echo app_url('attendance/save.php'); ?>" class="crm-form" autocomplete="off">
    <input type="hidden" name="id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
    <div class="crm-row">
        <div class="col-md-3"><div class="form-group"><label>Date <span class="req">*</span></label><input type="date" name="attendance_date" class="form-control" required value="<?php echo htmlspecialchars((string) ($row['attendance_date'] ?? date('Y-m-d'))); ?>"></div></div>
        <div class="col-md-4"><div class="form-group"><label>Employee <span class="req">*</span></label>
            <?php if ($canPickUser): ?>
            <select name="user_id" class="form-control js-select2" required>
                <option value="">Select</option>
                <?php foreach ($userOptions as $uid => $label): ?>
                    <option value="<?php echo (int) $uid; ?>"<?php echo $empId === (int) $uid ? ' selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                <?php endforeach; ?>
            </select>
            <?php else: ?>
                <input type="hidden" name="user_id" value="<?php echo (int) ($empId > 0 ? $empId : (int) ($_SESSION['user_id'] ?? 0)); ?>">
                <input type="text" class="form-control" readonly value="<?php echo htmlspecialchars($userOptions[(int) ($_SESSION['user_id'] ?? 0)] ?? 'Me'); ?>">
            <?php endif; ?>
        </div></div>
        <div class="col-md-3"><div class="form-group"><label>Status</label>
            <select name="attendance_status" class="form-control js-select2">
                <?php foreach ($statusOptions as $k => $lbl): ?>
                    <option value="<?php echo htmlspecialchars($k); ?>"<?php echo $attStatus === $k ? ' selected' : ''; ?>><?php echo htmlspecialchars($lbl); ?></option>
                <?php endforeach; ?>
            </select>
        </div></div>
        <div class="col-md-2"><div class="form-group"><label>Check In</label><input type="time" name="check_in" class="form-control" value="<?php echo htmlspecialchars(substr((string) ($row['check_in'] ?? ''), 0, 5)); ?>"></div></div>
        <div class="col-md-2"><div class="form-group"><label>Check Out</label><input type="time" name="check_out" class="form-control" value="<?php echo htmlspecialchars(substr((string) ($row['check_out'] ?? ''), 0, 5)); ?>"></div></div>
    </div>
    <div class="form-group"><label>Remarks</label><textarea name="remarks" class="form-control" rows="2"><?php echo htmlspecialchars((string) ($row['remarks'] ?? '')); ?></textarea></div>
    <p><button type="submit" class="btn-primary"><i class="fa-solid fa-check"></i> Save</button></p>
</form>