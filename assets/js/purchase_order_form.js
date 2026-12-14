/**
 * Purchase Order add/edit — product picker + line totals + state-wise GST
 */
(function () {
    if (!(window.jQuery && document.getElementById('poForm'))) {
        return;
    }
    var $ = window.jQuery;
    var $form = $('#poForm');
    var indiaCountryId = parseInt($form.attr('data-india-country-id'), 10) || 0;
    var gujaratStateId = parseInt($form.attr('data-gujarat-state-id'), 10) || 0;

    function money(n) {
        var v = Math.round((parseFloat(n) || 0) * 100) / 100;
        return v.toFixed(2);
    }

    function currentCurrencySymbol() {
        var $opt = $('#poVendor option:selected');
        var sym = ($opt.attr('data-currency-symbol') || '').trim();
        return sym || '₹';
    }

    function moneyLabel(n) {
        return currentCurrencySymbol() + ' ' + money(n);
    }

    function syncCurrencyUi() {
        var sym = currentCurrencySymbol();
        $('.js-currency-rate-head').text('Rate (' + sym + ')');
        $('.js-currency-amount-head').text('Amount (' + sym + ')');
    }

    function vendorIsIndia() {
        var $opt = $('#poVendor option:selected');
        var id = parseInt($opt.val(), 10) || 0;
        if (id <= 0) return true;
        var cid = parseInt($opt.attr('data-country-id'), 10) || 0;
        if (cid <= 0 || indiaCountryId <= 0) return true;
        return cid === indiaCountryId;
    }

    function vendorIsIgst() {
        if (!vendorIsIndia()) return false;
        var $opt = $('#poVendor option:selected');
        var id = parseInt($opt.val(), 10) || 0;
        if (id <= 0) return false;
        var sid = parseInt($opt.attr('data-state-id'), 10) || 0;
        if (sid <= 0 || gujaratStateId <= 0) return false;
        return sid !== gujaratStateId;
    }

    function syncGstUiForVendor() {
        var show = vendorIsIndia();
        var igst = show && vendorIsIgst();
        var $table = $('#poItemsTable');
        $('.js-gst-block').toggleClass('is-gst-off', !show);
        $table.toggleClass('is-gst-off', !show);
        $table.toggleClass('is-gst-igst', show && igst);
        $table.toggleClass('is-gst-cgst', show && !igst);
        var span = !show ? 5 : (igst ? 7 : 8);
        $table.find('.js-gst-totals-span').attr('colspan', span);
        $('#poItemsEmptyRow td').attr('colspan', !show ? 7 : (igst ? 9 : 10));
        if (!show) {
            $('#apply_gst').prop('checked', false);
            $('#apply_gst_foot, #apply_gst_foot_igst').prop('checked', false);
        }
        $('#poItemsBody .quo-item-row').each(function () {
            recalcRow($(this));
        });
        recalcTotal();
    }

    function isGstEnabled() {
        if (!vendorIsIndia()) return false;
        var $chk = $('#apply_gst');
        return $chk.length ? $chk.is(':checked') : true;
    }

    function recalcRow($row) {
        var qty = parseFloat($row.find('.quo-qty').val()) || 0;
        var rate = parseFloat($row.find('.quo-rate').val()) || 0;
        var base = qty * rate;
        var gstRate = parseFloat($row.find('.quo-gst-rate').val()) || 0;
        var taxAmt = isGstEnabled() ? (base * gstRate / 100) : 0;
        var half = Math.round((taxAmt / 2) * 100) / 100;
        var igst = vendorIsIgst();
        $row.find('.quo-tax-amount').val(money(taxAmt));
        $row.find('.quo-cgst-amount').val(money(igst ? 0 : half));
        $row.find('.quo-sgst-amount').val(money(igst ? 0 : (Math.round((taxAmt - half) * 100) / 100)));
        $row.find('.quo-igst-amount').val(money(igst ? taxAmt : 0));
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
        var igst = vendorIsIgst();
        var half = Math.round((taxTotal / 2) * 100) / 100;
        $('#poSubtotal').text(moneyLabel(subtotal));
        $('#poTaxTotal').text(moneyLabel(taxTotal));
        $('#poCgstTotal').text(moneyLabel(igst ? 0 : half));
        $('#poSgstTotal').text(moneyLabel(igst ? 0 : (Math.round((taxTotal - half) * 100) / 100)));
        $('#poIgstTotal').text(moneyLabel(igst ? taxTotal : 0));
        $('#poGrandTotal').text(moneyLabel(Math.round(subtotal + taxTotal)));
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

    $('#apply_gst, #apply_gst_foot, #apply_gst_foot_igst').on('change', function () {
        var checked = $(this).is(':checked');
        $('#apply_gst').prop('checked', checked);
        $('#apply_gst_foot, #apply_gst_foot_igst').prop('checked', checked);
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
        syncGstUiForVendor();
        if (!vendorIsIndia()) {
            $('#apply_gst').prop('checked', false);
            $('#apply_gst_foot, #apply_gst_foot_igst').prop('checked', false);
            $('#poItemsBody .quo-item-row').each(function () {
                recalcRow($(this));
            });
            recalcTotal();
            return;
        }
        var $opt = $vendor.find('option:selected');
        var id = parseInt($opt.val(), 10) || 0;
        var gstin = id > 0 ? $.trim($opt.attr('data-gstin') || '') : '';
        var checked = gstin !== '';
        $('#apply_gst').prop('checked', checked);
        $('#apply_gst_foot, #apply_gst_foot_igst').prop('checked', checked);
        $('#poItemsBody .quo-item-row').each(function () {
            recalcRow($(this));
        });
        recalcTotal();
    }
    $vendor.on('change', function () {
        syncVendorName();
        syncCurrencyUi();
        syncApplyGstFromVendor();
    });
    $(document).on('select2:select', '#poVendor', function () {
        syncVendorName();
        syncCurrencyUi();
        syncApplyGstFromVendor();
    });
    syncVendorName();
    syncCurrencyUi();
    syncGstUiForVendor();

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
