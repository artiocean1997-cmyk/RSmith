/**
 * Purchase Order add/edit — product picker + line totals (theme-aligned with SO/Quotation)
 */
(function () {
    if (!(window.jQuery && document.getElementById('poForm'))) {
        return;
    }
    var $ = window.jQuery;

    function money(n) {
        var v = Math.round((parseFloat(n) || 0) * 100) / 100;
        return v.toFixed(2);
    }

    function isGstEnabled() {
        var $chk = $('#apply_gst');
        return $chk.length ? $chk.is(':checked') : true;
    }

    function recalcRow($row) {
        var qty = parseFloat($row.find('.quo-qty').val()) || 0;
        var rate = parseFloat($row.find('.quo-rate').val()) || 0;
        var base = qty * rate;
        var gstRate = parseFloat($row.find('.quo-gst-rate').val()) || 0;
        var taxAmt = isGstEnabled() ? (base * gstRate / 100) : 0;
        $row.find('.quo-tax-amount').val(money(taxAmt));
        $row.find('.quo-amount').val(money(isGstEnabled() ? (base + taxAmt) : base));
        $row.attr('data-base-amount', String(base));
    }

    function recalcTotal() {
        var subtotal = 0;
        var taxTotal = 0;
        $('#poItemsBody .quo-item-row').each(function () {
            var $row = $(this);
            var qty = parseFloat($row.find('.quo-qty').val()) || 0;
            var rate = parseFloat($row.find('.quo-rate').val()) || 0;
            subtotal += qty * rate;
            taxTotal += parseFloat($row.find('.quo-tax-amount').val()) || 0;
        });
        $('#poSubtotal').text(money(subtotal));
        $('#poTaxTotal').text(money(taxTotal));
        $('#poGrandTotal').text(money(subtotal + taxTotal));
    }

    function syncEmptyRow() {
        var hasRows = $('#poItemsBody .quo-item-row').length > 0;
        $('#poItemsEmptyRow').prop('hidden', hasRows);
    }

    function bindRow($row) {
        $row.on('input change', '.quo-qty, .quo-rate', function () {
            recalcRow($row);
            recalcTotal();
        });
        $row.on('click', '.quo-remove-item', function () {
            $row.remove();
            syncEmptyRow();
            recalcTotal();
        });
    }

    $('#apply_gst, #apply_gst_foot').on('change', function () {
        var checked = $(this).is(':checked');
        $('#apply_gst').prop('checked', checked);
        $('#apply_gst_foot').prop('checked', checked);
        $('#poItemsBody .quo-item-row').each(function () {
            recalcRow($(this));
        });
        recalcTotal();
    });

    var $vendor = $('#poVendor');
    var $vendorName = $('#poVendorName');
    function syncVendorName() {
        if (!$vendor.length || !$vendorName.length) return;
        var $opt = $vendor.find('option:selected');
        $vendorName.val($opt.attr('data-name') || $.trim($opt.text()) || '');
    }
    function syncApplyGstFromVendor() {
        var $opt = $vendor.find('option:selected');
        var id = parseInt($opt.val(), 10) || 0;
        var gstin = id > 0 ? $.trim($opt.attr('data-gstin') || '') : '';
        var checked = gstin !== '';
        $('#apply_gst').prop('checked', checked);
        $('#apply_gst_foot').prop('checked', checked);
        $('#poItemsBody .quo-item-row').each(function () {
            recalcRow($(this));
        });
        recalcTotal();
    }
    $vendor.on('change', function () {
        syncVendorName();
        syncApplyGstFromVendor();
    });
    $(document).on('select2:select', '#poVendor', function () {
        syncVendorName();
        syncApplyGstFromVendor();
    });
    syncVendorName();

    $('#poItemsBody .quo-item-row').each(function () {
        bindRow($(this));
        recalcRow($(this));
    });
    syncEmptyRow();
    recalcTotal();

    // New PO: default Apply GST from selected vendor's GSTIN
    if ((parseInt($('#poForm input[name="id"]').val(), 10) || 0) <= 0) {
        syncApplyGstFromVendor();
    }

    var productAddLock = false;

    function hasProductLine(pid, vid) {
        var found = false;
        $('#poItemsBody .quo-item-row').each(function () {
            var rPid = parseInt($(this).find('input[name="product_id[]"]').val(), 10) || 0;
            var rVid = parseInt($(this).find('input[name="variant_id[]"]').val(), 10) || 0;
            if (rPid === pid && rVid === vid) {
                found = true;
                return false;
            }
        });
        return found;
    }

    function addProductFromPicker($picker) {
        if (productAddLock) return;
        var rawVal = String($picker.val() || '');
        if (!rawVal) return;

        var $opt = $picker.find('option:selected');
        var pid = parseInt($opt.attr('data-product-id') || rawVal.split(':')[0], 10) || 0;
        var vid = parseInt($opt.attr('data-variant-id') || rawVal.split(':')[1] || '0', 10) || 0;
        if (pid <= 0) return;

        if (hasProductLine(pid, vid)) {
            if (window.toastr) {
                toastr.warning('This product is already added.');
            } else {
                window.alert('This product is already added.');
            }
            $picker.val(null).trigger('change.select2');
            return;
        }

        productAddLock = true;

        var label = $.trim($opt.text() || '');
        var hsn = $opt.attr('data-hsn') || '';
        var unit = $opt.attr('data-unit') || '';
        var price = parseFloat($opt.attr('data-price')) || 0;
        var gstRate = parseFloat($opt.attr('data-gst-rate')) || 0;
        var tpl = document.getElementById('poItemRowTpl');
        if (!tpl) {
            productAddLock = false;
            return;
        }

        var node = document.importNode(tpl.content, true);
        $('#poItemsBody').append(node);
        var $row = $('#poItemsBody .quo-item-row').last();
        $row.find('input[name="product_id[]"]').val(pid);
        $row.find('input[name="variant_id[]"]').val(vid);
        $row.find('.quo-prod-name').text(label);
        $row.find('.quo-hsn').val(hsn);
        $row.find('.quo-unit').val(unit);
        $row.find('.quo-qty').val('1');
        $row.find('.quo-rate').val(money(price));
        $row.find('.quo-gst-rate').val(money(gstRate));
        $row.find('.po-gst-hidden').val(money(gstRate));
        bindRow($row);
        recalcRow($row);
        syncEmptyRow();
        recalcTotal();

        $picker.val(null).trigger('change.select2');
        setTimeout(function () { productAddLock = false; }, 0);
    }

    $('#poProductPicker').on('change', function () {
        addProductFromPicker($(this));
    });
    $(document).on('select2:select', '#poProductPicker', function () {
        addProductFromPicker($(this));
    });

    if (typeof window.autosize === 'function') {
        window.autosize($('#poForm .autosize'));
    }

    if (window.CrmSelect2 && typeof window.CrmSelect2.init === 'function') {
        window.CrmSelect2.init($('#poForm'));
    }
})();
