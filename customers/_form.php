<?php
/**
 * Customer — shared form (add/edit)
 * Expected: $id, $isEdit, $row, $formError, $formCascade, $countries, $customerTypes
 */
if (!isset($id, $isEdit, $row)) {
    return;
}
if (!function_exists('getInquiryPhoneMaxLength')) {
    require_once __DIR__ . '/../includes/settings.php';
}
$phoneMaxLen = getInquiryPhoneMaxLength();
$customerCodeAuto = function_exists('isCustomerCodeAuto') ? isCustomerCodeAuto() : true;
$phoneVal = (string) ($row['phone'] ?? '');
$whatsappVal = (string) ($row['whatsapp'] ?? '');
$sameAsPhone = ($phoneVal !== '' && $whatsappVal !== '' && $phoneVal === $whatsappVal);
if (!isset($customerTypes) || !is_array($customerTypes)) {
    $customerTypes = function_exists('getCustomerTypeOptions') ? getCustomerTypeOptions() : [];
}
if (!isset($countries) || !is_array($countries)) {
    $countries = [];
}
?>
<form id="customerForm" method="post" action="<?php echo app_url('customers/save.php'); ?>" autocomplete="off">
    <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
    <input type="hidden" name="inquiry_id" value="<?php echo (int) ($row['inquiry_id'] ?? 0); ?>">

    <div class="crm-row">
        <div class="col-md-4">
            <div class="form-group">
                <label for="customer_code">
                    Customer Code <?php if (!$customerCodeAuto): ?><span class="req">*</span><?php endif; ?>
                    <?php if ($customerCodeAuto): ?>
                        <small class="form-help form-help-inline">Auto generated</small>
                    <?php else: ?>
                        <small class="form-help form-help-inline">Manual entry</small>
                    <?php endif; ?>
                </label>
                <?php if ($customerCodeAuto): ?>
                    <input type="text" id="customer_code" class="form-control is-readonly-soft"
                           value="<?php echo htmlspecialchars((string) ($row['customer_code'] ?? '')); ?>" readonly
                           placeholder="<?php echo $isEdit ? '' : 'Will generate on save'; ?>">
                <?php else: ?>
                    <input type="text" id="customer_code" name="customer_code" class="form-control" required maxlength="40"
                           value="<?php echo htmlspecialchars((string) ($row['customer_code'] ?? '')); ?>"
                           placeholder="Enter customer code">
                <?php endif; ?>
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="customer_type_id">Customer Type <span class="req">*</span></label>
                <select id="customer_type_id" name="customer_type_id" class="form-control js-select2" required>
                    <option value="">Select</option>
                    <?php foreach ($customerTypes as $tid => $tlabel): ?>
                        <option value="<?php echo (int) $tid; ?>" <?php echo ((int) ($row['customer_type_id'] ?? 0) === (int) $tid) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars((string) $tlabel); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="price_list_id">Price List</label>
                <select id="price_list_id" name="price_list_id" class="form-control js-select2" data-placeholder="Select price list">
                    <option value="0">Select price list</option>
                    <?php foreach (($priceListOptions ?? []) as $plId => $plLabel): ?>
                        <option value="<?php echo (int) $plId; ?>" <?php echo ((int) ($row['price_list_id'] ?? 0) === (int) $plId) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars((string) $plLabel); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="customer_name">Customer Name <span class="req">*</span></label>
                <input type="text" id="customer_name" name="customer_name" class="form-control js-name-text" required maxlength="150"
                       data-name-label="Customer Name"
                       value="<?php echo htmlspecialchars((string) ($row['customer_name'] ?? '')); ?>">
                <small class="form-help">Text only — numbers not allowed.</small>
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="company_name">Company <span class="req">*</span></label>
                <input type="text" id="company_name" name="company_name" class="form-control js-name-text" required maxlength="150"
                       data-name-label="Company"
                       value="<?php echo htmlspecialchars((string) ($row['company_name'] ?? '')); ?>">
                <small class="form-help">Text only — numbers not allowed.</small>
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="contact_person">Contact Person <span class="req">*</span></label>
                <input type="text" id="contact_person" name="contact_person" class="form-control js-name-text" required maxlength="150"
                       data-name-label="Contact Person"
                       value="<?php echo htmlspecialchars((string) ($row['contact_person'] ?? '')); ?>">
                <small class="form-help">Text only — numbers not allowed.</small>
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="gstin">GSTIN</label>
                <input type="text" id="gstin" name="gstin" class="form-control force-upper js-gstin" maxlength="15"
                       placeholder="e.g. 24ABCDE1234F1Z5"
                       pattern="[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]"
                       title="15-character GSTIN e.g. 24ABCDE1234F1Z5"
                       value="<?php echo htmlspecialchars((string) ($row['gstin'] ?? '')); ?>">
                <small class="form-help">Format: 15 chars — e.g. <strong>24ABCDE1234F1Z5</strong></small>
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="bank_name">Bank Name</label>
                <input type="text" id="bank_name" name="bank_name" class="form-control" maxlength="150"
                       placeholder="Enter bank name"
                       value="<?php echo htmlspecialchars((string) ($row['bank_name'] ?? '')); ?>">
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="account_no">Account No</label>
                <input type="text" id="account_no" name="account_no" class="form-control" maxlength="60"
                       placeholder="Enter account number"
                       value="<?php echo htmlspecialchars((string) ($row['account_no'] ?? '')); ?>">
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="ifsc_code">IFSC Code</label>
                <input type="text" id="ifsc_code" name="ifsc_code" class="form-control force-upper" maxlength="20"
                       placeholder="e.g. SBIN0001234"
                       value="<?php echo htmlspecialchars((string) ($row['ifsc_code'] ?? '')); ?>">
            </div>
        </div>

        <div class="col-md-8">
            <div class="form-group">
                <label for="bank_address">Bank Address</label>
                <input type="text" id="bank_address" name="bank_address" class="form-control" maxlength="255"
                       placeholder="Enter bank branch address"
                       value="<?php echo htmlspecialchars((string) ($row['bank_address'] ?? '')); ?>">
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="phone">Phone <span class="req">*</span></label>
                <input type="text" id="phone" name="phone" class="form-control js-cust-phone" required
                       maxlength="<?php echo (int) $phoneMaxLen; ?>" inputmode="tel" autocomplete="tel"
                       placeholder="e.g. +91 98765-43210"
                       value="<?php echo htmlspecialchars($phoneVal); ?>">
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group inq-wa-group">
                <div class="inq-wa-label-row">
                    <label for="whatsapp">WhatsApp <span class="req">*</span></label>
                    <label class="inq-same-phone-check" for="same_as_phone">
                        <input type="checkbox" id="same_as_phone" <?php echo $sameAsPhone ? 'checked' : ''; ?>>
                        <span>Same as Phone</span>
                    </label>
                </div>
                <input type="text" id="whatsapp" name="whatsapp" class="form-control js-cust-phone" required
                       maxlength="<?php echo (int) $phoneMaxLen; ?>" inputmode="tel"
                       placeholder="WhatsApp number"
                       value="<?php echo htmlspecialchars($whatsappVal); ?>"
                       <?php echo $sameAsPhone ? 'readonly' : ''; ?>>
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="email">Email <span class="req">*</span></label>
                <input type="email" id="email" name="email" class="form-control" required maxlength="150"
                       value="<?php echo htmlspecialchars((string) ($row['email'] ?? '')); ?>">
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="country_id">Country <span class="req">*</span></label>
                <select id="country_id" name="country_id" class="form-control js-select2 js-cust-loc" required>
                    <option value="">Select</option>
                    <?php foreach ($countries as $oid => $olabel): ?>
                        <option value="<?php echo (int) $oid; ?>" <?php echo ((int) ($row['country_id'] ?? 0) === (int) $oid) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars((string) $olabel); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="state_id">State <span class="req">*</span></label>
                <select id="state_id" name="state_id" class="form-control js-select2 js-cust-loc" data-parent="country_id" required></select>
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="city_id">City <span class="req">*</span></label>
                <select id="city_id" name="city_id" class="form-control js-select2 js-cust-loc" data-parent="state_id" required></select>
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="area_id">Area <span class="req">*</span></label>
                <select id="area_id" name="area_id" class="form-control js-select2 js-cust-loc" data-parent="city_id" required></select>
            </div>
        </div>

        <div class="col-md-12">
            <div class="form-group">
                <label for="address">Address <span class="req">*</span></label>
                <textarea id="address" name="address" class="form-control autosize" rows="1" maxlength="255" required
                          placeholder="Street / landmark / full address"><?php echo htmlspecialchars((string) ($row['address'] ?? '')); ?></textarea>
            </div>
        </div>
    </div>

    <div class="crm-form-section mt-14">
        <h3 class="crm-form-section-title"><i class="fa-solid fa-location-dot"></i> Address Details</h3>
        <?php
        $billVal = (string) ($row['billing_address'] ?? '');
        $shipVal = (string) ($row['shipping_address'] ?? '');
        $sameAsBilling = ($billVal !== '' && $shipVal === $billVal);
        ?>
        <div class="crm-row">
            <div class="col-md-6">
                <div class="form-group">
                    <label for="billing_address">Billing Address</label>
                    <textarea id="billing_address" name="billing_address" class="form-control autosize" rows="2"
                              placeholder="Billing address"><?php echo htmlspecialchars($billVal); ?></textarea>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group inq-wa-group">
                    <div class="inq-wa-label-row">
                        <label for="shipping_address">Shipping Address</label>
                        <label class="inq-same-phone-check" for="cust_same_as_billing">
                            <input type="checkbox" id="cust_same_as_billing" <?php echo $sameAsBilling ? 'checked' : ''; ?>>
                            <span>Same as Billing Address</span>
                        </label>
                    </div>
                    <textarea id="shipping_address" name="shipping_address" class="form-control autosize" rows="2"
                              placeholder="Shipping address"
                              <?php echo $sameAsBilling ? 'readonly' : ''; ?>><?php echo htmlspecialchars($shipVal); ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="crm-row">
        <div class="col-md-12">
            <div class="form-group">
                <label for="remarks">Remarks</label>
                <textarea id="remarks" name="remarks" class="form-control autosize" rows="2"
                          placeholder="Optional notes"><?php echo htmlspecialchars((string) ($row['remarks'] ?? '')); ?></textarea>
            </div>
        </div>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn-primary">
            <i class="fa-solid fa-floppy-disk"></i> <?php echo $isEdit ? 'Update' : 'Save'; ?>
        </button>
        <a href="<?php echo app_url('customers/index.php'); ?>" class="btn-secondary">Cancel</a>
    </div>
</form>
<script>
    window.LOCATION_OPTIONS_URL = <?php echo json_encode(app_url('api/location/options.php')); ?>;
    window.CUSTOMER_FORM_SELECTED = <?php echo json_encode([
        'state_id' => (int) ($row['state_id'] ?? 0),
        'city_id' => (int) ($row['city_id'] ?? 0),
        'area_id' => (int) ($row['area_id'] ?? 0),
    ]); ?>;
    window.CUSTOMER_FORM_ERROR = <?php echo json_encode((string) ($formError ?? '')); ?>;
    document.addEventListener('DOMContentLoaded', function () {
        var chk = document.getElementById('cust_same_as_billing');
        var bill = document.getElementById('billing_address');
        var ship = document.getElementById('shipping_address');
        if (!chk || !bill || !ship) return;
        function syncShip() {
            if (chk.checked) {
                ship.value = bill.value;
                ship.readOnly = true;
            } else {
                ship.readOnly = false;
            }
        }
        chk.addEventListener('change', syncShip);
        bill.addEventListener('input', function () {
            if (chk.checked) ship.value = bill.value;
        });
    });
</script>
