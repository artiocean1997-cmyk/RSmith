<?php
$row = $row ?? [];
$customerOptions = $customerOptions ?? [];
$warehouseOptions = $warehouseOptions ?? [];
$productOptions = $productOptions ?? [];
$formError = $formError ?? '';
$isEdit = !empty($isEdit);
$custId = (int) ($row['customer_id'] ?? 0);
$whId = (int) ($row['warehouse_id'] ?? 0);
$prodId = (int) ($row['product_id'] ?? 0);
$variantId = (int) ($row['variant_id'] ?? 0);
?>
<form method="post" action="<?php echo app_url('share_product_stock/save.php'); ?>" class="crm-form" autocomplete="off">
    <input type="hidden" name="id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
    <input type="hidden" name="variant_id" value="<?php echo $variantId; ?>">
    <?php if ($formError !== ''): ?><div class="form-alert is-error mb-14"><?php echo htmlspecialchars($formError); ?></div><?php endif; ?>
    <div class="crm-row">
        <div class="col-md-4"><div class="form-group"><label>Customer <span class="req">*</span></label>
            <select name="customer_id" class="form-control js-select2" required>
                <option value="">Select customer</option>
                <?php foreach ($customerOptions as $oid => $opt): ?>
                    <option value="<?php echo (int) $oid; ?>"<?php echo $custId === (int) $oid ? ' selected' : ''; ?>><?php echo htmlspecialchars((string) ($opt['label'] ?? '')); ?></option>
                <?php endforeach; ?>
            </select>
        </div></div>
        <div class="col-md-4"><div class="form-group"><label>Warehouse <span class="req">*</span></label>
            <select name="warehouse_id" class="form-control js-select2" required>
                <option value="">Select warehouse</option>
                <?php foreach ($warehouseOptions as $wid => $wlabel): ?>
                    <option value="<?php echo (int) $wid; ?>"<?php echo $whId === (int) $wid ? ' selected' : ''; ?>><?php echo htmlspecialchars($wlabel); ?></option>
                <?php endforeach; ?>
            </select>
        </div></div>
        <div class="col-md-4"><div class="form-group"><label>Product <span class="req">*</span></label>
            <select name="product_id" class="form-control js-select2" required>
                <option value="">Select product</option>
                <?php foreach ($productOptions as $optId => $opt): ?>
                    <option value="<?php echo (int) $optId; ?>"<?php echo $prodId === (int) $optId ? ' selected' : ''; ?>><?php echo htmlspecialchars((string) ($opt['label'] ?? $opt['name'] ?? '')); ?></option>
                <?php endforeach; ?>
            </select>
        </div></div>
        <div class="col-md-3"><div class="form-group"><label>Qty <span class="req">*</span></label><input type="number" step="0.001" min="0.001" name="qty" class="form-control" required value="<?php echo htmlspecialchars((string) ($row['qty'] ?? '1')); ?>"></div></div>
    </div>
    <div class="form-group"><label>Remarks</label><textarea name="remarks" class="form-control" rows="3"><?php echo htmlspecialchars((string) ($row['remarks'] ?? '')); ?></textarea></div>
    <p><button type="submit" class="btn-primary"><i class="fa-solid fa-check"></i> Save</button></p>
</form>