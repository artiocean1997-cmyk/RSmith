<?php
$row = $row ?? [];
$customerOptions = $customerOptions ?? [];
$userOptions = $userOptions ?? [];
$complainTypes = $complainTypes ?? [];
$statusOptions = $statusOptions ?? getComplainWorkflowStatusOptions();
$formError = $formError ?? '';
$isEdit = !empty($isEdit);
if (!function_exists('isComplainNoAuto')) {
    require_once __DIR__ . '/../includes/settings.php';
}
$no = (string) ($row['complain_no'] ?? '');
if ($no === '' && !$isEdit && isComplainNoAuto()) {
    $no = generateComplainNo();
}
$custId = (int) ($row['customer_id'] ?? 0);
$typeId = (int) ($row['complain_type_id'] ?? 0);
$assigned = (int) ($row['assigned_to'] ?? 0);
$wfStatus = (string) ($row['complain_status'] ?? 'Open');
?>
<form method="post" action="<?php echo app_url('complains/save.php'); ?>" class="crm-form" autocomplete="off">
    <input type="hidden" name="id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
    <?php if ($formError !== ''): ?><div class="form-alert is-error mb-14"><?php echo htmlspecialchars($formError); ?></div><?php endif; ?>

    <div class="crm-row">
        <div class="col-md-4">
            <div class="form-group">
                <label for="complain_no">Complain No</label>
                <input type="text" id="complain_no" name="complain_no" class="form-control"
                       value="<?php echo htmlspecialchars($no); ?>"
                       <?php echo isComplainNoAuto() ? 'readonly' : ''; ?>>
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                <label for="complain_date">Date</label>
                <input type="date" id="complain_date" name="complain_date" class="form-control"
                       value="<?php echo htmlspecialchars((string) ($row['complain_date'] ?? date('Y-m-d'))); ?>">
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                <label for="customer_id">Customer <span class="req">*</span></label>
                <select id="customer_id" name="customer_id" class="form-control js-select2" required>
                    <option value="">Select customer</option>
                    <?php foreach ($customerOptions as $oid => $opt): ?>
                        <option value="<?php echo (int) $oid; ?>"<?php echo $custId === (int) $oid ? ' selected' : ''; ?>>
                            <?php echo htmlspecialchars((string) ($opt['label'] ?? '')); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="complain_type_id">Complain Type</label>
                <select id="complain_type_id" name="complain_type_id" class="form-control js-select2">
                    <option value="0">—</option>
                    <?php foreach ($complainTypes as $ct): ?>
                        <option value="<?php echo (int) ($ct['id'] ?? 0); ?>"<?php echo $typeId === (int) ($ct['id'] ?? 0) ? ' selected' : ''; ?>>
                            <?php echo htmlspecialchars((string) ($ct['name'] ?? '')); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                <label for="complain_status">Workflow Status</label>
                <select id="complain_status" name="complain_status" class="form-control">
                    <?php foreach ($statusOptions as $st): ?>
                        <option value="<?php echo htmlspecialchars($st); ?>"<?php echo $wfStatus === $st ? ' selected' : ''; ?>>
                            <?php echo htmlspecialchars($st); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                <label for="assigned_to">Assigned To</label>
                <select id="assigned_to" name="assigned_to" class="form-control js-select2">
                    <option value="0">—</option>
                    <?php foreach ($userOptions as $uid => $label): ?>
                        <option value="<?php echo (int) $uid; ?>"<?php echo $assigned === (int) $uid ? ' selected' : ''; ?>>
                            <?php echo htmlspecialchars($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="col-md-12">
            <div class="form-group">
                <label for="subject">Subject <span class="req">*</span></label>
                <input type="text" id="subject" name="subject" class="form-control" maxlength="200" required
                       value="<?php echo htmlspecialchars((string) ($row['subject'] ?? '')); ?>">
            </div>
        </div>
        <div class="col-md-12">
            <div class="form-group">
                <label for="description">Description</label>
                <textarea id="description" name="description" class="form-control" rows="3"><?php echo htmlspecialchars((string) ($row['description'] ?? '')); ?></textarea>
            </div>
        </div>
        <div class="col-md-12">
            <div class="form-group">
                <label for="resolution_note">Resolution Note</label>
                <textarea id="resolution_note" name="resolution_note" class="form-control" rows="2"><?php echo htmlspecialchars((string) ($row['resolution_note'] ?? '')); ?></textarea>
            </div>
        </div>
    </div>

    <div class="form-actions" style="margin-top:12px;">
        <button type="submit" class="btn-primary"><i class="fa-solid fa-check"></i> Save Complain</button>
    </div>
</form>
