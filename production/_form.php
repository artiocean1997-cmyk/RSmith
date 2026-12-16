<?php
$row = $row ?? [];
$items = $items ?? [];
$so = $so ?? [];
$isEdit = !empty($isEdit);
$formError = $formError ?? '';
$soId = (int) ($row['sales_order_id'] ?? 0);
$soNo = (string) ($row['sales_order_no'] ?? ($so['sales_order_no'] ?? ''));
?>
<form method="post" action="<?php echo app_url('production/save.php'); ?>" class="crm-form" id="productionForm">
    <input type="hidden" name="id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
    <input type="hidden" name="sales_order_id" value="<?php echo $soId; ?>">

    <?php if ($formError !== ''): ?>
        <div class="form-alert is-error mb-14" role="alert"><?php echo htmlspecialchars($formError); ?></div>
    <?php endif; ?>

    <div class="crm-row">
        <div class="col-md-3">
            <div class="form-group">
                <label>Production No</label>
                <input type="text" class="form-control" value="<?php echo htmlspecialchars((string) ($row['production_no'] ?? '')); ?>" readonly>
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                <label>Sales Order</label>
                <input type="text" class="form-control" value="<?php echo htmlspecialchars($soNo); ?>" readonly>
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                <label for="transfer_date">Transfer Date <span class="req">*</span></label>
                <input type="date" id="transfer_date" name="transfer_date" class="form-control" required
                       value="<?php echo htmlspecialchars((string) ($row['transfer_date'] ?? '')); ?>">
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                <label for="due_date">Due Date <span class="req">*</span></label>
                <input type="date" id="due_date" name="due_date" class="form-control" required
                       value="<?php echo htmlspecialchars((string) ($row['due_date'] ?? '')); ?>">
            </div>
        </div>
    </div>

    <div class="table-wrap">
        <table class="data-table w-full quo-items-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Qty</th>
                    <th>Unit</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($items === []): ?>
                <tr><td colspan="3" class="quo-empty-row">No products on this sales order.</td></tr>
            <?php else: ?>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td><?php echo htmlspecialchars((string) ($it['product_name'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars(number_format((float) ($it['qty'] ?? 0), 2)); ?></td>
                        <td><?php echo htmlspecialchars((string) ($it['unit'] ?? '')); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="form-group" style="margin-top:14px;">
        <label for="remarks">Remarks</label>
        <textarea id="remarks" name="remarks" class="form-control" rows="3"><?php echo htmlspecialchars((string) ($row['remarks'] ?? '')); ?></textarea>
    </div>
    <div class="form-actions" style="margin-top:12px;">
        <a href="<?php echo app_url('sales_orders/view.php?id=' . $soId); ?>" class="btn-secondary">Cancel</a>
        <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Production</button>
    </div>
</form>
