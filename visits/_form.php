<?php
$row = $row ?? [];
$customerOptions = $customerOptions ?? [];
$userOptions = $userOptions ?? [];
$formError = $formError ?? '';
$isEdit = !empty($isEdit);
if (!function_exists('isVisitNoAuto')) {
    require_once __DIR__ . '/../includes/settings.php';
}
$no = (string) ($row['visit_no'] ?? '');
if ($no === '' && !$isEdit && isVisitNoAuto()) {
    $no = generateVisitNo();
}
$custId = (int) ($row['customer_id'] ?? 0);
$visitedBy = (int) ($row['visited_by'] ?? 0);
?>
<form method="post" action="<?php echo app_url('visits/save.php'); ?>" class="crm-form" autocomplete="off">
    <input type="hidden" name="id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
    <?php if ($formError !== ''): ?><div class="form-alert is-error mb-14"><?php echo htmlspecialchars($formError); ?></div><?php endif; ?>
    <div class="crm-row">
        <div class="col-md-3"><div class="form-group"><label>Visit No</label><input type="text" name="visit_no" class="form-control" value="<?php echo htmlspecialchars($no); ?>" <?php echo isVisitNoAuto() ? 'readonly' : ''; ?>></div></div>
        <div class="col-md-3"><div class="form-group"><label>Visit Date</label><input type="date" name="visit_date" class="form-control" value="<?php echo htmlspecialchars((string) ($row['visit_date'] ?? date('Y-m-d'))); ?>"></div></div>
        <div class="col-md-4"><div class="form-group"><label>Customer <span class="req">*</span></label>
            <select name="customer_id" class="form-control js-select2" required>
                <option value="">Select customer</option>
                <?php foreach ($customerOptions as $oid => $opt): ?>
                    <option value="<?php echo (int) $oid; ?>"<?php echo $custId === (int) $oid ? ' selected' : ''; ?>><?php echo htmlspecialchars((string) ($opt['label'] ?? '')); ?></option>
                <?php endforeach; ?>
            </select>
        </div></div>
        <div class="col-md-4"><div class="form-group"><label>Visited By</label>
            <select name="visited_by" class="form-control js-select2">
                <option value="0">—</option>
                <?php foreach ($userOptions as $uid => $label): ?>
                    <option value="<?php echo (int) $uid; ?>"<?php echo $visitedBy === (int) $uid ? ' selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                <?php endforeach; ?>
            </select>
        </div></div>
        <div class="col-md-6"><div class="form-group"><label>Purpose</label><input type="text" name="purpose" class="form-control" maxlength="255" value="<?php echo htmlspecialchars((string) ($row['purpose'] ?? '')); ?>"></div></div>
    </div>
    <div class="form-group"><label>Notes</label><textarea name="notes" class="form-control" rows="3"><?php echo htmlspecialchars((string) ($row['notes'] ?? '')); ?></textarea></div>
    <p><button type="submit" class="btn-primary"><i class="fa-solid fa-check"></i> Save Visit</button></p>
</form>