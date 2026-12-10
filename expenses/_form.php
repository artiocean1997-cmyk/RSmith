<?php
$row = $row ?? [];
$userOptions = $userOptions ?? [];
$categoryOptions = $categoryOptions ?? [];
$subcategoryRows = $subcategoryRows ?? [];
$formError = $formError ?? '';
$isEdit = !empty($isEdit);
$canPickUser = !empty($canPickUser);
if (!function_exists('isExpenseNoAuto')) {
    require_once __DIR__ . '/../includes/settings.php';
}
$no = (string) ($row['expense_no'] ?? '');
if ($no === '' && !$isEdit && isExpenseNoAuto()) {
    $no = generateExpenseNo();
}
$empId = (int) ($row['user_id'] ?? 0);
$catId = (int) ($row['category_id'] ?? 0);
$subId = (int) ($row['subcategory_id'] ?? 0);
$kmQty = (string) ($row['km_qty'] ?? '');
$attachment = trim((string) ($row['attachment'] ?? ''));
$attachmentUrl = '';
if ($attachment !== '') {
    $attachmentUrl = function_exists('app_url') ? app_url(expenseAttachmentPublicPath($attachment)) : $attachment;
}
?>
<form method="post" action="<?php echo app_url('expenses/save.php'); ?>" class="crm-form" id="expenseForm" autocomplete="off" enctype="multipart/form-data">
    <input type="hidden" name="id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
    <?php if ($formError !== ''): ?><div class="form-alert is-error mb-14"><?php echo htmlspecialchars($formError); ?></div><?php endif; ?>
    <div class="crm-row">
        <div class="col-md-3"><div class="form-group"><label>Expense No</label><input type="text" name="expense_no" class="form-control" value="<?php echo htmlspecialchars($no); ?>" <?php echo isExpenseNoAuto() ? 'readonly' : ''; ?>></div></div>
        <div class="col-md-3"><div class="form-group"><label>Date</label><input type="date" name="expense_date" class="form-control" value="<?php echo htmlspecialchars((string) ($row['expense_date'] ?? date('Y-m-d'))); ?>"></div></div>
        <div class="col-md-4"><div class="form-group"><label>Employee</label>
            <?php if ($canPickUser): ?>
            <select name="user_id" id="exp_user_id" class="form-control js-select2">
                <?php foreach ($userOptions as $uid => $label): ?>
                    <option value="<?php echo (int) $uid; ?>"<?php echo $empId === (int) $uid ? ' selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                <?php endforeach; ?>
            </select>
            <?php else: ?>
                <input type="hidden" name="user_id" id="exp_user_id" value="<?php echo (int) ($empId > 0 ? $empId : (int) ($_SESSION['user_id'] ?? 0)); ?>">
                <input type="text" class="form-control" readonly value="<?php echo htmlspecialchars($userOptions[(int) ($_SESSION['user_id'] ?? 0)] ?? 'Me'); ?>">
            <?php endif; ?>
        </div></div>
        <div class="col-md-4"><div class="form-group"><label>Category <span class="req">*</span></label>
            <select name="category_id" id="exp_category_id" class="form-control js-select2" required><option value="">—</option>
                <?php foreach ($categoryOptions as $cid => $clbl): ?>
                    <option value="<?php echo (int) $cid; ?>"<?php echo $catId === (int) $cid ? ' selected' : ''; ?>><?php echo htmlspecialchars($clbl); ?></option>
                <?php endforeach; ?>
            </select>
        </div></div>
        <div class="col-md-4"><div class="form-group"><label>Subcategory <span class="req">*</span></label>
            <select name="subcategory_id" id="exp_subcategory_id" class="form-control js-select2" required>
                <option value="">—</option>
                <?php foreach ($subcategoryRows as $sr):
                    $empCsv = implode(',', array_map('intval', $sr['employee_ids'] ?? []));
                    ?>
                    <option
                        value="<?php echo (int) ($sr['id'] ?? 0); ?>"
                        data-category-id="<?php echo (int) ($sr['category_id'] ?? 0); ?>"
                        data-expense-type="<?php echo htmlspecialchars((string) ($sr['expense_type'] ?? 'general')); ?>"
                        data-min-amount="<?php echo htmlspecialchars((string) ($sr['min_amount'] ?? '0')); ?>"
                        data-max-amount="<?php echo htmlspecialchars((string) ($sr['max_amount'] ?? '0')); ?>"
                        data-per-km-rate="<?php echo htmlspecialchars((string) ($sr['per_km_rate'] ?? '0')); ?>"
                        data-fix-amount="<?php echo htmlspecialchars((string) ($sr['fix_amount'] ?? '0')); ?>"
                        data-image-required="<?php echo (int) ($sr['is_image_required'] ?? 0); ?>"
                        data-employee-ids="<?php echo htmlspecialchars($empCsv); ?>"
                        <?php echo $subId === (int) ($sr['id'] ?? 0) ? ' selected' : ''; ?>
                    ><?php echo htmlspecialchars((string) ($sr['name'] ?? '')); ?></option>
                <?php endforeach; ?>
            </select>
            <small class="form-help" id="exp_sub_hint"></small>
        </div></div>
        <div class="col-md-3" id="exp_km_wrap" style="display:none;">
            <div class="form-group">
                <label>Kilometers <span class="req">*</span></label>
                <input type="number" step="0.01" min="0" name="km_qty" id="exp_km_qty" class="form-control" value="<?php echo htmlspecialchars($kmQty); ?>">
            </div>
        </div>
        <div class="col-md-3"><div class="form-group"><label>Amount (₹) <span class="req">*</span></label>
            <input type="number" step="0.01" min="0" name="amount" id="exp_amount" class="form-control" required value="<?php echo htmlspecialchars((string) ($row['amount'] ?? '')); ?>">
            <small class="form-help" id="exp_amount_hint"></small>
        </div></div>
        <div class="col-md-4" id="exp_image_wrap">
            <div class="form-group">
                <label>Bill / Receipt Image <span class="req" id="exp_image_req" style="display:none;">*</span></label>
                <input type="file" name="attachment" id="exp_attachment" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf,image/*">
                <?php if ($attachmentUrl !== ''): ?>
                    <small class="form-help">Current: <a href="<?php echo htmlspecialchars($attachmentUrl); ?>" target="_blank" rel="noopener">View file</a></small>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="form-group"><label>Description</label><textarea name="description" class="form-control" rows="3"><?php echo htmlspecialchars((string) ($row['description'] ?? '')); ?></textarea></div>
    <p><button type="submit" class="btn-primary"><i class="fa-solid fa-check"></i> Save Expense</button></p>
</form>
