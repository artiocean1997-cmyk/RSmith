<?php
$row = $row ?? [];
$dispatchItems = $dispatchItems ?? [];
$soOptions = $soOptions ?? [];
$warehouseOptions = $warehouseOptions ?? [];
$isEdit = !empty($isEdit);
$formError = $formError ?? '';
$addStockUrl = $addStockUrl ?? '';
$stockShort = $stockShort ?? [];
if (!function_exists('isDispatchNoAuto')) {
    require_once __DIR__ . '/../includes/settings.php';
}
if ($warehouseOptions === [] && function_exists('getWarehouseOptions')) {
    $warehouseOptions = getWarehouseOptions();
}
$no = (string) ($row['dispatch_no'] ?? '');
if ($no === '' && !$isEdit && isDispatchNoAuto()) {
    $no = generateDispatchNo();
}
$soId = (int) ($row['sales_order_id'] ?? 0);
$warehouseId = (int) ($row['warehouse_id'] ?? 0);
$rows = $dispatchItems !== []
    ? $dispatchItems
    : [['sales_order_item_id' => 0, 'product_id' => 0, 'variant_id' => 0, 'product_name' => '', 'unit' => '', 'qty' => 0, 'order_qty' => 0, 'remaining_qty' => 0, 'stock_qty' => null]];
$soMeta = $soId > 0 && isset($soOptions[$soId]) ? $soOptions[$soId] : null;
$isStockError = $stockShort !== [] || ($formError !== '' && stripos($formError, 'Insufficient stock') !== false);
?>
<form method="post" action="<?php echo app_url('dispatch/save.php'); ?>" class="crm-form" id="dispatchForm"
      data-so-items-url="<?php echo htmlspecialchars(app_url('sales_orders/ajax_so_items.php')); ?>">
    <input type="hidden" name="id" value="<?php echo (int) ($row['id'] ?? 0); ?>">

    <?php if ($formError !== ''): ?>
        <div class="dsp-form-alert<?php echo $isStockError ? ' is-stock' : ''; ?>" role="alert" id="dispatchFormAlert">
            <div class="dsp-form-alert-icon" aria-hidden="true">
                <i class="fa-solid fa-circle-exclamation"></i>
            </div>
            <div class="dsp-form-alert-body">
                <?php if ($isStockError && $stockShort !== []): ?>
                    <div class="dsp-form-alert-title">Insufficient stock</div>
                    <ul class="dsp-form-alert-list">
                        <?php foreach ($stockShort as $s): ?>
                            <li>
                                <span class="dsp-form-alert-product"><?php echo htmlspecialchars((string) ($s['product_name'] ?? 'Product')); ?></span>
                                <span class="dsp-form-alert-meta">
                                    need <?php echo htmlspecialchars(number_format((float) ($s['need'] ?? 0), 2)); ?>,
                                    stock <?php echo htmlspecialchars(number_format((float) ($s['stock'] ?? 0), 2)); ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="dsp-form-alert-hint">
                        Remove those products from this dispatch (trash icon), or Add Stock, then save again.
                    </p>
                <?php else: ?>
                    <div class="dsp-form-alert-title"><?php echo $isStockError ? 'Insufficient stock' : 'Unable to save'; ?></div>
                    <p class="dsp-form-alert-text"><?php echo htmlspecialchars($formError); ?></p>
                <?php endif; ?>
            </div>
            <?php if ($addStockUrl !== ''): ?>
                <div class="dsp-form-alert-actions">
                    <a class="btn-primary dsp-form-alert-btn" href="<?php echo htmlspecialchars($addStockUrl); ?>">
                        <i class="fa-solid fa-boxes-stacked"></i> Add Stock
                    </a>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="crm-row">
        <div class="col-md-3">
            <div class="form-group">
                <label>Dispatch No</label>
                <input type="text" name="dispatch_no" class="form-control" value="<?php echo htmlspecialchars($no); ?>"
                    <?php echo isDispatchNoAuto() ? 'readonly' : ''; ?>>
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                <label>Dispatch Date</label>
                <input type="date" name="dispatch_date" class="form-control"
                       value="<?php echo htmlspecialchars((string) ($row['dispatch_date'] ?? date('Y-m-d'))); ?>">
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                <label>Expected Dispatch Date</label>
                <input type="date" name="expected_dispatch_date" class="form-control"
                       value="<?php echo htmlspecialchars((string) ($row['expected_dispatch_date'] ?? date('Y-m-d'))); ?>">
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                <label>Warehouse</label>
                <select name="warehouse_id" id="dispatch_warehouse_id" class="form-control" required>
                    <option value="">Select Warehouse</option>
                    <?php foreach ($warehouseOptions as $wid => $wl): ?>
                        <option value="<?php echo (int) $wid; ?>"<?php echo $warehouseId === (int) $wid ? ' selected' : ''; ?>>
                            <?php echo htmlspecialchars((string) $wl); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="col-md-6">
            <div class="form-group">
                <label>Sales Order</label>
                <?php if ($soId > 0): ?>
                    <input type="hidden" name="sales_order_id" value="<?php echo $soId; ?>">
                    <select id="dispatch_so_id" class="form-control" disabled>
                        <?php foreach ($soOptions as $oid => $opt): ?>
                            <?php if ((int) $oid === $soId): ?>
                            <option value="<?php echo (int) $oid; ?>" selected>
                                <?php echo htmlspecialchars((string) ($opt['label'] ?? '')); ?>
                            </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <?php if (!isset($soOptions[$soId])): ?>
                            <option value="<?php echo $soId; ?>" selected>#<?php echo $soId; ?></option>
                        <?php endif; ?>
                    </select>
                <?php else: ?>
                    <select name="sales_order_id" id="dispatch_so_id" class="form-control" required>
                        <option value="">Select</option>
                        <?php foreach ($soOptions as $oid => $opt): ?>
                            <option value="<?php echo (int) $oid; ?>">
                                <?php echo htmlspecialchars((string) ($opt['label'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                <label>Transport By</label>
                <input type="text" name="transport_by" class="form-control"
                       value="<?php echo htmlspecialchars((string) ($row['transport_by'] ?? ($soMeta['transport_by'] ?? ''))); ?>">
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                <label>Transporter Detail</label>
                <input type="text" name="transporter_detail" class="form-control"
                       value="<?php echo htmlspecialchars((string) ($row['transporter_detail'] ?? ($soMeta['transporter_detail'] ?? ''))); ?>">
            </div>
        </div>
    </div>

    <?php if ($soMeta): ?>
    <div class="crm-view-grid" style="margin: 8px 0 16px;">
        <div class="crm-view-item"><span class="crm-view-label">Customer</span>
            <span class="crm-view-value"><?php echo htmlspecialchars((string) ($soMeta['customer_name'] ?? '—')); ?></span></div>
        <?php if (!empty($soMeta['phone'])): ?>
        <div class="crm-view-item"><span class="crm-view-label">Phone</span>
            <span class="crm-view-value"><?php echo htmlspecialchars((string) $soMeta['phone']); ?></span></div>
        <?php endif; ?>
        <?php if (!empty($soMeta['billing_address'])): ?>
        <div class="crm-view-item"><span class="crm-view-label">Billing Address</span>
            <span class="crm-view-value"><?php echo nl2br(htmlspecialchars((string) $soMeta['billing_address'])); ?></span></div>
        <?php endif; ?>
        <?php if (!empty($soMeta['shipping_address'])): ?>
        <div class="crm-view-item"><span class="crm-view-label">Shipping Address</span>
            <span class="crm-view-value"><?php echo nl2br(htmlspecialchars((string) $soMeta['shipping_address'])); ?></span></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="table-wrap">
        <table class="data-table w-full quo-items-table" id="dispatchItemsTable">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Order Qty</th>
                    <th>Remaining</th>
                    <th>Stock</th>
                    <th>Dispatch Qty</th>
                    <th>Unit</th>
                    <th class="th-w-48"></th>
                </tr>
            </thead>
            <tbody id="dispatchItemsBody">
            <?php if ($rows === [] || (count($rows) === 1 && (int) ($rows[0]['product_id'] ?? 0) <= 0)): ?>
                <tr class="dispatch-empty-row" id="dispatchItemsEmpty">
                    <td colspan="7" class="quo-empty-row">No pending products to dispatch.</td>
                </tr>
            <?php else: ?>
            <?php foreach ($rows as $it):
                if ((int) ($it['product_id'] ?? 0) <= 0) {
                    continue;
                }
                $rem = (float) ($it['remaining_qty'] ?? $it['qty'] ?? 0);
                $ord = (float) ($it['order_qty'] ?? $it['qty'] ?? 0);
                $stk = array_key_exists('stock_qty', $it) && $it['stock_qty'] !== null
                    ? (float) $it['stock_qty'] : null;
                $dispQty = (float) ($it['qty'] ?? $rem);
                $noStock = ($stk !== null && $stk < 0.0005);
            ?>
                <tr class="dispatch-item-row<?php echo ($stk !== null && $dispQty > $stk + 0.0005) ? ' is-stock-short' : ''; ?><?php echo $noStock ? ' is-no-stock' : ''; ?>">
                    <td>
                        <?php echo htmlspecialchars((string) ($it['product_name'] ?? '')); ?>
                        <input type="hidden" name="sales_order_item_id[]" value="<?php echo (int) ($it['sales_order_item_id'] ?? 0); ?>">
                        <input type="hidden" name="product_id[]" value="<?php echo (int) ($it['product_id'] ?? 0); ?>">
                        <input type="hidden" name="variant_id[]" value="<?php echo (int) ($it['variant_id'] ?? 0); ?>">
                        <input type="hidden" name="product_name[]" value="<?php echo htmlspecialchars((string) ($it['product_name'] ?? '')); ?>">
                    </td>
                    <td><?php echo htmlspecialchars(number_format($ord, 2)); ?></td>
                    <td><?php echo htmlspecialchars(number_format($rem, 2)); ?></td>
                    <td>
                        <?php if ($stk === null): ?>
                            <span class="crm-cell-empty">—</span>
                        <?php else: ?>
                            <strong class="<?php echo $stk + 0.0005 < max($dispQty, 0.0001) ? 'text-danger' : ''; ?>">
                                <?php echo htmlspecialchars(number_format($stk, 2)); ?>
                            </strong>
                            <?php if ($stk + 0.0005 < max($dispQty, 0.0001) || $noStock):
                                $retPath = 'dispatch/' . (!empty($isEdit) ? ('edit.php?id=' . (int) ($row['id'] ?? 0)) : ('add.php?sales_order_id=' . (int) $soId))
                                    . '&warehouse_id=' . (int) $warehouseId;
                            ?>
                                <div><a class="crm-link" href="<?php echo htmlspecialchars(app_url(
                                    'product_stock/add.php?warehouse_id=' . $warehouseId
                                    . '&product_id=' . (int) ($it['product_id'] ?? 0)
                                    . '&variant_id=' . (int) ($it['variant_id'] ?? 0)
                                    . '&return=' . rawurlencode($retPath)
                                )); ?>">Add Stock</a></div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td>
                        <input type="number" step="0.01" min="0" max="<?php echo htmlspecialchars((string) $rem); ?>"
                               name="qty[]" class="form-control dispatch-qty"
                               value="<?php echo htmlspecialchars(number_format($dispQty, 2, '.', '')); ?>">
                    </td>
                    <td>
                        <input type="text" name="unit[]" class="form-control"
                               value="<?php echo htmlspecialchars((string) ($it['unit'] ?? '')); ?>" readonly>
                    </td>
                    <td class="text-center">
                        <button type="button" class="btn-sm btn-danger dispatch-remove-item" title="Remove from this dispatch">
                            <i class="fa-solid fa-trash"></i>
                        </button>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
        <p class="form-help" id="dispatchRemoveHint" style="margin-top:8px;">
            No stock? Remove that product from this dispatch, or Add Stock — then only remaining products show on next Create Dispatch.
        </p>
    </div>

    <div class="form-group" style="margin-top:14px;">
        <label>Remarks</label>
        <textarea name="remarks" class="form-control" rows="3"><?php echo htmlspecialchars((string) ($row['remarks'] ?? '')); ?></textarea>
    </div>
    <div class="form-actions" style="margin-top:12px;">
        <a href="<?php echo app_url('dispatch/index.php'); ?>" class="btn-secondary">Cancel</a>
        <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Dispatch</button>
    </div>
</form>
