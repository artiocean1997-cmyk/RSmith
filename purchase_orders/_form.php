<?php
$row = $row ?? [];
$listItems = $listItems ?? [];
$productOptions = $productOptions ?? [];
$vendorOptions = $vendorOptions ?? [];
$warehouseOptions = $warehouseOptions ?? [];
$formError = $formError ?? '';
$isEdit = !empty($isEdit);
if (!function_exists('isPurchaseOrderNoAuto')) {
    require_once __DIR__ . '/../includes/settings.php';
}
if (!function_exists('getIndiaCountryId')) {
    require_once __DIR__ . '/../includes/master_helper.php';
}
$autoNo = isPurchaseOrderNoAuto();
$no = (string) ($row['po_no'] ?? '');
if ($no === '' && !$isEdit && $autoNo) {
    $no = generatePurchaseOrderNo();
}
$poDate = (string) ($row['po_date'] ?? date('Y-m-d'));
if ($poDate !== '' && strtotime($poDate)) {
    $poDate = date('Y-m-d', strtotime($poDate));
}
$vendorId = (int) ($row['vendor_id'] ?? 0);
$whId = (int) ($row['warehouse_id'] ?? 0);
$listItems = array_values(array_filter($listItems, static function ($it) {
    return (int) ($it['product_id'] ?? 0) > 0;
}));

$indiaCountryId = function_exists('getIndiaCountryId') ? getIndiaCountryId() : 0;
$gujaratStateId = function_exists('getGujaratStateId') ? getGujaratStateId() : 0;
$selectedCountryId = (int) (($vendorId > 0 && isset($vendorOptions[$vendorId]['country_id']))
    ? $vendorOptions[$vendorId]['country_id']
    : 0);
$selectedStateId = (int) (($vendorId > 0 && isset($vendorOptions[$vendorId]['state_id']))
    ? $vendorOptions[$vendorId]['state_id']
    : 0);
$showGstUi = function_exists('isIndiaCountryId') ? isIndiaCountryId($selectedCountryId) : true;
$isIgstUi = $showGstUi && function_exists('isIgstForCustomerState') && isIgstForCustomerState($selectedStateId);
$gstTableClass = !$showGstUi ? ' is-gst-off' : ($isIgstUi ? ' is-gst-igst' : ' is-gst-cgst');
$currencySymbol = ($vendorId > 0 && !empty($vendorOptions[$vendorId]['currency_symbol']))
    ? (string) $vendorOptions[$vendorId]['currency_symbol']
    : (function_exists('getCountryCurrencySymbol') ? getCountryCurrencySymbol($selectedCountryId) : '₹');

$applyGst = true;
if (!$showGstUi) {
    $applyGst = false;
} elseif (array_key_exists('apply_gst', $row)) {
    $applyGst = ((int) $row['apply_gst'] === 1);
} elseif ($isEdit && !empty($listItems) && (float) ($row['tax_total'] ?? 0) <= 0) {
    $applyGst = false;
}
?>
<form method="post" action="<?php echo app_url('purchase_orders/save.php'); ?>" class="crm-form" id="poForm" autocomplete="off"
      data-india-country-id="<?php echo (int) $indiaCountryId; ?>"
      data-gujarat-state-id="<?php echo (int) $gujaratStateId; ?>">
    <input type="hidden" name="id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
    <?php if ($formError !== ''): ?>
        <div class="form-alert is-error mb-14"><?php echo htmlspecialchars($formError); ?></div>
    <?php endif; ?>

    <div class="crm-form-section">
        <h3 class="crm-form-section-title"><i class="fa-solid fa-file-invoice"></i> Purchase Order Details</h3>
        <div class="crm-row">
            <div class="col-md-3">
                <div class="form-group">
                    <label for="po_no">PO No <?php if (!$autoNo): ?><span class="req">*</span><?php endif; ?></label>
                    <input type="text" id="po_no" name="po_no" class="form-control is-readonly-soft"
                           value="<?php echo htmlspecialchars($no); ?>"
                           <?php echo $autoNo ? 'readonly' : 'required'; ?>
                           placeholder="PO-YYYY-0001">
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-group">
                    <label for="po_date">PO Date <span class="req">*</span></label>
                    <input type="date" id="po_date" name="po_date" class="form-control" required
                           value="<?php echo htmlspecialchars($poDate); ?>">
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-group">
                    <label for="poVendor">Vendor <span class="req">*</span></label>
                    <select name="vendor_id" id="poVendor" class="form-control js-select2" required
                            data-placeholder="Select vendor">
                        <option value="">Select vendor</option>
                        <?php foreach ($vendorOptions as $vid => $vopt): ?>
                            <option value="<?php echo (int) $vid; ?>"
                                    data-name="<?php echo htmlspecialchars((string) ($vopt['name'] ?? '')); ?>"
                                    data-gstin="<?php echo htmlspecialchars((string) ($vopt['gstin'] ?? '')); ?>"
                                    data-country-id="<?php echo (int) ($vopt['country_id'] ?? 0); ?>"
                                    data-state-id="<?php echo (int) ($vopt['state_id'] ?? 0); ?>"
                                    data-currency-symbol="<?php echo htmlspecialchars((string) ($vopt['currency_symbol'] ?? '₹')); ?>"
                                    <?php echo $vendorId === (int) $vid ? ' selected' : ''; ?>>
                                <?php echo htmlspecialchars((string) ($vopt['label'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="vendor_name" id="poVendorName"
                           value="<?php echo htmlspecialchars((string) ($row['vendor_name'] ?? '')); ?>">
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-group">
                    <label for="warehouse_id">Warehouse <span class="req">*</span></label>
                    <select id="warehouse_id" name="warehouse_id" class="form-control js-select2" required
                            data-placeholder="Select warehouse">
                        <option value="">Select warehouse</option>
                        <?php foreach ($warehouseOptions as $wid => $wlabel): ?>
                            <option value="<?php echo (int) $wid; ?>"<?php echo $whId === (int) $wid ? ' selected' : ''; ?>>
                                <?php echo htmlspecialchars($wlabel); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="col-md-4 js-gst-block<?php echo $showGstUi ? '' : ' is-gst-off'; ?>">
                <div class="form-group">
                    <label>Tax</label>
                    <label class="inq-same-phone-check" for="apply_gst">
                        <input type="hidden" name="apply_gst" value="0">
                        <input type="checkbox" id="apply_gst" name="apply_gst" value="1" <?php echo $applyGst ? 'checked' : ''; ?>>
                        <span>Apply GST</span>
                    </label>
                </div>
            </div>
        </div>
    </div>

    <div class="crm-form-section">
        <div class="flex-between items-center mb-10">
            <h3 class="crm-form-section-title m-0"><i class="fa-solid fa-boxes-stacked"></i> Items</h3>
        </div>
        <div class="quo-pd-picker">
            <label for="poProductPicker">Add Product</label>
            <select id="poProductPicker" class="form-control js-select2"
                    data-placeholder="Search &amp; select product...">
                <option value="">Search &amp; select product...</option>
                <?php if (empty($productOptions)): ?>
                    <option value="" disabled>No active products found</option>
                <?php else: ?>
                    <?php foreach ($productOptions as $opid => $op):
                        $variants = !empty($op['variants']) && is_array($op['variants']) ? $op['variants'] : [];
                        if ($variants !== []):
                            foreach ($variants as $v):
                                $vLabel = (string) ($v['label'] ?? (function_exists('crmProductOptionLabel') ? crmProductOptionLabel($op, $v) : ((string) ($op['name'] ?? '') . ' - ' . (string) ($v['name'] ?? ''))));
                                $vPrice = (float) ($v['price'] ?? 0);
                                if ($vPrice <= 0) {
                                    $vPrice = (float) ($op['price'] ?? 0);
                                }
                    ?>
                        <option value="<?php echo (int) $opid; ?>:<?php echo (int) $v['id']; ?>"
                                data-product-id="<?php echo (int) $opid; ?>"
                                data-variant-id="<?php echo (int) $v['id']; ?>"
                                data-hsn="<?php echo htmlspecialchars((string) ($op['hsn'] ?? '')); ?>"
                                data-unit="<?php echo htmlspecialchars((string) ($op['unit'] ?? '')); ?>"
                                data-price="<?php echo htmlspecialchars((string) $vPrice); ?>"
                                data-gst-rate="<?php echo htmlspecialchars((string) ($op['gst_rate'] ?? 0)); ?>">
                            <?php echo htmlspecialchars($vLabel); ?>
                        </option>
                    <?php
                            endforeach;
                        else:
                    ?>
                        <option value="<?php echo (int) $opid; ?>:0"
                                data-product-id="<?php echo (int) $opid; ?>"
                                data-variant-id="0"
                                data-hsn="<?php echo htmlspecialchars((string) ($op['hsn'] ?? '')); ?>"
                                data-unit="<?php echo htmlspecialchars((string) ($op['unit'] ?? '')); ?>"
                                data-price="<?php echo htmlspecialchars((string) ($op['price'] ?? 0)); ?>"
                                data-gst-rate="<?php echo htmlspecialchars((string) ($op['gst_rate'] ?? 0)); ?>">
                            <?php echo htmlspecialchars((string) ($op['label'] ?? $op['name'] ?? '')); ?>
                        </option>
                    <?php
                        endif;
                    endforeach; ?>
                <?php endif; ?>
            </select>
            <small class="form-help"><?php echo count($productOptions); ?> product(s) available</small>
        </div>

        <div class="table-wrap">
            <table class="data-table quo-items-table<?php echo $gstTableClass; ?>" id="poItemsTable">
                <thead>
                    <tr>
                        <th class="quo-th-product">Product</th>
                        <th class="quo-th-hsn">HSN</th>
                        <th class="quo-th-unit">Unit</th>
                        <th class="quo-th-qty">Qty</th>
                        <th class="quo-th-rate js-currency-rate-head">Rate (<?php echo htmlspecialchars($currencySymbol); ?>)</th>
                        <th class="quo-th-gst js-gst-col">GST%</th>
                        <th class="quo-th-cgst js-cgst-col">CGST</th>
                        <th class="quo-th-sgst js-sgst-col">SGST</th>
                        <th class="quo-th-igst js-igst-col">IGST</th>
                        <th class="quo-th-amount js-currency-amount-head">Amount (<?php echo htmlspecialchars($currencySymbol); ?>)</th>
                        <th class="quo-th-action"></th>
                    </tr>
                </thead>
                <tbody id="poItemsBody">
                    <tr class="quo-empty-row" id="poItemsEmptyRow" <?php echo !empty($listItems) ? 'hidden' : ''; ?>>
                        <td colspan="<?php echo !$showGstUi ? '7' : ($isIgstUi ? '9' : '10'); ?>" class="quo-empty-row">Select a product above to add it to the grid.</td>
                    </tr>
                    <?php foreach ($listItems as $it):
                        $pid = (int) ($it['product_id'] ?? 0);
                        $vid = (int) ($it['variant_id'] ?? 0);
                        $qty = (float) ($it['qty'] ?? 1);
                        $rate = (float) ($it['rate'] ?? 0);
                        $baseAmount = round($qty * $rate, 2);
                        $prodLabel = function_exists('crmProductLineLabel')
                            ? crmProductLineLabel($pid, $vid, $productOptions, (string) ($it['product_name'] ?? ''))
                            : (string) ($it['product_name'] ?? ($productOptions[$pid]['label'] ?? ('#' . $pid)));
                        $itemHsn = trim((string) ($it['hsn'] ?? ($productOptions[$pid]['hsn'] ?? '')));
                        $itemUnit = trim((string) ($it['unit'] ?? ($productOptions[$pid]['unit'] ?? '')));
                        $itemGst = (float) ($it['gst_rate'] ?? ($productOptions[$pid]['gst_rate'] ?? 0));
                        $itemTax = ($showGstUi && $applyGst)
                            ? (float) ($it['tax_amount'] ?? round($baseAmount * $itemGst / 100, 2))
                            : 0.0;
                        $halfTax = round($itemTax / 2, 2);
                        $displayAmount = ($showGstUi && $applyGst) ? round($baseAmount + $itemTax, 2) : $baseAmount;
                    ?>
                    <tr class="quo-item-row" data-base-amount="<?php echo htmlspecialchars(number_format($baseAmount, 2, '.', '')); ?>">
                        <td class="quo-td-product">
                            <input type="hidden" name="product_id[]" value="<?php echo $pid; ?>">
                            <input type="hidden" name="variant_id[]" value="<?php echo (int) ($it['variant_id'] ?? 0); ?>">
                            <span class="quo-prod-name"><?php echo htmlspecialchars($prodLabel); ?></span>
                        </td>
                        <td class="quo-td-hsn">
                            <input type="text" name="hsn[]" class="form-control quo-hsn" maxlength="40" readonly
                                   value="<?php echo htmlspecialchars($itemHsn); ?>" placeholder="HSN">
                        </td>
                        <td class="quo-td-unit">
                            <input type="text" name="unit[]" class="form-control quo-unit" maxlength="40" readonly
                                   value="<?php echo htmlspecialchars($itemUnit); ?>" placeholder="Unit">
                        </td>
                        <td class="quo-td-qty">
                            <input type="number" name="qty[]" class="form-control quo-qty" min="0.01" step="0.01"
                                   value="<?php echo htmlspecialchars(rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.') ?: '1'); ?>">
                        </td>
                        <td class="quo-td-rate">
                            <input type="number" name="rate[]" class="form-control quo-rate" min="0" step="0.01"
                                   value="<?php echo htmlspecialchars(number_format($rate, 2, '.', '')); ?>">
                        </td>
                        <td class="quo-td-gst js-gst-col">
                            <input type="hidden" name="gst_rate[]" class="po-gst-hidden" value="<?php echo htmlspecialchars(number_format($showGstUi ? $itemGst : 0, 2, '.', '')); ?>">
                            <input type="text" class="form-control quo-gst-rate" readonly
                                   value="<?php echo number_format($showGstUi ? $itemGst : 0, 2, '.', ''); ?>">
                        </td>
                        <td class="quo-td-cgst js-cgst-col">
                            <input type="text" class="form-control quo-cgst-amount" readonly
                                   value="<?php echo number_format($isIgstUi ? 0 : $halfTax, 2, '.', ''); ?>">
                        </td>
                        <td class="quo-td-sgst js-sgst-col">
                            <input type="text" class="form-control quo-sgst-amount" readonly
                                   value="<?php echo number_format($isIgstUi ? 0 : $halfTax, 2, '.', ''); ?>">
                        </td>
                        <td class="quo-td-igst js-igst-col">
                            <input type="text" class="form-control quo-igst-amount" readonly
                                   value="<?php echo number_format($isIgstUi ? $itemTax : 0, 2, '.', ''); ?>">
                        </td>
                        <td class="quo-td-tax js-gst-col" hidden>
                            <input type="text" class="form-control quo-tax-amount" readonly
                                   value="<?php echo number_format($itemTax, 2, '.', ''); ?>">
                        </td>
                        <td class="quo-td-amount">
                            <input type="text" class="form-control quo-amount" readonly
                                   value="<?php echo htmlspecialchars(number_format($displayAmount, 2, '.', '')); ?>">
                        </td>
                        <td class="text-center quo-td-action">
                            <button type="button" class="btn-sm btn-danger quo-remove-item" title="Remove">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php
                    $taxTotalUi = $showGstUi ? (float) ($row['tax_total'] ?? 0) : 0.0;
                    $cgstTotalUi = $isIgstUi ? 0.0 : round($taxTotalUi / 2, 2);
                    $sgstTotalUi = $isIgstUi ? 0.0 : round($taxTotalUi - $cgstTotalUi, 2);
                    $igstTotalUi = $isIgstUi ? $taxTotalUi : 0.0;
                    $totalsSpan = !$showGstUi ? 5 : ($isIgstUi ? 7 : 8);
                ?>
                <tfoot class="quo-items-tfoot">
                    <tr class="quo-totals-row">
                        <td colspan="<?php echo (int) $totalsSpan; ?>" class="quo-totals-label js-gst-totals-span">Subtotal</td>
                        <td class="quo-totals-val"><strong id="poSubtotal"><?php echo htmlspecialchars($currencySymbol . ' ' . number_format((float) ($row['subtotal'] ?? 0), 2)); ?></strong></td>
                        <td class="quo-td-action"></td>
                    </tr>
                    <tr class="quo-totals-row js-cgst-total-row">
                        <td colspan="8" class="quo-totals-label">
                            CGST Amount
                            <label class="inq-same-phone-check quo-apply-gst-foot" for="apply_gst_foot">
                                <input type="checkbox" id="apply_gst_foot" <?php echo $applyGst ? 'checked' : ''; ?>>
                                <span>Apply GST</span>
                            </label>
                        </td>
                        <td class="quo-totals-val"><strong id="poCgstTotal"><?php echo htmlspecialchars($currencySymbol . ' ' . number_format($cgstTotalUi, 2)); ?></strong></td>
                        <td class="quo-td-action"></td>
                    </tr>
                    <tr class="quo-totals-row js-sgst-total-row">
                        <td colspan="8" class="quo-totals-label">SGST Amount</td>
                        <td class="quo-totals-val"><strong id="poSgstTotal"><?php echo htmlspecialchars($currencySymbol . ' ' . number_format($sgstTotalUi, 2)); ?></strong></td>
                        <td class="quo-td-action"></td>
                    </tr>
                    <tr class="quo-totals-row js-igst-total-row">
                        <td colspan="7" class="quo-totals-label">
                            IGST Amount
                            <label class="inq-same-phone-check quo-apply-gst-foot" for="apply_gst_foot_igst">
                                <input type="checkbox" id="apply_gst_foot_igst" <?php echo $applyGst ? 'checked' : ''; ?>>
                                <span>Apply GST</span>
                            </label>
                        </td>
                        <td class="quo-totals-val"><strong id="poIgstTotal"><?php echo htmlspecialchars($currencySymbol . ' ' . number_format($igstTotalUi, 2)); ?></strong></td>
                        <td class="quo-td-action"></td>
                    </tr>
                    <tr class="quo-totals-row" hidden>
                        <td colspan="8" class="quo-totals-label">Tax Total</td>
                        <td class="quo-totals-val"><strong id="poTaxTotal"><?php echo htmlspecialchars($currencySymbol . ' ' . number_format($taxTotalUi, 2)); ?></strong></td>
                        <td class="quo-td-action"></td>
                    </tr>
                    <tr class="quo-totals-row quo-totals-grand">
                        <td colspan="<?php echo (int) $totalsSpan; ?>" class="quo-totals-label js-gst-totals-span">Grand Total</td>
                        <td class="quo-totals-val"><strong id="poGrandTotal"><?php echo htmlspecialchars($currencySymbol . ' ' . number_format((float) ($row['grand_total'] ?? 0), 2)); ?></strong></td>
                        <td class="quo-td-action"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="crm-form-section">
        <h3 class="crm-form-section-title"><i class="fa-solid fa-note-sticky"></i> Remarks</h3>
        <div class="crm-row">
            <div class="col-md-12">
                <div class="form-group">
                    <label for="remarks">Remarks</label>
                    <textarea id="remarks" name="remarks" class="form-control autosize" rows="2"
                              placeholder="Optional notes"><?php echo htmlspecialchars((string) ($row['remarks'] ?? '')); ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="form-actions form-actions-end">
        <a href="<?php echo app_url('purchase_orders/index.php'); ?>" class="btn-secondary">Cancel</a>
        <button type="submit" class="btn-primary">
            <i class="fa-solid fa-floppy-disk"></i>
            <?php echo $isEdit ? 'Update Purchase Order' : 'Save Purchase Order'; ?>
        </button>
    </div>
</form>

<template id="poItemRowTpl">
    <tr class="quo-item-row">
        <td class="quo-td-product">
            <input type="hidden" name="product_id[]" value="0">
            <input type="hidden" name="variant_id[]" value="0">
            <span class="quo-prod-name"></span>
        </td>
        <td class="quo-td-hsn"><input type="text" name="hsn[]" class="form-control quo-hsn" maxlength="40" value="" placeholder="HSN" readonly></td>
        <td class="quo-td-unit"><input type="text" name="unit[]" class="form-control quo-unit" maxlength="40" value="" placeholder="Unit" readonly></td>
        <td class="quo-td-qty"><input type="number" name="qty[]" class="form-control quo-qty" min="0.01" step="0.01" value="1"></td>
        <td class="quo-td-rate"><input type="number" name="rate[]" class="form-control quo-rate" min="0" step="0.01" value="0.00"></td>
        <td class="quo-td-gst js-gst-col">
            <input type="hidden" name="gst_rate[]" class="po-gst-hidden" value="0.00">
            <input type="text" class="form-control quo-gst-rate" readonly value="0.00">
        </td>
        <td class="quo-td-cgst js-cgst-col"><input type="text" class="form-control quo-cgst-amount" readonly value="0.00"></td>
        <td class="quo-td-sgst js-sgst-col"><input type="text" class="form-control quo-sgst-amount" readonly value="0.00"></td>
        <td class="quo-td-igst js-igst-col"><input type="text" class="form-control quo-igst-amount" readonly value="0.00"></td>
        <td class="quo-td-tax js-gst-col" hidden><input type="text" class="form-control quo-tax-amount" readonly value="0.00"></td>
        <td class="quo-td-amount"><input type="text" class="form-control quo-amount" readonly value="0.00"></td>
        <td class="text-center quo-td-action">
            <button type="button" class="btn-sm btn-danger quo-remove-item" title="Remove">
                <i class="fa-solid fa-trash"></i>
            </button>
        </td>
    </tr>
</template>
