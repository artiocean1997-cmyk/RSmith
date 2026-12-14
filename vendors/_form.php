<?php
$row = $row ?? [];
$formError = $formError ?? '';
$countries = $countries ?? [];
$isEdit = !empty($isEdit);
$code = (string) ($row['vendor_code'] ?? '');
if (!function_exists('getInquiryPhoneMaxLength')) {
    require_once __DIR__ . '/../includes/settings.php';
}
$phoneMaxLen = getInquiryPhoneMaxLength();
$phoneVal = (string) ($row['phone'] ?? '');
$whatsappVal = (string) ($row['whatsapp'] ?? '');
$sameAsPhone = ($phoneVal !== '' && $whatsappVal !== '' && $phoneVal === $whatsappVal);
$statusVal = strtolower(trim((string) ($row['status'] ?? 'active')));
if ($statusVal !== 'inactive') {
    $statusVal = 'active';
}
$vendorFormSelected = [
    'country_id' => (int) ($row['country_id'] ?? 0),
    'state_id' => (int) ($row['state_id'] ?? 0),
    'city_id' => (int) ($row['city_id'] ?? 0),
    'area_id' => (int) ($row['area_id'] ?? 0),
];
if (!function_exists('getIndiaCountryId')) {
    require_once __DIR__ . '/../includes/master_helper.php';
}
$indiaCountryId = function_exists('getIndiaCountryId') ? getIndiaCountryId() : 0;
$showVendorGst = function_exists('isIndiaCountryId')
    ? isIndiaCountryId((int) ($row['country_id'] ?? 0))
    : true;
?>
<form id="vendorForm" method="post" action="<?php echo app_url('vendors/save.php'); ?>" class="crm-form" autocomplete="off"
      data-india-country-id="<?php echo (int) $indiaCountryId; ?>">
    <input type="hidden" name="id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
    <?php if ($formError !== ''): ?><div class="form-alert is-error mb-14"><?php echo htmlspecialchars($formError); ?></div><?php endif; ?>

    <div class="crm-row">
        <div class="col-md-4 js-vendor-gst-block<?php echo $showVendorGst ? '' : ' is-gst-off'; ?>">
            <div class="form-group">
                <label for="gstin">GST Number</label>
                <input type="text" id="gstin" name="gstin" class="form-control force-upper js-gstin" maxlength="15"
                       placeholder="e.g. 24ABCDE1234F1Z5"
                       pattern="[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]"
                       title="15-character GSTIN e.g. 24ABCDE1234F1Z5"
                       value="<?php echo htmlspecialchars($showVendorGst ? (string) ($row['gstin'] ?? '') : ''); ?>">
                <small class="form-help">Format: 15 chars — e.g. <strong>24ABCDE1234F1Z5</strong></small>
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                <label for="name">Vendor Name <span class="req">*</span></label>
                <input type="text" id="name" name="name" class="form-control" required maxlength="150"
                       value="<?php echo htmlspecialchars((string) ($row['name'] ?? '')); ?>">
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                <label for="vendor_code">
                    Vendor Code
                    <small class="form-help form-help-inline">Auto generated</small>
                </label>
                <input type="text" id="vendor_code" class="form-control is-readonly-soft" maxlength="40"
                       value="<?php echo htmlspecialchars($code); ?>" readonly
                       placeholder="<?php echo $isEdit ? '' : 'Will generate on save'; ?>">
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="phone">Mobile Number <span class="req">*</span></label>
                <input type="text" id="phone" name="phone" class="form-control js-vendor-phone" required
                       maxlength="<?php echo (int) $phoneMaxLen; ?>" inputmode="tel" autocomplete="tel"
                       value="<?php echo htmlspecialchars($phoneVal); ?>">
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group inq-wa-group">
                <div class="inq-wa-label-row">
                    <label for="whatsapp">WhatsApp No</label>
                    <label class="inq-same-phone-check" for="same_as_phone">
                        <input type="checkbox" id="same_as_phone" <?php echo $sameAsPhone ? 'checked' : ''; ?>>
                        <span>Same as mobile</span>
                    </label>
                </div>
                <input type="text" id="whatsapp" name="whatsapp" class="form-control js-vendor-phone"
                       maxlength="<?php echo (int) $phoneMaxLen; ?>" inputmode="tel"
                       value="<?php echo htmlspecialchars($whatsappVal); ?>"
                       <?php echo $sameAsPhone ? 'readonly' : ''; ?>>
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                <label for="email">Email ID</label>
                <input type="email" id="email" name="email" class="form-control" maxlength="150"
                       value="<?php echo htmlspecialchars((string) ($row['email'] ?? '')); ?>">
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="country_id">Select Country <span class="req">*</span></label>
                <select id="country_id" name="country_id" class="form-control js-select2" required>
                    <option value="">Select</option>
                    <?php foreach ($countries as $cid => $clabel): ?>
                        <option value="<?php echo (int) $cid; ?>"<?php echo (int) ($row['country_id'] ?? 0) === (int) $cid ? ' selected' : ''; ?>>
                            <?php echo htmlspecialchars($clabel); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                <label for="state_id">Select State <span class="req">*</span></label>
                <select id="state_id" name="state_id" class="form-control js-select2" required>
                    <option value="">Select</option>
                </select>
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                <label for="city_id">Select City <span class="req">*</span></label>
                <select id="city_id" name="city_id" class="form-control js-select2" required>
                    <option value="">Select</option>
                </select>
            </div>
        </div>

        <div class="col-md-4">
            <div class="form-group">
                <label for="area_id">Area</label>
                <select id="area_id" name="area_id" class="form-control js-select2">
                    <option value="">Select</option>
                </select>
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                <label for="pincode">Pincode</label>
                <input type="text" id="pincode" name="pincode" class="form-control" maxlength="20"
                       value="<?php echo htmlspecialchars((string) ($row['pincode'] ?? '')); ?>">
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                <label for="status">Status</label>
                <select id="status" name="status" class="form-control js-select2">
                    <option value="active"<?php echo $statusVal === 'active' ? ' selected' : ''; ?>>Active</option>
                    <option value="inactive"<?php echo $statusVal === 'inactive' ? ' selected' : ''; ?>>Inactive</option>
                </select>
            </div>
        </div>

        <div class="col-md-12">
            <div class="form-group">
                <label for="address">Address <span class="req">*</span></label>
                <textarea id="address" name="address" class="form-control autosize" rows="2" required maxlength="255"
                          placeholder="Street / landmark / full address"><?php echo htmlspecialchars((string) ($row['address'] ?? '')); ?></textarea>
            </div>
        </div>
    </div>

    <p><button type="submit" class="btn-primary"><i class="fa-solid fa-check"></i> Save Vendor</button></p>
</form>
<script>
window.LOCATION_OPTIONS_URL = <?php echo json_encode(app_url('api/location/options.php')); ?>;
window.VENDOR_FORM_SELECTED = <?php echo json_encode($vendorFormSelected); ?>;
<?php if ($formError !== ''): ?>window.VENDOR_FORM_ERROR = <?php echo json_encode($formError); ?>;<?php endif; ?>
</script>
