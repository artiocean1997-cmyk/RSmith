<?php
if (!function_exists('isPackingSlipNoAuto')) {
    require_once __DIR__ . '/../includes/settings.php';
}
$row = $row ?? [];
$ctx = $ctx ?? ['dispatch' => null, 'so' => null, 'customer' => null, 'company' => '', 'lines' => [], 'price_list' => '-'];
$packItems = $packItems ?? [];
$packingTypes = $packingTypes ?? [];
$formError = $formError ?? '';
$isEdit = !empty($isEdit);

$no = (string) ($row['packing_slip_no'] ?? '');
if ($no === '' && !$isEdit && isPackingSlipNoAuto()) {
    $no = generatePackingSlipNo();
}
$dispatch = $ctx['dispatch'] ?? null;
$so = $ctx['so'] ?? null;
$customer = $ctx['customer'] ?? null;
$lines = $ctx['lines'] ?? [];
$dispatchNo = (string) ($dispatch['dispatch_no'] ?? '');
$company = (string) ($ctx['company'] ?? '');
$custName = trim((string) ($so['company_name'] ?? ($customer['company_name'] ?? ($row['customer_name'] ?? ''))));
$person = trim((string) ($so['customer_name'] ?? ($customer['customer_name'] ?? ($customer['contact_person'] ?? ''))));
$phone = trim((string) ($so['phone'] ?? ($customer['phone'] ?? '')));
$address = trim((string) ($customer['address'] ?? ($so['billing_address'] ?? '')));
$state = trim((string) ($customer['state_name'] ?? ($customer['state'] ?? '')));
$priceList = (string) ($ctx['price_list'] ?? '-');
$clientTitle = strtoupper($custName !== '' ? $custName : 'Customer');

$lineMap = [];
foreach ($lines as $ln) {
    $lineMap[(int) ($ln['dispatch_item_id'] ?? 0)] = $ln;
}
$packingTypeMap = [];
foreach ($packingTypes as $pt) {
    $packingTypeMap[(int) ($pt['id'] ?? 0)] = (string) ($pt['name'] ?? '');
}
?>
<form method="post" action="<?php echo app_url('packing_slips/save.php'); ?>" class="crm-form ps-form" id="packingSlipForm">
    <input type="hidden" name="id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
    <input type="hidden" name="dispatch_id" value="<?php echo (int) ($row['dispatch_id'] ?? 0); ?>">
    <input type="hidden" name="sales_order_id" value="<?php echo (int) ($row['sales_order_id'] ?? 0); ?>">
    <input type="hidden" name="packing_type_id" id="ps_header_packing_type" value="<?php echo (int) ($row['packing_type_id'] ?? 0); ?>">
    <input type="hidden" name="packages_count" value="<?php echo max(1, (int) ($row['packages_count'] ?? 1)); ?>">

    <?php if ($formError !== ''): ?>
        <div class="dsp-form-alert" role="alert" id="packingFormAlert">
            <div class="dsp-form-alert-icon"><i class="fa-solid fa-circle-exclamation"></i></div>
            <div class="dsp-form-alert-body">
                <div class="dsp-form-alert-title">Unable to save</div>
                <p class="dsp-form-alert-text"><?php echo htmlspecialchars($formError); ?></p>
            </div>
        </div>
    <?php endif; ?>

    <div class="ps-top-grid">
        <div class="ps-meta-card">
            <div class="crm-row">
                <div class="col-md-4">
                    <div class="form-group">
                        <label>Packing Slip No</label>
                        <input type="text" name="packing_slip_no" class="form-control" value="<?php echo htmlspecialchars($no); ?>"
                            <?php echo isPackingSlipNoAuto() ? 'readonly' : ''; ?>>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label>Dispatch No</label>
                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($dispatchNo); ?>" readonly>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label>Packing Slip Date</label>
                        <input type="date" name="packing_date" class="form-control"
                               value="<?php echo htmlspecialchars((string) ($row['packing_date'] ?? date('Y-m-d'))); ?>">
                    </div>
                </div>
            </div>
            <div class="ps-info-list">
                <div class="ps-info-row"><span class="lbl">Company</span><span class="val"><?php echo htmlspecialchars($company !== '' ? $company : '-'); ?></span></div>
                <div class="ps-info-row"><span class="lbl">Customer</span><span class="val"><?php echo htmlspecialchars($custName !== '' ? $custName : '-'); ?></span></div>
                <div class="ps-info-row"><span class="lbl">Name</span><span class="val"><?php echo htmlspecialchars($person !== '' ? $person : '-'); ?></span></div>
                <div class="ps-info-row"><span class="lbl">Phone</span><span class="val"><?php echo htmlspecialchars($phone !== '' ? $phone : '-'); ?></span></div>
                <div class="ps-info-row"><span class="lbl">Address</span><span class="val"><?php echo htmlspecialchars($address !== '' ? $address : '-'); ?></span></div>
                <div class="ps-info-row"><span class="lbl">State</span><span class="val"><?php echo htmlspecialchars($state !== '' ? $state : '-'); ?></span></div>
                <div class="ps-info-row"><span class="lbl">Pricelist</span><span class="val"><?php echo htmlspecialchars($priceList !== '' ? $priceList : '-'); ?></span></div>
            </div>
        </div>

        <div class="ps-dispatch-card">
            <div class="ps-section-title">Dispatch Item Details</div>
            <div class="table-wrap">
                <table class="data-table w-full ps-dispatch-table" id="psDispatchLines">
                    <thead>
                        <tr>
                            <th>Sr. No.</th>
                            <th>Product Name</th>
                            <th class="text-right">Requested Qty</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($lines === []): ?>
                        <tr><td colspan="3" class="text-center">No dispatch items.</td></tr>
                    <?php else: ?>
                        <?php foreach ($lines as $i => $ln): ?>
                        <tr data-dispatch-item-id="<?php echo (int) $ln['dispatch_item_id']; ?>"
                            data-product-id="<?php echo (int) $ln['product_id']; ?>"
                            data-variant-id="<?php echo (int) $ln['variant_id']; ?>"
                            data-product-name="<?php echo htmlspecialchars((string) $ln['product_name'], ENT_QUOTES); ?>"
                            data-unit="<?php echo htmlspecialchars((string) $ln['unit'], ENT_QUOTES); ?>"
                            data-remaining="<?php echo htmlspecialchars(number_format((float) $ln['remaining_qty'], 2, '.', '')); ?>">
                            <td><?php echo (int) ($i + 1); ?></td>
                            <td><?php echo htmlspecialchars((string) $ln['product_name']); ?></td>
                            <td class="text-right"><?php echo htmlspecialchars(number_format((float) $ln['requested_qty'], 2)); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="ps-add-panel">
        <div class="ps-section-title">Packing Slip Items</div>
        <div class="ps-add-row">
            <div class="ps-add-field ps-add-type">
                <label for="ps_add_type">Search Packing Type</label>
                <select id="ps_add_type" class="form-control">
                    <option value="">Select Packing Type</option>
                    <?php foreach ($packingTypes as $pt): ?>
                        <option value="<?php echo (int) $pt['id']; ?>"><?php echo htmlspecialchars((string) $pt['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ps-add-field ps-add-carton">
                <label for="ps_add_carton">Cartoon No.</label>
                <input type="text" id="ps_add_carton" class="form-control" placeholder="e.g. box-10">
            </div>
            <div class="ps-add-field ps-add-product">
                <label for="ps_add_product">Select Product</label>
                <select id="ps_add_product" class="form-control">
                    <option value="">Select Product</option>
                    <?php foreach ($lines as $ln): ?>
                        <option value="<?php echo (int) $ln['dispatch_item_id']; ?>"
                            data-remaining="<?php echo htmlspecialchars(number_format((float) $ln['remaining_qty'], 2, '.', '')); ?>">
                            <?php echo htmlspecialchars((string) $ln['product_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ps-add-field ps-add-qty">
                <label for="ps_add_qty">Qty</label>
                <input type="number" step="0.01" min="0" id="ps_add_qty" class="form-control" value="1">
            </div>
            <div class="ps-add-field ps-add-weight">
                <label for="ps_add_weight">Weight</label>
                <input type="number" step="0.001" min="0" id="ps_add_weight" class="form-control" value="0">
            </div>
            <div class="ps-add-field ps-add-btn">
                <label>&nbsp;</label>
                <button type="button" class="btn-primary" id="psAddItemBtn">
                    <i class="fa-solid fa-plus"></i> Add
                </button>
            </div>
        </div>
    </div>

    <div class="ps-items-card">
        <div class="ps-client-banner">CLIENT NAME : <?php echo htmlspecialchars($clientTitle); ?></div>
        <div class="ps-items-table-wrap">
            <table class="data-table w-full ps-items-table" id="packingItemsTable">
                <thead>
                    <tr>
                        <th class="col-del text-center">Delete</th>
                        <th class="col-sr">Sr No.</th>
                        <th class="col-type">Packing Type</th>
                        <th class="col-carton">Cartoon No.</th>
                        <th class="col-item">Item</th>
                        <th class="col-qty text-right">Packing Qty</th>
                        <th class="col-kgs text-right">Kgs</th>
                    </tr>
                </thead>
                <tbody id="packingItemsBody">
                <?php if ($packItems === []): ?>
                    <tr class="ps-empty-row" id="psItemsEmpty">
                        <td colspan="7" class="text-center">No packing items added yet.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($packItems as $idx => $it):
                        $typeIdRow = (int) ($it['item_packing_type_id'] ?? 0);
                        $typeName = trim((string) ($it['packing_type_name'] ?? ''));
                        if ($typeName === '' && $typeIdRow > 0) {
                            $typeName = (string) ($packingTypeMap[$typeIdRow] ?? '');
                        }
                        if ($typeName === '') {
                            $typeName = '-';
                        }
                        $cartonVal = trim((string) ($it['carton_no'] ?? ''));
                    ?>
                    <tr class="ps-item-row">
                        <td class="col-del text-center actions-cell">
                            <button type="button" class="btn-sm btn-danger ps-remove-item" title="Remove">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                            <input type="hidden" name="dispatch_item_id[]" value="<?php echo (int) ($it['dispatch_item_id'] ?? 0); ?>">
                            <input type="hidden" name="product_id[]" value="<?php echo (int) ($it['product_id'] ?? 0); ?>">
                            <input type="hidden" name="variant_id[]" value="<?php echo (int) ($it['variant_id'] ?? 0); ?>">
                            <input type="hidden" name="product_name[]" value="<?php echo htmlspecialchars((string) ($it['product_name'] ?? '')); ?>">
                            <input type="hidden" name="item_packing_type_id[]" value="<?php echo $typeIdRow; ?>">
                            <input type="hidden" name="carton_no[]" value="<?php echo htmlspecialchars($cartonVal); ?>">
                            <input type="hidden" name="qty[]" value="<?php echo htmlspecialchars(number_format((float) ($it['qty'] ?? 0), 2, '.', '')); ?>">
                            <input type="hidden" name="weight[]" value="<?php echo htmlspecialchars(number_format((float) ($it['weight'] ?? 0), 3, '.', '')); ?>">
                            <input type="hidden" name="unit[]" value="<?php echo htmlspecialchars((string) ($it['unit'] ?? '')); ?>">
                        </td>
                        <td class="col-sr ps-sr"><?php echo (int) ($idx + 1); ?></td>
                        <td class="col-type">
                            <?php if ($typeName !== '-'): ?>
                                <span class="ps-type-badge"><?php echo htmlspecialchars($typeName); ?></span>
                            <?php else: ?>
                                <span class="ps-type-empty">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="col-carton"><?php echo htmlspecialchars($cartonVal !== '' ? $cartonVal : '-'); ?></td>
                        <td class="col-item"><?php echo htmlspecialchars((string) ($it['product_name'] ?? '')); ?></td>
                        <td class="col-qty text-right"><?php echo htmlspecialchars(number_format((float) ($it['qty'] ?? 0), 2)); ?></td>
                        <td class="col-kgs text-right"><?php echo htmlspecialchars(number_format((float) ($it['weight'] ?? 0), 2)); ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr class="ps-foot-row is-total">
                        <td colspan="5" class="ps-foot-label">Total</td>
                        <td class="col-qty text-right"><span id="psTotalQty">0.00</span></td>
                        <td class="col-kgs text-right"><span id="psTotalWeight">0.00</span></td>
                    </tr>
                    <tr class="ps-foot-row is-actual">
                        <td colspan="5" class="ps-foot-label">Actual Weight</td>
                        <td colspan="2" class="ps-foot-actual">
                            <input type="number" step="0.001" min="0" name="actual_weight" id="ps_actual_weight" class="form-control ps-actual-input"
                                   value="<?php echo htmlspecialchars(number_format((float) ($row['actual_weight'] ?? 0), 3, '.', '')); ?>">
                        </td>
                    </tr>
                    <tr class="ps-foot-row is-grand">
                        <td colspan="5" class="ps-foot-label">Grand Total</td>
                        <td class="col-qty text-right"><span id="psGrandQty">0.00</span></td>
                        <td class="col-kgs text-right"><span id="psGrandWeight">0.00</span></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="form-group" style="margin-top:14px;">
        <label>Remarks</label>
        <textarea name="remarks" class="form-control" rows="2"><?php echo htmlspecialchars((string) ($row['remarks'] ?? '')); ?></textarea>
    </div>
    <div class="form-actions" style="margin-top:12px;">
        <a href="<?php echo app_url(!empty($isEdit) ? 'packing_slips/index.php' : 'dispatch/index.php'); ?>" class="btn-secondary">Cancel</a>
        <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Packing Slip</button>
    </div>
</form>
