<?php
$row = $row ?? [];
$listItems = $listItems ?? [];
$productOptions = $productOptions ?? [];
$poOptions = $poOptions ?? [];
$warehouseOptions = $warehouseOptions ?? [];
$transportByOptions = $transportByOptions ?? [];
$transporterDetailOptions = $transporterDetailOptions ?? [];
$vendorInfo = $vendorInfo ?? [];
$formError = $formError ?? '';
$isEdit = !empty($isEdit);
$fromPo = !empty($fromPo);
if (!function_exists('isInwardNoAuto')) {
    require_once __DIR__ . '/../includes/settings.php';
}
$no = (string) ($row['inward_no'] ?? '');
if ($no === '' && !$isEdit && isInwardNoAuto()) {
    $no = generateInwardNo();
}
$poId = (int) ($row['purchase_order_id'] ?? 0);
$whId = (int) ($row['warehouse_id'] ?? 0);
$companyName = (string) ($vendorInfo['company_name'] ?? (function_exists('getCompanySettings') ? (getCompanySettings()['company_name'] ?? 'Ocean CRM') : 'Ocean CRM'));
$vendorName = (string) ($vendorInfo['vendor_name'] ?? ($row['vendor_name'] ?? ''));
$vendorPhone = (string) ($vendorInfo['phone'] ?? '');
$vendorAddress = (string) ($vendorInfo['address'] ?? '');
$vendorState = (string) ($vendorInfo['state'] ?? '');
$curTransportBy = (string) ($row['transport_by'] ?? '');
$curTransporterDetail = (string) ($row['transporter_detail'] ?? '');
?>
<form method="post" action="<?php echo app_url('inwards/save.php'); ?>" class="crm-form" id="inwardForm" autocomplete="off">
    <input type="hidden" name="id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
    <input type="hidden" name="vendor_id" id="inwVendorId" value="<?php echo (int) ($row['vendor_id'] ?? 0); ?>">
    <input type="hidden" name="vendor_name" id="inwVendorName" value="<?php echo htmlspecialchars((string) ($row['vendor_name'] ?? '')); ?>">
    <?php if ($fromPo): ?>
        <input type="hidden" name="purchase_order_id" id="inwPo" value="<?php echo (int) $poId; ?>">
    <?php endif; ?>

    <?php if ($formError !== ''): ?>
        <div class="form-alert is-error mb-14"><?php echo htmlspecialchars($formError); ?></div>
    <?php endif; ?>

    <div class="crm-form-section inw-header-section">
        <div class="crm-row inw-header-grid">
            <div class="col-md-4">
                <div class="inw-vendor-card">
                    <div class="inw-vendor-row"><span>Company</span><strong id="inwInfoCompany"><?php echo htmlspecialchars($companyName); ?></strong></div>
                    <div class="inw-vendor-row"><span>Vendor</span><strong id="inwInfoVendor"><?php echo htmlspecialchars($vendorName !== '' ? $vendorName : '—'); ?></strong></div>
                    <div class="inw-vendor-row"><span>Phone</span><strong id="inwInfoPhone"><?php echo htmlspecialchars($vendorPhone !== '' ? $vendorPhone : '—'); ?></strong></div>
                    <div class="inw-vendor-row"><span>Address</span><strong id="inwInfoAddress"><?php echo htmlspecialchars($vendorAddress !== '' ? $vendorAddress : '—'); ?></strong></div>
                    <div class="inw-vendor-row"><span>State</span><strong id="inwInfoState"><?php echo htmlspecialchars($vendorState !== '' ? $vendorState : '—'); ?></strong></div>
                </div>
            </div>
            <div class="col-md-8">
                <div class="crm-row">
                    <?php if (!$fromPo && !$isEdit): ?>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="inwPo">Purchase Order</label>
                            <select name="purchase_order_id" id="inwPo" class="form-control js-select2" data-placeholder="Select PO">
                                <option value="0">Select approved PO</option>
                                <?php foreach ($poOptions as $pid => $popt): ?>
                                    <option value="<?php echo (int) $pid; ?>"<?php echo $poId === (int) $pid ? ' selected' : ''; ?>>
                                        <?php echo htmlspecialchars((string) ($popt['label'] ?? '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <?php elseif ($isEdit): ?>
                        <input type="hidden" name="purchase_order_id" id="inwPo" value="<?php echo (int) $poId; ?>">
                    <?php endif; ?>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="inward_no">Inward No <span class="req">*</span></label>
                            <input type="text" id="inward_no" name="inward_no" class="form-control is-readonly-soft"
                                   value="<?php echo htmlspecialchars($no); ?>"
                                   <?php echo isInwardNoAuto() ? 'readonly' : 'required'; ?>>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="inward_date">Inward Date <span class="req">*</span></label>
                            <input type="date" id="inward_date" name="inward_date" class="form-control" required
                                   value="<?php echo htmlspecialchars((string) ($row['inward_date'] ?? date('Y-m-d'))); ?>">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="transport_by">Transport By</label>
                            <select id="transport_by" name="transport_by" class="form-control js-select2">
                                <option value="">Select</option>
                                <?php foreach ($transportByOptions as $opt): ?>
                                    <?php $nm = (string) ($opt['name'] ?? ''); if ($nm === '') continue; ?>
                                    <option value="<?php echo htmlspecialchars($nm); ?>"
                                            data-id="<?php echo (int) ($opt['id'] ?? 0); ?>"
                                        <?php echo $curTransportBy === $nm ? ' selected' : ''; ?>>
                                        <?php echo htmlspecialchars($nm); ?>
                                    </option>
                                <?php endforeach; ?>
                                <?php if ($curTransportBy !== '' && !in_array($curTransportBy, array_column($transportByOptions, 'name'), true)): ?>
                                    <option value="<?php echo htmlspecialchars($curTransportBy); ?>" selected><?php echo htmlspecialchars($curTransportBy); ?></option>
                                <?php endif; ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="transporter_detail">Transporter Detail</label>
                            <select id="transporter_detail" name="transporter_detail" class="form-control js-select2">
                                <option value="">Select</option>
                                <?php foreach ($transporterDetailOptions as $opt): ?>
                                    <?php $nm = (string) ($opt['name'] ?? ''); if ($nm === '') continue; ?>
                                    <option value="<?php echo htmlspecialchars($nm); ?>"
                                            data-transport-by-id="<?php echo (int) ($opt['transport_by_id'] ?? 0); ?>"
                                        <?php echo $curTransporterDetail === $nm ? ' selected' : ''; ?>>
                                        <?php echo htmlspecialchars($nm); ?>
                                    </option>
                                <?php endforeach; ?>
                                <?php if ($curTransporterDetail !== '' && !in_array($curTransporterDetail, array_column($transporterDetailOptions, 'name'), true)): ?>
                                    <option value="<?php echo htmlspecialchars($curTransporterDetail); ?>" selected><?php echo htmlspecialchars($curTransporterDetail); ?></option>
                                <?php endif; ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="inwWh">Select Warehouse <span class="req">*</span></label>
                            <select name="warehouse_id" id="inwWh" class="form-control js-select2" required data-placeholder="Select warehouse">
                                <option value="">Select warehouse</option>
                                <?php foreach ($warehouseOptions as $wid => $wlabel): ?>
                                    <option value="<?php echo (int) $wid; ?>"<?php echo $whId === (int) $wid ? ' selected' : ''; ?>>
                                        <?php echo htmlspecialchars($wlabel); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="crm-form-section">
        <div class="table-wrap">
            <table class="data-table quo-items-table inw-items-table" id="inwItemsTable">
                <thead>
                    <tr>
                        <th class="inw-th-product">Product Name</th>
                        <th class="inw-th-desc">Product Description</th>
                        <th class="inw-th-unit">Unit</th>
                        <th class="inw-th-remain">PO Remaining Qty</th>
                        <th class="inw-th-avail">Available Qty</th>
                        <th class="inw-th-qty">Inward Qty</th>
                        <th class="inw-th-action"></th>
                    </tr>
                </thead>
                <tbody id="inwItemsBody">
                    <?php
                    $rows = $listItems !== [] ? $listItems : [];
                    if ($rows === []):
                    ?>
                    <tr class="quo-empty-row" id="inwItemsEmptyRow">
                        <td colspan="7" class="quo-empty-row">Select an approved purchase order to load items.</td>
                    </tr>
                    <?php else:
                        foreach ($rows as $it):
                            $pid = (int) ($it['product_id'] ?? 0);
                            $remain = (float) ($it['remaining_qty'] ?? ($it['qty'] ?? 0));
                            $avail = (float) ($it['available_qty'] ?? 0);
                            $qty = (float) ($it['qty'] ?? $remain);
                    ?>
                    <tr class="inw-item-row">
                        <td class="inw-td-product">
                            <input type="hidden" name="product_id[]" value="<?php echo $pid; ?>">
                            <input type="hidden" name="purchase_order_item_id[]" class="inw-po-item-id" value="<?php echo (int) ($it['purchase_order_item_id'] ?? 0); ?>">
                            <input type="hidden" name="product_name[]" class="inw-prod-name" value="<?php echo htmlspecialchars((string) ($it['product_name'] ?? '')); ?>">
                            <div class="inw-prod-label-wrap" title="<?php echo htmlspecialchars((string) ($it['product_name'] ?? '')); ?>"><?php echo htmlspecialchars((string) ($it['product_name'] ?? '')); ?></div>
                        </td>
                        <td>
                            <input type="text" name="product_description[]" class="form-control"
                                   value="<?php echo htmlspecialchars((string) ($it['product_description'] ?? '')); ?>"
                                   placeholder="">
                        </td>
                        <td>
                            <input type="text" name="unit[]" class="form-control inw-unit"
                                   value="<?php echo htmlspecialchars((string) ($it['unit'] ?? '')); ?>">
                        </td>
                        <td>
                            <input type="text" class="form-control is-readonly-soft inw-remain" readonly
                                   value="<?php echo htmlspecialchars(number_format($remain, 2, '.', '')); ?>">
                        </td>
                        <td>
                            <input type="text" class="form-control is-readonly-soft inw-avail" readonly
                                   value="<?php echo htmlspecialchars(number_format($avail, 2, '.', '')); ?>">
                        </td>
                        <td>
                            <input type="number" step="0.01" min="0.01" name="qty[]" class="form-control inw-qty"
                                   value="<?php echo htmlspecialchars(number_format($qty, 2, '.', '')); ?>">
                        </td>
                        <td class="text-center">
                            <button type="button" class="btn-sm btn-danger btn-remove-inw-row" title="Remove">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </td>
                    </tr>
                    <?php
                        endforeach;
                    endif;
                    ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="crm-form-section">
        <div class="form-group">
            <label for="remarks">Remarks</label>
            <textarea id="remarks" name="remarks" class="form-control js-ckeditor" rows="6"
                      placeholder="Start typing..."><?php echo htmlspecialchars((string) ($row['remarks'] ?? '')); ?></textarea>
        </div>
    </div>

    <div class="form-actions form-actions-end">
        <button type="submit" class="btn-primary"><i class="fa-solid fa-check"></i> Submit</button>
        <a href="<?php echo app_url($fromPo ? 'purchase_orders/index.php' : 'inwards/index.php'); ?>" class="btn-secondary">Back</a>
    </div>
</form>
<script>
window.INW_PO_ITEMS_URL = <?php echo json_encode(app_url('inwards/ajax_po_items.php')); ?>;
window.INW_FROM_PO = <?php echo $fromPo ? 'true' : 'false'; ?>;
</script>
