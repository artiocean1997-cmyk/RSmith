<?php

/** @var array $row */
/** @var bool $isEdit */
/** @var array $productOptions */
/** @var array $customerOptions */
/** @var array $quotationItems */
/** @var string $formError */

if (!isset($row) || !is_array($row)) {
    $row = [];
}
$isEdit = !empty($isEdit);
$productOptions = $productOptions ?? [];
$customerOptions = $customerOptions ?? [];
$quotationItems = $quotationItems ?? [];
$formError = $formError ?? '';

if (!function_exists('isQuotationNoAuto')) {
    require_once __DIR__ . '/../includes/settings.php';
}
$autoNo = isQuotationNoAuto();
$quotationNo = (string) ($row['quotation_no'] ?? '');
if ($quotationNo === '' && !$isEdit && $autoNo) {
    $quotationNo = generateQuotationNo();
}

$qDate = (string) ($row['quotation_date'] ?? date('Y-m-d'));
if ($qDate !== '' && strtotime($qDate)) {
    $qDate = date('Y-m-d', strtotime($qDate));
}
$qExpiry = trim((string) ($row['expiry_date'] ?? ''));
if ($qExpiry !== '' && strtotime($qExpiry)) {
    $qExpiry = date('Y-m-d', strtotime($qExpiry));
} else {
    $qExpiry = '';
}
$minExpiryDate = date('Y-m-d', strtotime('+1 day'));
$expiryMinAttr = ($qExpiry !== '' && $qExpiry < $minExpiryDate) ? $qExpiry : $minExpiryDate;
$selectedCustomerId = (int) ($row['customer_id'] ?? 0);
$quotationItems = array_values(array_filter($quotationItems, static function ($it) {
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
$selectedTermsContent = (string) ($row['terms_conditions'] ?? '');
if ($selectedTermsId > 0) {
    $selectedTermsContent = '';
    foreach ($termsTemplates as $tpl) {
        if ($tpl['id'] === $selectedTermsId) {
            $selectedTermsContent = $tpl['content'];
            break;
        }
    }
    if ($selectedTermsContent === '') {
        $tcRes = getDBConnection()->query(
            'SELECT id, name, content FROM master_terms_conditions WHERE id = ' . $selectedTermsId . ' LIMIT 1'
        );
        if ($tcRes && ($tcRow = $tcRes->fetch_assoc())) {
            $selectedTermsContent = (string) ($tcRow['content'] ?? '');
            $termsTemplates[] = [
                'id' => (int) $tcRow['id'],
                'name' => (string) ($tcRow['name'] ?? ''),
                'content' => $selectedTermsContent,
            ];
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
$selectedTransportById = (int) ($row['transport_by_id'] ?? 0);
$selectedTransportDetailsId = (int) ($row['transport_details_id'] ?? 0);
$legacyTransportBy = trim((string) ($row['transport_by'] ?? ''));
$legacyTransporterDetail = trim((string) ($row['transporter_detail'] ?? ''));
if ($selectedTransportById <= 0 && $legacyTransportBy !== '') {
    foreach ($transportByOptions as $opt) {
        if (strcasecmp($opt['name'], $legacyTransportBy) === 0) {
            $selectedTransportById = $opt['id'];
            break;
        }
    }
}
if ($selectedTransportDetailsId <= 0 && $legacyTransporterDetail !== '') {
    foreach ($transporterDetailOptions as $opt) {
        if (strcasecmp($opt['name'], $legacyTransporterDetail) === 0
            && ($selectedTransportById <= 0 || $opt['transport_by_id'] === $selectedTransportById)) {
            $selectedTransportDetailsId = $opt['id'];
            break;
        }
    }
}
if ($selectedTransportById > 0 && !in_array($selectedTransportById, array_column($transportByOptions, 'id'), true)) {
    $nm = getQuotationMasterName('master_transport_by', $selectedTransportById);
    if ($nm !== '') {
        $transportByOptions[] = ['id' => $selectedTransportById, 'name' => $nm];
    }
}
if ($selectedTransportDetailsId > 0 && !in_array($selectedTransportDetailsId, array_column($transporterDetailOptions, 'id'), true)) {
    $tdRes = getDBConnection()->query(
        'SELECT id, name, transport_by_id FROM master_transporter_details WHERE id = ' . $selectedTransportDetailsId . ' LIMIT 1'
    );
    if ($tdRes && ($tdRow = $tdRes->fetch_assoc())) {
        $transporterDetailOptions[] = [
            'id' => (int) $tdRow['id'],
            'name' => (string) ($tdRow['name'] ?? ''),
            'transport_by_id' => (int) ($tdRow['transport_by_id'] ?? 0),
        ];
    }
}
?>
<form method="post" action="<?php echo app_url('quotation/save.php'); ?>" class="crm-form" id="quotationForm" autocomplete="off"
    data-india-country-id="<?php echo (int) $indiaCountryId; ?>"
    data-gujarat-state-id="<?php echo (int) $gujaratStateId; ?>">
    <input type="hidden" name="id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
    <input type="hidden" name="inquiry_id" id="inquiry_id" value="<?php echo (int) ($row['inquiry_id'] ?? 0); ?>">

    <?php if ($formError !== ''): ?>
        <div class="form-alert is-error mb-14"><?php echo htmlspecialchars($formError); ?></div>
    <?php endif; ?>

    <div class="crm-form-section">
        <h3 class="crm-form-section-title"><i class="fa-solid fa-file-invoice"></i> Quotation Details</h3>
        <div class="crm-row">
            <div class="col-md-3">
                <div class="form-group">
                    <label for="quotation_no">Quotation No <?php if (!$autoNo): ?><span class="req">*</span><?php endif; ?></label>
                    <input type="text" id="quotation_no" name="quotation_no" class="form-control"
                        value="<?php echo htmlspecialchars($quotationNo); ?>"
                        <?php echo $autoNo ? 'readonly' : 'required'; ?>
                        placeholder="QT-YYYY-0001">
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-group">
                    <label for="quotation_date">Quotation Date <span class="req">*</span></label>
                    <input type="date" id="quotation_date" name="quotation_date" class="form-control" required
                        value="<?php echo htmlspecialchars($qDate); ?>">
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-group">
                    <label for="expiry_date">Expiry Date</label>
                    <input type="date" id="expiry_date" name="expiry_date" class="form-control"
                        min="<?php echo htmlspecialchars($expiryMinAttr); ?>"
                        value="<?php echo htmlspecialchars($qExpiry); ?>"
                        title="Only dates after today are allowed">
                </div>
            </div>
            <div class="col-md-3">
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
                                <?php echo $selectedCustomerId === (int) $cid ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars((string) ($copt['label'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="col-md-4 js-gst-block<?php echo $showGstUi ? '' : ' is-gst-off'; ?>">
                <div class="form-group inq-wa-group">
                    <?php
                    $applyGst = true;
                    if (!$showGstUi) {
                        $applyGst = false;
                    } elseif (array_key_exists('apply_gst', $row)) {
                        $applyGst = ((string) $row['apply_gst'] === '1');
                    } elseif ($isEdit && !empty($quotationItems) && (float) ($row['tax_total'] ?? 0) <= 0) {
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
            <div class="col-md-12" id="quoCustomerPreviewWrap" hidden>
                <div class="quo-customer-preview" id="quoCustomerPreview"></div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label for="transport_by">Transport By</label>
                    <select id="transport_by" name="transport_by_id" class="form-control js-select2"
                        data-placeholder="Select transport by…">
                        <option value="">Select…</option>
                        <?php foreach ($transportByOptions as $opt):
                            $nm = (string) ($opt['name'] ?? '');
                            if ($nm === '') continue;
                        ?>
                            <option value="<?php echo (int) $opt['id']; ?>"
                                data-id="<?php echo (int) $opt['id']; ?>"
                                <?php echo $selectedTransportById === (int) $opt['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($nm); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label for="transporter_detail">Transporter Detail</label>
                    <select id="transporter_detail" name="transport_details_id" class="form-control js-select2"
                        data-placeholder="Select transporter…">
                        <option value="">Select…</option>
                        <?php foreach ($transporterDetailOptions as $opt):
                            $nm = (string) ($opt['name'] ?? '');
                            if ($nm === '') continue;
                        ?>
                            <option value="<?php echo (int) $opt['id']; ?>"
                                data-transport-by-id="<?php echo (int) ($opt['transport_by_id'] ?? 0); ?>"
                                <?php echo $selectedTransportDetailsId === (int) $opt['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($nm); ?>
                            </option>
                        <?php endforeach; ?>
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
            <h3 class="crm-form-section-title m-0"><i class="fa-solid fa-boxes-stacked"></i> Quotation Items</h3>
        </div>
        <div class="quo-pd-picker">
            <label for="quoProductPicker">Select Items</label>
            <div class="quo-pd-add-row">
                <select id="quoProductPicker" class="form-control js-select2"
                    data-placeholder="Select Items">
                    <option value="">Select Items</option>
                    <?php if (empty($productOptions)): ?>
                        <option value="" disabled>No active products found — add from Masters → Product</option>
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
                <button type="button" class="btn-primary" id="quoProductAddBtn">Add</button>
            </div>
        </div>
        <style>
            #quoItemsTable th:nth-child(9),
            #quoItemsTable td:nth-child(9),
            #quoItemsTable th:nth-child(11),
            #quoItemsTable td:nth-child(11),
            .js-gst-summary {
                display: none !important;
            }

            #quoItemsTable {
                min-width: 1180px;
            }

            #quoItemsTable .quo-desc {
                min-width: 150px;
            }

            #quoItemsTable .quo-hsn {
                min-width: 78px;
            }

            #quoItemsTable .quo-unit {
                min-width: 64px;
            }

            #quoItemsTable .quo-qty,
            #quoItemsTable .quo-gst {
                min-width: 62px;
            }

            #quoItemsTable .quo-rate,
            #quoItemsTable .quo-amount,
            #quoItemsTable .quo-price,
            #quoItemsTable input[name="price[]"] {
                min-width: 112px;
            }
        </style>
        <div class="table-wrap" style="max-height:300px;overflow:auto;">
            <table class="data-table quo-items-table<?php echo $gstTableClass; ?>" id="quoItemsTable">
                <thead>
                    <tr>
                        <th class="quo-th-product">Item</th>
                        <th class="quo-th-desc">Description</th>
                        <th class="quo-th-hsn">HSN</th>
                        <th class="quo-th-unit">Unit</th>
                        <th class="quo-th-qty">Qty</th>
                        <th class="quo-th-price">Price</th>
                        <th class="quo-th-dflat">Discount Flat</th>
                        <th class="quo-th-dpct">Discount %</th>
                        <th class="quo-th-rate">Rate</th>
                        <th class="quo-th-amount">Amount</th>
                        <th class="quo-th-taxable">Taxable</th>
                        <th class="quo-th-gst js-gst-col">GST</th>
                        <th class="quo-th-gstamt js-gst-col">GST Amount</th>
                        <th class="quo-th-sub">Subtotal</th>
                        <th class="quo-th-action">Action</th>
                    </tr>
                </thead>
                <tbody id="quoItemsBody">
                    <tr class="quo-empty-row" id="quoItemsEmptyRow" <?php echo !empty($quotationItems) ? 'hidden' : ''; ?>>
                        <td colspan="<?php echo $showGstUi ? '15' : '13'; ?>" class="quo-empty-row">
                            Select an item above and click Add.
                        </td>
                    </tr>
                    <?php foreach ($quotationItems as $it):
                        $pid = (int) ($it['product_id'] ?? 0);
                        $vid = (int) ($it['variant_id'] ?? 0);
                        $qty = (float) ($it['qty'] ?? 1);
                        $price = (float) ($it['price'] ?? 0);
                        $rate = (float) ($it['rate'] ?? 0);
                        if ($price <= 0) {
                            $price = $rate;
                        }
                        $discFlat = (float) ($it['discount_flat'] ?? 0);
                        $discPct = (float) ($it['discount_percentage'] ?? 0);
                        $amount = (float) ($it['amount'] ?? 0);
                        $taxable = (float) ($it['taxable_amount'] ?? 0);
                        $lineSub = (float) ($it['line_subtotal'] ?? 0);
                        $prodLabel = function_exists('crmProductLineLabel')
                            ? crmProductLineLabel($pid, $vid, $productOptions, (string) ($it['product_name'] ?? ''))
                            : (string) ($it['product_name'] ?? ($productOptions[$pid]['label'] ?? ('#' . $pid)));
                        $itemHsn = trim((string) ($it['hsn'] ?? ($productOptions[$pid]['hsn'] ?? '')));
                        $itemUnit = trim((string) ($it['unit'] ?? ($productOptions[$pid]['unit'] ?? '')));
                        $itemDesc = trim((string) ($it['description'] ?? ''));
                        if ($itemDesc === '' && isset($productOptions[$pid])) {
                            $itemDesc = trim((string) ($productOptions[$pid]['description'] ?? ''));
                        }
                        $itemGst = (float) ($it['gst_rate'] ?? ($productOptions[$pid]['gst_rate'] ?? 0));
                        $itemTax = ($showGstUi && $applyGst) ? (float) ($it['tax_amount'] ?? 0) : 0.0;
                        $gstShown = abs($itemGst - round($itemGst)) < 0.001
                            ? (string) (int) round($itemGst)
                            : number_format($itemGst, 2, '.', '');
                        $qtyShown = rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.') ?: '1';
                    ?>
                        <tr class="quo-item-row">
                            <td class="quo-td-product">
                                <input type="hidden" name="product_id[]" value="<?php echo $pid; ?>">
                                <input type="hidden" name="variant_id[]" value="<?php echo (int) ($it['variant_id'] ?? 0); ?>">
                                <span class="quo-prod-name"><?php echo htmlspecialchars(!empty($it['product_name']) ? (string) $it['product_name'] : $prodLabel); ?></span>
                            </td>
                            <td class="quo-td-desc">
                                <input type="text" name="description[]" class="form-control quo-desc" maxlength="500" readonly
                                    value="<?php echo htmlspecialchars($itemDesc); ?>">
                            </td>
                            <td class="quo-td-hsn">
                                <input type="text" name="hsn[]" class="form-control quo-hsn" maxlength="40" readonly
                                    value="<?php echo htmlspecialchars($itemHsn); ?>">
                            </td>
                            <td class="quo-td-unit">
                                <input type="text" name="unit[]" class="form-control quo-unit" maxlength="40" readonly
                                    value="<?php echo htmlspecialchars($itemUnit); ?>">
                            </td>
                            <td class="quo-td-qty">
                                <input type="number" name="qty[]" class="form-control quo-qty" min="0.01" step="0.01"
                                    value="<?php echo htmlspecialchars($qtyShown); ?>">
                            </td>
                            <td class="quo-td-price">
                                <input type="number" name="price[]" class="form-control quo-price" min="0" step="0.01"
                                    value="<?php echo htmlspecialchars(number_format($price, 2, '.', '')); ?>">
                            </td>
                            <td class="quo-td-dflat">
                                <input type="number" name="discount_flat[]" class="form-control quo-disc-flat" min="0" step="0.01"
                                    value="<?php echo htmlspecialchars(number_format($discFlat, 2, '.', '')); ?>">
                            </td>
                            <td class="quo-td-dpct">
                                <input type="number" name="discount_percentage[]" class="form-control quo-disc-pct" min="0" max="100" step="0.01"
                                    value="<?php echo htmlspecialchars(number_format($discPct, 2, '.', '')); ?>">
                            </td>
                            <td class="quo-td-rate">
                                <input type="text" name="rate[]" class="form-control quo-rate" readonly
                                    value="<?php echo htmlspecialchars(number_format($rate, 2, '.', '')); ?>">
                            </td>
                            <td class="quo-td-amount">
                                <input type="text" class="form-control quo-amount" readonly
                                    value="<?php echo htmlspecialchars(number_format($amount, 2, '.', '')); ?>">
                            </td>
                            <td class="quo-td-taxable">
                                <input type="text" class="form-control quo-taxable" readonly
                                    value="<?php echo htmlspecialchars(number_format($taxable, 2, '.', '')); ?>">
                            </td>
                            <td class="quo-td-gst js-gst-col">
                                <input type="text" name="gst_rate[]" class="form-control quo-gst-rate" readonly
                                    value="<?php echo htmlspecialchars($showGstUi ? $gstShown : '0'); ?>">
                            </td>
                            <td class="quo-td-gstamt js-gst-col">
                                <input type="text" class="form-control quo-gst-amount" readonly
                                    value="<?php echo htmlspecialchars(number_format($itemTax, 2, '.', '')); ?>">
                            </td>
                            <td class="quo-td-sub">
                                <input type="text" class="form-control quo-line-sub" readonly
                                    value="<?php echo htmlspecialchars(number_format($lineSub, 2, '.', '')); ?>">
                            </td>
                            <td class="text-center quo-td-action">
                                <button type="button" class="btn-sm btn-danger quo-remove-item" title="Remove">
                                    <i class="fa-solid fa-xmark"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="quo-items-sum">
                        <td colspan="4"></td>
                        <td class="quo-sum" id="quoSumQty">0</td>
                        <td colspan="3"></td>
                        <td class="quo-sum" id="quoSumAmount">0.00</td>
                        <td class="quo-sum" id="quoSumTaxable">0.00</td>
                        <td class="js-gst-col"></td>
                        <td class="quo-sum js-gst-col" id="quoSumGst">0.00</td>
                        <td class="quo-sum" id="quoSumSub">0.00</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php
        $cashPctUi = (float) ($row['cash_discount_percentage'] ?? 0);
        $addPctUi = (float) ($row['additional_discount_percentage'] ?? 0);
        $tcsOnUi = (string) ($row['is_tcs_applicable'] ?? '0') === '1' && (float) ($row['tcs_amount'] ?? 0) > 0;
        $grandUi = (float) ($row['grand_total'] ?? 0);
        $grandShown = abs($grandUi - round($grandUi)) < 0.001
            ? (string) (int) round($grandUi)
            : number_format($grandUi, 2, '.', '');
        $roundUi = (float) ($row['round_off'] ?? 0);
        ?>
        <div class="quo-disc-grid" style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;">
            <div class="form-group" style="margin:0;">
                <label for="quoCashDiscPct">Cash Discount (%)</label>
                <input type="number" step="0.01" min="0" max="100" name="cash_discount_percentage" id="quoCashDiscPct"
                    class="form-control quo-extra-charge" placeholder="Enter %"
                    value="<?php echo $cashPctUi > 0 ? htmlspecialchars(number_format($cashPctUi, 2, '.', '')) : ''; ?>">
            </div>
            <div class="form-group" style="margin:0;">
                <label for="quoCashDiscAmt">Cash Discount Amount</label>
                <input type="number" step="0.01" min="0" name="cash_discount_amount" id="quoCashDiscAmt"
                    class="form-control quo-extra-charge" style="width:100%;"
                    value="<?php echo number_format((float) ($row['cash_discount_amount'] ?? 0), 2, '.', ''); ?>">
            </div>
            <div class="form-group" style="margin:0;">
                <label for="quoAddDiscPct">Additional Discount (%)</label>
                <input type="number" step="0.01" min="0" max="100" name="additional_discount_percentage" id="quoAddDiscPct"
                    class="form-control quo-extra-charge" placeholder="Enter %"
                    value="<?php echo $addPctUi > 0 ? htmlspecialchars(number_format($addPctUi, 2, '.', '')) : ''; ?>">
            </div>
            <div class="form-group" style="margin:0;">
                <label for="quoAddDiscAmt">Additional Discount Amount</label>
                <input type="number" step="0.01" min="0" name="additional_discount_amount" id="quoAddDiscAmt"
                    class="form-control quo-extra-charge"
                    value="<?php echo number_format((float) ($row['additional_discount_amount'] ?? 0), 2, '.', ''); ?>">
            </div>
            <div class="form-group" style="margin:0;">
                <label for="quoFreightCharges">Packing &amp; Forwarding Charge</label>
                <input type="number" step="0.01" min="0" name="freight_charges" id="quoFreightCharges"
                    class="form-control quo-extra-charge"
                    value="<?php echo (float) ($row['freight_charges'] ?? 0) > 0 ? number_format((float) $row['freight_charges'], 2, '.', '') : ''; ?>">
            </div>
            <div class="form-group" style="margin:0;">
                <label for="quoTransportCharges">Transport</label>
                <input type="number" step="0.01" min="0" name="transport_charges" id="quoTransportCharges"
                    class="form-control quo-extra-charge"
                    value="<?php echo (float) ($row['transport_charges'] ?? 0) > 0 ? number_format((float) $row['transport_charges'], 2, '.', '') : ''; ?>">
            </div>
        </div>
        <div class="quo-bill-layout" style="display:flex;justify-content:flex-end;">
            <div class="quo-bill-summary" style="width:100%;max-width:420px;">
                <div class="quo-summary-row">
                    <label>Sub Total</label>
                    <input type="text" id="quoTaxableTotal" class="form-control" readonly
                        value="<?php echo number_format((float) ($row['taxable_total'] ?? 0), 2, '.', ''); ?>">
                </div>
                <div class="quo-summary-row js-gst-summary" <?php echo $showGstUi ? '' : 'style="display:none;"'; ?>>
                    <label for="apply_gst_foot">
                        GST Amount
                        <input type="checkbox" id="apply_gst_foot" <?php echo $applyGst ? 'checked' : ''; ?>>
                    </label>
                    <input type="text" id="quoGstTotal" class="form-control" readonly
                        value="<?php echo number_format($showGstUi ? (float) ($row['tax_total'] ?? 0) : 0, 2, '.', ''); ?>">
                </div>
                <div class="quo-summary-row js-cgst-total-row" <?php echo ($showGstUi && !$isIgstUi) ? '' : 'style="display:none;"'; ?>>
                    <label>CGST Amount</label>
                    <input type="text" id="quoCgstTotal" class="form-control" readonly
                        value="<?php echo number_format($isIgstUi ? 0 : round(($showGstUi ? (float) ($row['tax_total'] ?? 0) : 0) / 2, 2), 2, '.', ''); ?>">
                </div>
                <div class="quo-summary-row js-sgst-total-row" <?php echo ($showGstUi && !$isIgstUi) ? '' : 'style="display:none;"'; ?>>
                    <label>SGST Amount</label>
                    <input type="text" id="quoSgstTotal" class="form-control" readonly
                        value="<?php echo number_format($isIgstUi ? 0 : round(($showGstUi ? (float) ($row['tax_total'] ?? 0) : 0) / 2, 2), 2, '.', ''); ?>">
                </div>
                <div class="quo-summary-row js-igst-total-row" <?php echo ($showGstUi && $isIgstUi) ? '' : 'style="display:none;"'; ?>>
                    <label>IGST Amount</label>
                    <input type="text" id="quoIgstTotal" class="form-control" readonly
                        value="<?php echo number_format($isIgstUi ? ($showGstUi ? (float) ($row['tax_total'] ?? 0) : 0) : 0, 2, '.', ''); ?>">
                </div>
                <div class="quo-summary-row js-tcs-row">
                    <label for="quoTcsApply">
                        TCS Amount
                        <input type="hidden" name="is_tcs_applicable" value="0">
                        <input type="checkbox" id="quoTcsApply" name="is_tcs_applicable" value="1" <?php echo $tcsOnUi ? 'checked' : ''; ?>>
                    </label>
                    <input type="number" step="0.01" min="0" name="tcs_amount" id="quoTcsAmount" class="form-control"
                        value="<?php echo number_format((float) ($row['tcs_amount'] ?? 0), 2, '.', ''); ?>"
                        <?php echo $tcsOnUi ? '' : 'readonly'; ?>>
                </div>
                <div class="quo-summary-row">
                    <label>Round Off</label>
                    <input type="text" id="quoRoundOff" class="form-control" readonly
                        value="<?php echo number_format($roundUi, 2, '.', ''); ?>">
                </div>
                <div class="quo-summary-row quo-summary-grand">
                    <label>Grand Total</label>
                    <input type="text" id="quoGrandTotal" class="form-control" readonly
                        value="<?php echo htmlspecialchars($grandShown); ?>">
                </div>
            </div>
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
                            data-target="terms_conditions" data-placeholder="Select from master (optional)…">
                            <option value="">Select from master (optional)…</option>
                            <?php foreach ($termsTemplates as $tpl): ?>
                                <option value="<?php echo (int) $tpl['id']; ?>" <?php echo $selectedTermsId === (int) $tpl['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($tpl['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <small class="form-help">Select a template from Terms &amp; Conditions master. Content is managed in the master only.</small>
                    <textarea id="terms_conditions" class="form-control js-ckeditor" rows="8" data-readonly="1"
                        placeholder="Select terms from master to preview"><?php
                                                                                            echo str_ireplace('</textarea>', '&lt;/textarea&gt;', $selectedTermsContent);
                                                                                            ?></textarea>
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
                            if ($rp && ($rpu = $rp->fetch_assoc())) {
                                $uPhone = htmlspecialchars(trim((string) ($rpu['phone'] ?? '')));
                            }
                        }
                        $lines = [];
                        if ($uName && $uName !== 'User') {
                            $lines[] = $uName;
                        }
                        if ($uPhone) {
                            $lines[] = $uPhone;
                        }
                        if ($lines) {
                            $remarksVal = '<p>' . implode('<br>', $lines) . '</p>';
                        }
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
        <a href="<?php echo app_url('quotation/index.php'); ?>" class="btn-secondary">Cancel</a>
        <button type="submit" class="btn-primary">
            <i class="fa-solid fa-floppy-disk"></i> <?php echo $isEdit ? 'Update Quotation' : 'Save Quotation'; ?>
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
        <td class="quo-td-desc"><input type="text" name="description[]" class="form-control quo-desc" maxlength="500" value="" readonly></td>
        <td class="quo-td-hsn"><input type="text" name="hsn[]" class="form-control quo-hsn" maxlength="40" value="" readonly></td>
        <td class="quo-td-unit"><input type="text" name="unit[]" class="form-control quo-unit" maxlength="40" value="" readonly></td>
        <td class="quo-td-qty"><input type="number" name="qty[]" class="form-control quo-qty" min="0.01" step="0.01" value="1"></td>
        <td class="quo-td-price"><input type="number" name="price[]" class="form-control quo-price" min="0" step="0.01" value="0.00"></td>
        <td class="quo-td-dflat"><input type="number" name="discount_flat[]" class="form-control quo-disc-flat" min="0" step="0.01" value="0.00"></td>
        <td class="quo-td-dpct"><input type="number" name="discount_percentage[]" class="form-control quo-disc-pct" min="0" max="100" step="0.01" value="0.00"></td>
        <td class="quo-td-rate"><input type="text" name="rate[]" class="form-control quo-rate" readonly value="0.00"></td>
        <td class="quo-td-amount"><input type="text" class="form-control quo-amount" readonly value="0.00"></td>
        <td class="quo-td-taxable"><input type="text" class="form-control quo-taxable" readonly value="0.00"></td>
        <td class="quo-td-gst js-gst-col"><input type="text" name="gst_rate[]" class="form-control quo-gst-rate" readonly value="0"></td>
        <td class="quo-td-gstamt js-gst-col"><input type="text" class="form-control quo-gst-amount" readonly value="0.00"></td>
        <td class="quo-td-sub"><input type="text" class="form-control quo-line-sub" readonly value="0.00"></td>
        <td class="text-center quo-td-action">
            <button type="button" class="btn-sm btn-danger quo-remove-item" title="Remove">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </td>
    </tr>
</template>