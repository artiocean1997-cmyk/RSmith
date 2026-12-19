<?php
/** @var array $row */
/** @var bool $isEdit */
/** @var array $productOptions */
/** @var array $customerOptions */
/** @var array $salesOrderItems */
/** @var string $formError */

if (!isset($row) || !is_array($row)) {
    $row = [];
}
$isEdit = !empty($isEdit);
$productOptions = $productOptions ?? [];
$customerOptions = $customerOptions ?? [];
$salesOrderItems = $salesOrderItems ?? [];
$formError = $formError ?? '';

if (!function_exists('isSalesOrderNoAuto')) {
    require_once __DIR__ . '/../includes/settings.php';
}
$autoNo = isSalesOrderNoAuto();
$quotationNo = (string) ($row['sales_order_no'] ?? '');
if ($quotationNo === '' && !$isEdit && $autoNo) {
    $quotationNo = generateSalesOrderNo();
}

$qDate = (string) ($row['sales_order_date'] ?? date('Y-m-d'));
if ($qDate !== '' && strtotime($qDate)) {
    $qDate = date('Y-m-d', strtotime($qDate));
}
$selectedCustomerId = (int) ($row['customer_id'] ?? 0);
$salesOrderItems = array_values(array_filter($salesOrderItems, static function ($it) {
    return (int) ($it['product_id'] ?? 0) > 0;
}));

if (!function_exists('getActiveMasterRows')) {
    require_once __DIR__ . '/../includes/master_helper.php';
}
$indiaCountryId = function_exists('getIndiaCountryId') ? getIndiaCountryId() : 0;
$gujaratStateId = function_exists('getGujaratStateId') ? getGujaratStateId() : 0;
$selectedCountryId = (int) (($selectedCustomerId > 0 && isset($customerOptions[$selectedCustomerId]['country_id']))
    ? $customerOptions[$selectedCustomerId]['country_id']
    : ($row['country_id'] ?? 0));
$selectedStateId = (int) (($selectedCustomerId > 0 && isset($customerOptions[$selectedCustomerId]['state_id']))
    ? $customerOptions[$selectedCustomerId]['state_id']
    : ($row['state_id'] ?? 0));
$showGstUi = function_exists('isIndiaCountryId') ? isIndiaCountryId($selectedCountryId) : true;
$isIgstUi = $showGstUi && function_exists('isIgstForCustomerState') && isIgstForCustomerState($selectedStateId);
$gstTableClass = !$showGstUi ? ' is-gst-off' : ($isIgstUi ? ' is-gst-igst' : ' is-gst-cgst');
$currencySymbol = ($selectedCustomerId > 0 && !empty($customerOptions[$selectedCustomerId]['currency_symbol']))
    ? (string) $customerOptions[$selectedCustomerId]['currency_symbol']
    : (function_exists('getCountryCurrencySymbol') ? getCountryCurrencySymbol($selectedCountryId) : '₹');
$termsTemplates = [];
foreach (getActiveMasterRows('terms_conditions', 'sort_order ASC, name ASC') as $tpl) {
    $termsTemplates[] = [
        'id' => (int) $tpl['id'],
        'name' => (string) ($tpl['name'] ?? ''),
        'content' => (string) ($tpl['content'] ?? ''),
    ];
}
$selectedTermsId = (int) ($row['terms_condition_id'] ?? 0);
$selectedTermsContent = '';
if ($selectedTermsId > 0) {
    if (!in_array($selectedTermsId, array_column($termsTemplates, 'id'), true)) {
        $tcRes = getDBConnection()->query(
            'SELECT id, name, content FROM master_terms_conditions WHERE id = ' . $selectedTermsId . ' LIMIT 1'
        );
        if ($tcRes && ($tcRow = $tcRes->fetch_assoc())) {
            $termsTemplates[] = [
                'id' => (int) $tcRow['id'],
                'name' => (string) ($tcRow['name'] ?? ''),
                'content' => (string) ($tcRow['content'] ?? ''),
            ];
        }
    }
    foreach ($termsTemplates as $tpl) {
        if ($tpl['id'] === $selectedTermsId) {
            $selectedTermsContent = $tpl['content'];
            break;
        }
    }
}
$transportByOptions = [];
foreach (getActiveMasterRows('transport_by', 'sort_order ASC, name ASC') as $tpl) {
    $transportByOptions[] = [
        'id' => (int) $tpl['id'],
        'name' => (string) ($tpl['name'] ?? ''),
    ];
}
$transporterDetailOptions = [];
foreach (getActiveMasterRows('transporter_details', 'sort_order ASC, name ASC') as $tpl) {
    $transporterDetailOptions[] = [
        'id' => (int) $tpl['id'],
        'name' => (string) ($tpl['name'] ?? ''),
        'transport_by_id' => (int) ($tpl['transport_by_id'] ?? 0),
    ];
}
?>
<form method="post" action="<?php echo app_url('sales_orders/save.php'); ?>" class="crm-form" id="salesOrderForm" autocomplete="off"
      data-india-country-id="<?php echo (int) $indiaCountryId; ?>"
      data-gujarat-state-id="<?php echo (int) $gujaratStateId; ?>">
    <input type="hidden" name="id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
    <input type="hidden" name="inquiry_id" id="inquiry_id" value="<?php echo (int) ($row['inquiry_id'] ?? 0); ?>">
    <input type="hidden" name="quotation_id" id="quotation_id" value="<?php echo (int) ($row['quotation_id'] ?? 0); ?>">

    <?php if ($formError !== ''): ?>
        <div class="form-alert is-error mb-14"><?php echo htmlspecialchars($formError); ?></div>
    <?php endif; ?>

    <div class="crm-form-section">
        <h3 class="crm-form-section-title"><i class="fa-solid fa-file-invoice"></i> Sales Order Details</h3>
        <div class="crm-row">
            <div class="col-md-4">
                <div class="form-group">
                    <label for="sales_order_no">Sales Order No <?php if (!$autoNo): ?><span class="req">*</span><?php endif; ?></label>
                    <input type="text" id="sales_order_no" name="sales_order_no" class="form-control"
                           value="<?php echo htmlspecialchars($quotationNo); ?>"
                           <?php echo $autoNo ? 'readonly' : 'required'; ?>
                           placeholder="SO-YYYY-0001">
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label for="sales_order_date">Sales Order Date <span class="req">*</span></label>
                    <input type="date" id="sales_order_date" name="sales_order_date" class="form-control" required
                           value="<?php echo htmlspecialchars($qDate); ?>">
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label for="customer_id">Customer <span class="req">*</span></label>
                    <select id="customer_id" name="customer_id" class="form-control js-select2" required>
                        <option value="">Select Customer</option>
                        <?php foreach ($customerOptions as $cid => $copt): ?>
                            <option value="<?php echo (int) $cid; ?>"
                                    data-code="<?php echo htmlspecialchars((string) ($copt['code'] ?? '')); ?>"
                                    data-name="<?php echo htmlspecialchars((string) ($copt['name'] ?? '')); ?>"
                                    data-company="<?php echo htmlspecialchars((string) ($copt['company'] ?? '')); ?>"
                                    data-contact="<?php echo htmlspecialchars((string) ($copt['contact'] ?? '')); ?>"
                                    data-gstin="<?php echo htmlspecialchars((string) ($copt['gstin'] ?? '')); ?>"
                                    data-phone="<?php echo htmlspecialchars((string) ($copt['phone'] ?? '')); ?>"
                                    data-whatsapp="<?php echo htmlspecialchars((string) ($copt['whatsapp'] ?? '')); ?>"
                                    data-email="<?php echo htmlspecialchars((string) ($copt['email'] ?? '')); ?>"
                                    data-address="<?php echo htmlspecialchars((string) ($copt['address'] ?? '')); ?>"
                                    data-billing="<?php echo htmlspecialchars((string) ($copt['billing_address'] ?? '')); ?>"
                                    data-shipping="<?php echo htmlspecialchars((string) ($copt['shipping_address'] ?? '')); ?>"
                                    data-location="<?php echo htmlspecialchars((string) ($copt['location'] ?? '')); ?>"
                                    data-country-id="<?php echo (int) ($copt['country_id'] ?? 0); ?>"
                                    data-state-id="<?php echo (int) ($copt['state_id'] ?? 0); ?>"
                                    data-currency-symbol="<?php echo htmlspecialchars((string) ($copt['currency_symbol'] ?? '₹')); ?>"
                                    data-price-list-id="<?php echo (int) ($copt['price_list_id'] ?? 0); ?>"
                                    <?php echo $selectedCustomerId === (int) $cid ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars((string) ($copt['label'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="col-md-12" id="quoCustomerPreviewWrap" hidden>
                <div class="quo-customer-preview" id="quoCustomerPreview"></div>
            </div>
            <div class="col-md-4 js-gst-block<?php echo $showGstUi ? '' : ' is-gst-off'; ?>">
                <div class="form-group inq-wa-group">
                    <?php
                    $applyGst = true;
                    if (!$showGstUi) {
                        $applyGst = false;
                    } elseif (array_key_exists('apply_gst', $row)) {
                        $applyGst = ((string) $row['apply_gst'] === '1');
                    } elseif ($isEdit && !empty($salesOrderItems) && (float) ($row['tax_total'] ?? 0) <= 0) {
                        $applyGst = false;
                    }
                    ?>
                    <div class="inq-wa-label-row">
                        <label for="gstin">GSTIN</label>
                        <label class="inq-same-phone-check" for="apply_gst">
                            <input type="hidden" name="apply_gst" value="0">
                            <input type="checkbox" id="apply_gst" name="apply_gst" value="1" <?php echo $applyGst ? 'checked' : ''; ?>>
                            <span>Apply GST</span>
                        </label>
                    </div>
                    <input type="text" id="gstin" name="gstin" class="form-control force-upper" maxlength="30"
                           placeholder="e.g. 24ABCDE1234F1Z5"
                           value="<?php echo htmlspecialchars($showGstUi ? (string) ($row['gstin'] ?? '') : ''); ?>">
                </div>
            </div>
            <?php
            $curTransportBy = trim((string) ($row['transport_by'] ?? ''));
            $curTransporterDetail = trim((string) ($row['transporter_detail'] ?? ''));
            $transportByNames = array_map(static function ($o) {
                return (string) ($o['name'] ?? '');
            }, $transportByOptions);
            $transporterDetailNames = array_map(static function ($o) {
                return (string) ($o['name'] ?? '');
            }, $transporterDetailOptions);
            ?>
            <div class="col-md-4">
                <div class="form-group">
                    <label for="transport_by">Transport By</label>
                    <select id="transport_by" name="transport_by" class="form-control js-select2 js-quo-tags"
                            data-placeholder="Select or type transport by...">
                        <option value="">Select or type...</option>
                        <?php foreach ($transportByOptions as $opt):
                            $nm = (string) ($opt['name'] ?? '');
                            if ($nm === '') continue;
                            ?>
                            <option value="<?php echo htmlspecialchars($nm); ?>"
                                    data-id="<?php echo (int) ($opt['id'] ?? 0); ?>"
                                <?php echo $curTransportBy === $nm ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($nm); ?>
                            </option>
                        <?php endforeach; ?>
                        <?php if ($curTransportBy !== '' && !in_array($curTransportBy, $transportByNames, true)): ?>
                            <option value="<?php echo htmlspecialchars($curTransportBy); ?>" selected>
                                <?php echo htmlspecialchars($curTransportBy); ?>
                            </option>
                        <?php endif; ?>
                    </select>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label for="transporter_detail">Transporter Detail</label>
                    <select id="transporter_detail" name="transporter_detail" class="form-control js-select2 js-quo-tags"
                            data-placeholder="Select or type transporter...">
                        <option value="">Select or type...</option>
                        <?php foreach ($transporterDetailOptions as $opt):
                            $nm = (string) ($opt['name'] ?? '');
                            if ($nm === '') continue;
                            ?>
                            <option value="<?php echo htmlspecialchars($nm); ?>"
                                    data-transport-by-id="<?php echo (int) ($opt['transport_by_id'] ?? 0); ?>"
                                <?php echo $curTransporterDetail === $nm ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($nm); ?>
                            </option>
                        <?php endforeach; ?>
                        <?php if ($curTransporterDetail !== '' && !in_array($curTransporterDetail, $transporterDetailNames, true)): ?>
                            <option value="<?php echo htmlspecialchars($curTransporterDetail); ?>" selected>
                                <?php echo htmlspecialchars($curTransporterDetail); ?>
                            </option>
                        <?php endif; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="crm-form-section">
        <h3 class="crm-form-section-title"><i class="fa-solid fa-location-dot"></i> Address Details</h3>
        <?php
        $qBillVal = (string) ($row['billing_address'] ?? '');
        $qShipVal = (string) ($row['shipping_address'] ?? '');
        $qSameAsBilling = ($qBillVal !== '' && $qShipVal === $qBillVal);
        ?>
        <div class="crm-row">
            <div class="col-md-6">
                <div class="form-group">
                    <label for="billing_address">Billing Address</label>
                    <textarea id="billing_address" name="billing_address" class="form-control" rows="2"
                              placeholder="Billing address"><?php echo htmlspecialchars($qBillVal); ?></textarea>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group inq-wa-group">
                    <div class="inq-wa-label-row">
                        <label for="shipping_address">Shipping Address</label>
                        <label class="inq-same-phone-check" for="quo_same_as_billing">
                            <input type="checkbox" id="quo_same_as_billing" <?php echo $qSameAsBilling ? 'checked' : ''; ?>>
                            <span>Same as Billing Address</span>
                        </label>
                    </div>
                    <textarea id="shipping_address" name="shipping_address" class="form-control" rows="2"
                              placeholder="Shipping address"
                              <?php echo $qSameAsBilling ? 'readonly' : ''; ?>><?php echo htmlspecialchars($qShipVal); ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="crm-form-section">
        <div class="flex-between flex-between items-center mb-10">
            <h3 class="crm-form-section-title m-0"><i class="fa-solid fa-boxes-stacked"></i> Items</h3>
        </div>
        <div class="quo-pd-picker">
            <label for="quoProductPicker">Add Product</label>
            <select id="quoProductPicker" class="form-control js-select2"
                    data-placeholder="Search &amp; select product...">
                <option value="">Search &amp; select product...</option>
                <?php if (empty($productOptions)): ?>
                    <option value="" disabled>No active products found - add from Masters &gt; Product</option>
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
                                data-gst-rate="<?php echo htmlspecialchars((string) ($op['gst_rate'] ?? 0)); ?>"
                                data-description="<?php echo htmlspecialchars((string) ($op['description'] ?? '')); ?>">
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
                                data-gst-rate="<?php echo htmlspecialchars((string) ($op['gst_rate'] ?? 0)); ?>"
                                data-description="<?php echo htmlspecialchars((string) ($op['description'] ?? '')); ?>">
                            <?php echo htmlspecialchars((string) ($op['label'] ?? '')); ?>
                        </option>
                    <?php
                        endif;
                    endforeach; ?>
                <?php endif; ?>
            </select>
            <small class="form-help" id="quoProductPickerHelp"><?php
                $poCount = count($productOptions);
                if ($poCount <= 0) {
                    echo !empty($soPriceListId) ? 'No products in price list' : 'Select a customer to load products';
                } else {
                    echo $poCount . ' product(s) available' . (!empty($soPriceListId) ? ' (from price list)' : ' (all products)');
                }
            ?></small>
        </div>
        <div class="table-wrap">
            <table class="data-table quo-items-table<?php echo $gstTableClass; ?>" id="quoItemsTable">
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
                <tbody id="quoItemsBody">
                    <tr class="quo-empty-row" id="quoItemsEmptyRow" <?php echo !empty($salesOrderItems) ? 'hidden' : ''; ?>>
                        <td colspan="<?php echo !$showGstUi ? '7' : ($isIgstUi ? '9' : '10'); ?>" class="quo-empty-row">
                            Select a product above to add it to the grid.
                        </td>
                    </tr>
                    <?php foreach ($salesOrderItems as $it):
                        $pid = (int) ($it['product_id'] ?? 0);
                        $vid = (int) ($it['variant_id'] ?? 0);
                        $qty = (float) ($it['qty'] ?? 1);
                        $rate = (float) ($it['rate'] ?? 0);
                        $baseAmount = round($qty * $rate, 2);
                        $amount = (float) ($it['amount'] ?? $baseAmount);
                        $prodLabel = function_exists('crmProductLineLabel')
                            ? crmProductLineLabel($pid, $vid, $productOptions, (string) ($it['product_name'] ?? ''))
                            : (string) ($it['product_name'] ?? ($productOptions[$pid]['label'] ?? ('#' . $pid)));
                        $itemHsn = trim((string) ($it['hsn'] ?? ($productOptions[$pid]['hsn'] ?? '')));
                        $itemUnit = trim((string) ($it['unit'] ?? ($productOptions[$pid]['unit'] ?? '')));
                        $itemGst = (float) ($it['gst_rate'] ?? ($productOptions[$pid]['gst_rate'] ?? 0));
                        $itemTax = ($showGstUi && !empty($applyGst))
                            ? (float) ($it['tax_amount'] ?? round($baseAmount * $itemGst / 100, 2))
                            : 0.0;
                        $halfTax = round($itemTax / 2, 2);
                        $displayAmount = ($showGstUi && !empty($applyGst)) ? round($baseAmount + $itemTax, 2) : $baseAmount;
                    ?>
                    <tr class="quo-item-row" data-base-amount="<?php echo htmlspecialchars(number_format($baseAmount, 2, '.', '')); ?>">
                        <td class="quo-td-product">
                            <input type="hidden" name="product_id[]" value="<?php echo $pid; ?>">
                            <input type="hidden" name="variant_id[]" value="<?php echo (int) ($it['variant_id'] ?? 0); ?>">
                            <span class="quo-prod-name"><?php echo htmlspecialchars(!empty($it['product_name']) ? (string) $it['product_name'] : $prodLabel); ?></span>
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
                        <td class="quo-totals-val"><strong id="quoSubtotal"><?php echo htmlspecialchars($currencySymbol . ' ' . number_format((float) ($row['subtotal'] ?? 0), 2)); ?></strong></td>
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
                        <td class="quo-totals-val"><strong id="quoCgstTotal"><?php echo htmlspecialchars($currencySymbol . ' ' . number_format($cgstTotalUi, 2)); ?></strong></td>
                        <td class="quo-td-action"></td>
                    </tr>
                    <tr class="quo-totals-row js-sgst-total-row">
                        <td colspan="8" class="quo-totals-label">SGST Amount</td>
                        <td class="quo-totals-val"><strong id="quoSgstTotal"><?php echo htmlspecialchars($currencySymbol . ' ' . number_format($sgstTotalUi, 2)); ?></strong></td>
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
                        <td class="quo-totals-val"><strong id="quoIgstTotal"><?php echo htmlspecialchars($currencySymbol . ' ' . number_format($igstTotalUi, 2)); ?></strong></td>
                        <td class="quo-td-action"></td>
                    </tr>
                    <tr class="quo-totals-row" hidden>
                        <td colspan="8" class="quo-totals-label">Tax Total</td>
                        <td class="quo-totals-val"><strong id="quoTaxTotal"><?php echo htmlspecialchars($currencySymbol . ' ' . number_format($taxTotalUi, 2)); ?></strong></td>
                        <td class="quo-td-action"></td>
                    </tr>
                    <tr class="quo-totals-row">
                        <td colspan="<?php echo (int) $totalsSpan; ?>" class="quo-totals-label js-gst-totals-span">Transport Charges</td>
                        <td class="quo-totals-val">
                            <input type="number" step="0.01" min="0" name="transport_charges" id="quoTransportCharges"
                                   class="form-control quo-extra-charge"
                                   value="<?php echo number_format((float) ($row['transport_charges'] ?? 0), 2, '.', ''); ?>">
                        </td>
                        <td class="quo-td-action"></td>
                    </tr>
                    <tr class="quo-totals-row">
                        <td colspan="<?php echo (int) $totalsSpan; ?>" class="quo-totals-label js-gst-totals-span">Freight Charges</td>
                        <td class="quo-totals-val">
                            <input type="number" step="0.01" min="0" name="freight_charges" id="quoFreightCharges"
                                   class="form-control quo-extra-charge"
                                   value="<?php echo number_format((float) ($row['freight_charges'] ?? 0), 2, '.', ''); ?>">
                        </td>
                        <td class="quo-td-action"></td>
                    </tr>
                    <tr class="quo-totals-row quo-totals-grand">
                        <td colspan="<?php echo (int) $totalsSpan; ?>" class="quo-totals-label js-gst-totals-span">Grand Total</td>
                        <td class="quo-totals-val"><strong id="quoGrandTotal"><?php echo htmlspecialchars($currencySymbol . ' ' . number_format((float) ($row['grand_total'] ?? 0), 2)); ?></strong></td>
                        <td class="quo-td-action"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="crm-form-section">
        <h3 class="crm-form-section-title"><i class="fa-solid fa-note-sticky"></i> Remarks &amp; Terms</h3>
        <div class="crm-row">
            <div class="col-md-12">
                <div class="form-group">
                    <label for="terms_template">Terms &amp; Conditions</label>
                    <div class="quo-tpl-row">
                        <select id="terms_template" name="terms_condition_id" class="form-control js-select2 js-quo-tpl"
                                data-target="terms_conditions_preview" data-placeholder="Select from master (optional)...">
                            <option value="">Select from master (optional)...</option>
                            <?php foreach ($termsTemplates as $tpl): ?>
                                <option value="<?php echo (int) $tpl['id']; ?>" <?php echo $selectedTermsId === (int) $tpl['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($tpl['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <small class="form-help">Terms come from the Terms &amp; Conditions master and cannot be edited here.</small>
                    <div id="terms_conditions_preview" class="terms-preview"><?php echo sanitizeSalesOrderHtml($selectedTermsContent); ?></div>
                </div>
            </div>
            <div class="col-md-12">
                <div class="form-group">
                    <label for="remarks">Remarks</label>
                    <?php
                        $remarksVal = (string) ($row['remarks'] ?? '');
                        if (!$isEdit && $remarksVal === '') {
                            $uName = htmlspecialchars(getUserName());
                            $uPhone = '';
                            $uid = (int) ($_SESSION['user_id'] ?? 0);
                            if ($uid > 0) {
                                $connR = getDBConnection();
                                $rp = $connR->query('SELECT phone FROM users WHERE id = ' . $uid . ' LIMIT 1');
                                if ($rp && ($rpu = $rp->fetch_assoc())) { $uPhone = htmlspecialchars(trim((string) ($rpu['phone'] ?? ''))); }
                            }
                            $lines = [];
                            if ($uName && $uName !== 'User') { $lines[] = $uName; }
                            if ($uPhone) { $lines[] = $uPhone; }
                            if ($lines) { $remarksVal = '<p>' . implode('<br>', $lines) . '</p>'; }
                        }
                    ?>
                    <textarea id="remarks" name="remarks" class="form-control js-ckeditor" rows="6"
                              placeholder="Optional remarks"><?php
                        echo str_ireplace('</textarea>', '&lt;/textarea&gt;', $remarksVal);
                    ?></textarea>
                </div>
            </div>
        </div>
    </div>
    <script>
    window.QUO_TERMS_TEMPLATES = <?php echo json_encode($termsTemplates, JSON_UNESCAPED_UNICODE); ?>;
    </script>

    <div class="form-actions form-actions-end">
        <a href="<?php echo app_url('sales_orders/index.php'); ?>" class="btn-secondary">Cancel</a>
        <button type="submit" class="btn-primary">
            <i class="fa-solid fa-floppy-disk"></i> <?php echo $isEdit ? 'Update Sales order' : 'Save Sales order'; ?>
        </button>
    </div>
</form>

<template id="quoItemRowTpl">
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
        <td class="quo-td-gst js-gst-col"><input type="text" class="form-control quo-gst-rate" readonly value="0.00"></td>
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
<script>
window.SO_PRODUCTS_URL = <?php echo json_encode(app_url('sales_orders/ajax_products.php')); ?>;
</script>
