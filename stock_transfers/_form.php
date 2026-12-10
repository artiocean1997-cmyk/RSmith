<?php
$row = $row ?? [];
$listItems = $listItems ?? [];
$productOptions = $productOptions ?? [];
$warehouseOptions = $warehouseOptions ?? [];
$formError = $formError ?? '';
$isEdit = !empty($isEdit);
if (!function_exists('isStockTransferNoAuto')) {
    require_once __DIR__ . '/../includes/settings.php';
}
$no = (string) ($row['transfer_no'] ?? '');
if ($no === '' && !$isEdit && isStockTransferNoAuto()) {
    $no = generateStockTransferNo();
}
$fromWh = (int) ($row['from_warehouse_id'] ?? 0);
$toWh = (int) ($row['to_warehouse_id'] ?? 0);
$ts = (string) ($row['transfer_status'] ?? 'Pending');
?>
<form method="post" action="<?php echo app_url('stock_transfers/save.php'); ?>" class="crm-form" autocomplete="off">
    <input type="hidden" name="id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
    <?php if ($formError !== ''): ?><div class="form-alert is-error mb-14"><?php echo htmlspecialchars($formError); ?></div><?php endif; ?>
    <div class="crm-row">
        <div class="col-md-3"><div class="form-group"><label>Transfer No</label><input type="text" name="transfer_no" class="form-control" value="<?php echo htmlspecialchars($no); ?>" <?php echo isStockTransferNoAuto() ? 'readonly' : ''; ?>></div></div>
        <div class="col-md-2"><div class="form-group"><label>Date</label><input type="date" name="transfer_date" class="form-control" value="<?php echo htmlspecialchars((string) ($row['transfer_date'] ?? date('Y-m-d'))); ?>"></div></div>
        <div class="col-md-3"><div class="form-group"><label>From Warehouse</label><select name="from_warehouse_id" class="form-control js-select2" required><option value="">Select</option><?php foreach ($warehouseOptions as $wid => $wlabel): ?><option value="<?php echo (int) $wid; ?>"<?php echo $fromWh === (int) $wid ? ' selected' : ''; ?>><?php echo htmlspecialchars($wlabel); ?></option><?php endforeach; ?></select></div></div>
        <div class="col-md-3"><div class="form-group"><label>To Warehouse</label><select name="to_warehouse_id" class="form-control js-select2" required><option value="">Select</option><?php foreach ($warehouseOptions as $wid => $wlabel): ?><option value="<?php echo (int) $wid; ?>"<?php echo $toWh === (int) $wid ? ' selected' : ''; ?>><?php echo htmlspecialchars($wlabel); ?></option><?php endforeach; ?></select></div></div>
        <div class="col-md-3"><div class="form-group"><label>Status</label><select name="transfer_status" class="form-control"><option value="Pending"<?php echo $ts === 'Pending' ? ' selected' : ''; ?>>Pending</option><option value="Completed"<?php echo $ts === 'Completed' ? ' selected' : ''; ?>>Completed</option></select></div></div>
    </div>
    <div class="form-group"><label>Remarks</label><textarea name="remarks" class="form-control" rows="2"><?php echo htmlspecialchars((string) ($row['remarks'] ?? '')); ?></textarea></div>
    <h3 class="crm-form-section-title"><i class="fa-solid fa-cubes"></i> Items</h3>
    <div class="table-wrap"><table class="data-table w-full" id="stItemsTable"><thead><tr><th>Product</th><th>Qty</th><th>Unit</th><th></th></tr></thead><tbody>
    <?php $rows = $listItems !== [] ? $listItems : [['product_id' => 0, 'qty' => 1, 'unit' => '']];
    foreach ($rows as $it): $pid = (int) ($it['product_id'] ?? 0); ?>
        <tr class="st-item-row"><td><select name="product_id[]" class="form-control js-st-product"><option value="">Select</option><?php foreach ($productOptions as $optId => $opt): ?><option value="<?php echo (int) $optId; ?>" data-unit="<?php echo htmlspecialchars((string) ($opt['unit'] ?? '')); ?>"<?php echo $pid === (int) $optId ? ' selected' : ''; ?>><?php echo htmlspecialchars((string) ($opt['label'] ?? $opt['name'] ?? '')); ?></option><?php endforeach; ?></select><input type="hidden" name="variant_id[]" value="<?php echo (int) ($it['variant_id'] ?? 0); ?>"></td><td><input type="number" step="0.01" name="qty[]" class="form-control" value="<?php echo htmlspecialchars((string) ($it['qty'] ?? '1')); ?>"></td><td><input type="text" name="unit[]" class="form-control st-unit" value="<?php echo htmlspecialchars((string) ($it['unit'] ?? '')); ?>"></td><td><button type="button" class="btn-icon btn-remove-st-row"><i class="fa-solid fa-xmark"></i></button></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <button type="button" class="btn-secondary" id="stAddRow"><i class="fa-solid fa-plus"></i> Add Row</button>
    <p><button type="submit" class="btn-primary"><i class="fa-solid fa-check"></i> Save Transfer</button></p>
</form>