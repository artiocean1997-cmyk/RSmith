/**
 * Quotation form — customer preview + items qty/rate/amount
 */
(function () {
    if (!window.jQuery) return;

    var $form = jQuery('#quotationForm');
    if (!$form.length) return;

    if (window.CrmSelect2 && typeof window.CrmSelect2.init === 'function') {
        window.CrmSelect2.init($form);
    }

    function esc(s) {
        return jQuery('<div>').text(s || '').html();
    }

    var indiaCountryId = parseInt($form.attr('data-india-country-id'), 10) || 0;
    var gujaratStateId = parseInt($form.attr('data-gujarat-state-id'), 10) || 0;

    function customerIsIndia() {
        var $opt = jQuery('#customer_id option:selected');
        var id = parseInt($opt.val(), 10) || 0;
        if (id <= 0) return true;
        var cid = parseInt($opt.attr('data-country-id'), 10) || 0;
        if (cid <= 0 || indiaCountryId <= 0) return true;
        return cid === indiaCountryId;
    }

    function customerIsIgst() {
        if (!customerIsIndia()) return false;
        var $opt = jQuery('#customer_id option:selected');
        var id = parseInt($opt.val(), 10) || 0;
        if (id <= 0) return false;
        var sid = parseInt($opt.attr('data-state-id'), 10) || 0;
        if (sid <= 0 || gujaratStateId <= 0) return false;
        return sid !== gujaratStateId;
    }

    function syncGstUiForCountry() {
        var show = customerIsIndia();
        var igst = show && customerIsIgst();
        var $table = jQuery('#quoItemsTable');
        jQuery('.js-gst-block').toggleClass('is-gst-off', !show);
        $table.toggleClass('is-gst-off', !show);
        $table.toggleClass('is-gst-igst', show && igst);
        $table.toggleClass('is-gst-cgst', show && !igst);
        jQuery('#quoItemsEmptyRow td').attr('colspan', show ? 15 : 13);
        jQuery('.js-gst-summary, .js-tcs-row').toggle(show);
        jQuery('.js-cgst-total-row, .js-sgst-total-row').toggle(show && !igst);
        jQuery('.js-igst-total-row').toggle(show && igst);
        if (show) {
            jQuery('#quoItemsTable .quo-th-gstamt').text(igst ? 'IGST' : 'CGST / SGST');
        }
        if (!show) {
            jQuery('#apply_gst').prop('checked', false);
            jQuery('#apply_gst_foot').prop('checked', false);
            jQuery('#quoTcsApply').prop('checked', false);
            jQuery('#quoTcsAmount').val('0.00').prop('readonly', true);
            jQuery('#gstin').val('');
        }
        jQuery('#quoItemsBody .quo-item-row').each(function () {
            recalcRow(jQuery(this));
        });
        recalcTotal();
    }

    function updateCustomerPreview() {
        var $opt = jQuery('#customer_id option:selected');
        var $wrap = jQuery('#quoCustomerPreviewWrap');
        var $box = jQuery('#quoCustomerPreview');
        if (!$box.length) return;
        var id = parseInt($opt.val(), 10) || 0;
        if (id <= 0) {
            $box.empty();
            if ($wrap.length) $wrap.prop('hidden', true);
            return;
        }
        var code = $opt.attr('data-code') || '';
        var name = $opt.attr('data-name') || $opt.text() || '';
        var company = $opt.attr('data-company') || '';
        var contact = $opt.attr('data-contact') || '';
        var gstin = $opt.attr('data-gstin') || '';
        var phone = $opt.attr('data-phone') || '';
        var whatsapp = $opt.attr('data-whatsapp') || '';
        var email = $opt.attr('data-email') || '';
        var address = $opt.attr('data-address') || '';
        var location = $opt.attr('data-location') || '';
        var showGst = customerIsIndia();

        var head = '<div class="quo-prev-head">';
        head += '<strong><i class="fa-solid fa-user-check"></i> ' + esc(name) + '</strong>';
        if (code) head += '<span class="quo-prev-badge">' + esc(code) + '</span>';
        if (company) head += '<span class="quo-prev-company"><i class="fa-solid fa-building"></i> ' + esc(company) + '</span>';
        head += '</div>';

        var meta = [];
        if (contact && contact !== name) {
            meta.push('<span class="quo-prev-item"><i class="fa-solid fa-id-badge"></i> ' + esc(contact) + '</span>');
        }
        if (showGst && gstin) {
            meta.push('<span class="quo-prev-item"><i class="fa-solid fa-file-invoice"></i> GSTIN: ' + esc(gstin) + '</span>');
        }
        if (phone) {
            meta.push('<span class="quo-prev-item"><i class="fa-solid fa-phone"></i> ' + esc(phone) + '</span>');
        }
        if (whatsapp && whatsapp !== phone) {
            meta.push('<span class="quo-prev-item"><i class="fa-brands fa-whatsapp"></i> ' + esc(whatsapp) + '</span>');
        }
        if (email) {
            meta.push('<span class="quo-prev-item"><i class="fa-solid fa-envelope"></i> ' + esc(email) + '</span>');
        }
        var addrFull = [address, location].filter(Boolean).join(', ');
        if (addrFull) {
            meta.push('<span class="quo-prev-item"><i class="fa-solid fa-location-dot"></i> ' + esc(addrFull) + '</span>');
        }

        var html = head + (meta.length ? '<div class="quo-prev-meta">' + meta.join('') + '</div>' : '');
        $box.html(html);
        if ($wrap.length) $wrap.prop('hidden', false);
    }

    function fillCustomerGstin(force) {
        var $gstin = jQuery('#gstin');
        if (!$gstin.length) return;
        if (!customerIsIndia()) {
            $gstin.val('');
            if (force) {
                jQuery('#apply_gst').prop('checked', false);
                jQuery('#apply_gst_foot').prop('checked', false);
                jQuery('#apply_gst').triggerHandler('change');
            }
            return;
        }
        var $opt = jQuery('#customer_id option:selected');
        var id = parseInt($opt.val(), 10) || 0;
        var gstin = id > 0 ? jQuery.trim($opt.attr('data-gstin') || '') : '';
        if (force || jQuery.trim($gstin.val()) === '') {
            $gstin.val(gstin);
        }
        // Customer has GSTIN → Apply GST on
        if (force && id > 0) {
            var $apply = jQuery('#apply_gst');
            if ($apply.length) {
                $apply.prop('checked', gstin !== '');
                $apply.triggerHandler('change');
            }
            jQuery('#apply_gst_foot').prop('checked', gstin !== '');
        }
    }

    function fillCustomerAddresses(force) {
        var $opt = jQuery('#customer_id option:selected');
        var id = parseInt($opt.val(), 10) || 0;
        var $bill = jQuery('#billing_address');
        var $ship = jQuery('#shipping_address');
        var $same = jQuery('#quo_same_as_billing');

        fillCustomerGstin(force);

        if (!$bill.length || !$ship.length) return;

        if (id <= 0) {
            if (force) {
                $bill.val('');
                $ship.val('').prop('readonly', false);
                if ($same.length) $same.prop('checked', false);
            }
            return;
        }

        if (!force && (jQuery.trim($bill.val()) !== '' || jQuery.trim($ship.val()) !== '')) {
            return;
        }

        var address = $opt.attr('data-address') || '';
        var location = $opt.attr('data-location') || '';
        var fallbackAddr = [address, location].filter(Boolean).join(', ');
        var billAddr = jQuery.trim($opt.attr('data-billing') || '') || fallbackAddr;
        var shipAddr = jQuery.trim($opt.attr('data-shipping') || '') || billAddr;

        $bill.val(billAddr);
        $ship.val(shipAddr);
        if ($same.length) {
            var isSame = (billAddr !== '' && shipAddr === billAddr);
            $same.prop('checked', isSame);
            $ship.prop('readonly', isSame);
        }
    }

    function loadProductsForCustomer() {
        var cid = parseInt(jQuery('#customer_id').val(), 10) || 0;
        var $sel = jQuery('#quoProductSelect');
        if (!$sel.length) return;
        var baseUrl = (window.APP_BASE_URL || '').replace(/\/+$/, '');
        var url = (baseUrl ? baseUrl + '/' : '') + 'quotation/ajax_customer_products.php?customer_id=' + cid;
        jQuery.getJSON(url, function (res) {
            if (!res || !res.ok || !Array.isArray(res.items)) return;
            $sel.empty().append('<option value="">Select Items</option>');
            res.items.forEach(function (it) {
                var $opt = jQuery('<option></option>')
                    .val(it.product_id)
                    .text(it.label)
                    .attr('data-variant-id', it.variant_id || 0)
                    .attr('data-hsn', it.hsn || '')
                    .attr('data-unit', it.unit || '')
                    .attr('data-price', it.price || 0)
                    .attr('data-gst-rate', it.gst_rate || 0);
                $sel.append($opt);
            });
            $sel.val('').trigger('change.select2');
        });
    }

    function fillCustomerRegards() {
        var $opt = jQuery('#customer_id option:selected');
        var id = parseInt($opt.val(), 10) || 0;
        var esc = function (s) { return jQuery('<div>').text(s).html(); };
        var lines = [];
        if (id > 0) {
            var name = jQuery.trim($opt.attr('data-name') || '');
            var phone = jQuery.trim($opt.attr('data-phone') || '');
            if (name) lines.push(esc(name));
            if (phone) lines.push(esc(phone));
        }
        setEditorHtml('regards', lines.length ? '<p>' + lines.join('<br>') + '</p>' : '');
    }

    function onCustomerChange() {
        syncGstUiForCountry();
        syncCurrencyUi();
        updateCustomerPreview();
        fillCustomerAddresses(true);
        fillCustomerRegards();
        loadProductsForCustomer();
        recalcTotal();
    }

    jQuery('#customer_id').on('change select2:select select2:clear', onCustomerChange);
    syncGstUiForCountry();
    syncCurrencyUi();
    updateCustomerPreview();
    fillCustomerAddresses(false);

    jQuery('#quo_same_as_billing').on('change', function () {
        var $ship = jQuery('#shipping_address');
        var $bill = jQuery('#billing_address');
        if (jQuery(this).is(':checked')) {
            $ship.val($bill.val()).prop('readonly', true);
        } else {
            $ship.prop('readonly', false);
        }
    });
    jQuery('#billing_address').on('input', function () {
        if (jQuery('#quo_same_as_billing').is(':checked')) {
            jQuery('#shipping_address').val(jQuery(this).val());
        }
    });

    function money(n) {
        n = parseFloat(n);
        if (isNaN(n) || !isFinite(n)) n = 0;
        return (Math.round(n * 100) / 100).toFixed(2);
    }

    function moneyInt(n) {
        n = parseFloat(n);
        if (isNaN(n) || !isFinite(n)) n = 0;
        return String(Math.round(n));
    }

    function qtyText(n) {
        n = parseFloat(n);
        if (isNaN(n) || !isFinite(n)) n = 0;
        var s = n.toFixed(2);
        return s.replace(/\.00$/, '').replace(/(\.\d)0$/, '$1');
    }

    function gstText(n) {
        n = parseFloat(n);
        if (isNaN(n) || !isFinite(n)) n = 0;
        if (Math.abs(n - Math.round(n)) < 0.001) return String(Math.round(n));
        return money(n);
    }

    function round2(n) {
        n = parseFloat(n);
        if (isNaN(n) || !isFinite(n)) n = 0;
        return Math.round(n * 100) / 100;
    }

    function discountPart(base, pct, amount) {
        base = Math.max(0, base);
        pct = Math.max(0, Math.min(100, pct || 0));
        if (pct > 0) return round2(base * pct / 100);
        amount = Math.max(0, amount || 0);
        if (amount > base) amount = base;
        return round2(amount);
    }

    function syncCurrencyUi() {}

    function isGstEnabled() {
        if (!customerIsIndia()) return false;
        var $chk = jQuery('#apply_gst');
        return $chk.length ? $chk.is(':checked') : true;
    }

    function recalcRow($row) {
        var qty = parseFloat($row.find('.quo-qty').val()) || 0;
        if (qty <= 0) qty = 1;
        var price = Math.max(0, parseFloat($row.find('.quo-price').val()) || 0);
        var flat = Math.max(0, parseFloat($row.find('.quo-disc-flat').val()) || 0);
        var pct = Math.max(0, Math.min(100, parseFloat($row.find('.quo-disc-pct').val()) || 0));
        var rate = round2(price - flat - (price * pct / 100));
        if (rate < 0) rate = 0;
        var amount = Math.round(qty * rate);
        $row.find('.quo-rate').val(money(rate));
        $row.find('.quo-amount').val(money(amount));
        if (!customerIsIndia()) {
            $row.find('.quo-gst-rate').val('0');
        }
        return amount;
    }

    function recalcTotal() {
        var rows = [];
        var amountSum = 0;
        var qtySum = 0;
        jQuery('#quoItemsBody .quo-item-row').each(function () {
            var $row = jQuery(this);
            var amount = recalcRow($row);
            rows.push($row);
            amountSum += amount;
            qtySum += parseFloat($row.find('.quo-qty').val()) || 0;
        });
        var cashPct = parseFloat(jQuery('#quoCashDiscPct').val()) || 0;
        var cashAmt = discountPart(amountSum, cashPct, parseFloat(jQuery('#quoCashDiscAmt').val()) || 0);
        if (cashPct > 0) jQuery('#quoCashDiscAmt').val(money(cashAmt));
        var addPct = parseFloat(jQuery('#quoAddDiscPct').val()) || 0;
        var addAmt = discountPart(amountSum, addPct, parseFloat(jQuery('#quoAddDiscAmt').val()) || 0);
        if (cashAmt + addAmt > amountSum) addAmt = round2(Math.max(0, amountSum - cashAmt));
        if (addPct > 0) jQuery('#quoAddDiscAmt').val(money(addAmt));
        var headerDisc = round2(cashAmt + addAmt);
        var shares = [];
        var used = 0;
        var last = rows.length - 1;
        rows.forEach(function ($row, i) {
            var amt = parseFloat($row.find('.quo-amount').val()) || 0;
            var share = 0;
            if (headerDisc > 0 && amountSum > 0) {
                if (i === last) share = round2(headerDisc - used);
                else {
                    share = round2(amt / amountSum * headerDisc);
                    used += share;
                }
            }
            shares.push(share);
        });
        var taxableSum = 0;
        var gstSum = 0;
        var subSum = 0;
        var gstOn = isGstEnabled();
        rows.forEach(function ($row, i) {
            var amt = parseFloat($row.find('.quo-amount').val()) || 0;
            var taxable = round2(Math.max(0, amt - shares[i]));
            var gstRate = gstOn ? (parseFloat($row.find('.quo-gst-rate').val()) || 0) : 0;
            var gstAmt = (gstOn && gstRate > 0) ? round2(taxable * gstRate / 100) : 0;
            var lineSub = round2(taxable + gstAmt);
            $row.find('.quo-taxable').val(money(taxable));
            $row.find('.quo-gst-amount').val(money(gstAmt));
            $row.find('.quo-line-sub').val(money(lineSub));
            taxableSum += taxable;
            gstSum += gstAmt;
            subSum += lineSub;
        });
        taxableSum = round2(taxableSum);
        gstSum = gstOn ? round2(gstSum) : 0;
        var transport = Math.max(0, parseFloat(jQuery('#quoTransportCharges').val()) || 0);
        var freight = Math.max(0, parseFloat(jQuery('#quoFreightCharges').val()) || 0);
        var tcsOn = jQuery('#quoTcsApply').is(':checked') && customerIsIndia();
        var tcs = tcsOn ? Math.max(0, parseFloat(jQuery('#quoTcsAmount').val()) || 0) : 0;
        if (!tcsOn) jQuery('#quoTcsAmount').val(money(0));
        var raw = round2(taxableSum + gstSum + tcs + transport + freight);
        var grand = Math.round(raw);
        var roundOff = round2(grand - raw);
        jQuery('#quoSumQty').text(qtyText(qtySum));
        jQuery('#quoSumAmount').text(money(amountSum));
        jQuery('#quoSumTaxable').text(money(taxableSum));
        jQuery('#quoSumGst').text(money(gstSum));
        jQuery('#quoSumSub').text(money(subSum));
        jQuery('#quoTaxableTotal').val(money(taxableSum));
        jQuery('#quoGstTotal').val(money(gstSum));
        var isIgstNow = jQuery('.js-igst-total-row').is(':visible');
        var halfGst = Math.round((gstSum / 2) * 100) / 100;
        jQuery('#quoCgstTotal').val(money(isIgstNow ? 0 : halfGst));
        jQuery('#quoSgstTotal').val(money(isIgstNow ? 0 : (Math.round((gstSum - halfGst) * 100) / 100)));
        jQuery('#quoIgstTotal').val(money(isIgstNow ? gstSum : 0));
        jQuery('#quoRoundOff').val(money(Math.abs(roundOff)));
        jQuery('#quoGrandTotal').val(moneyInt(grand));
    }

    function syncEmptyRow() {
        var hasRows = jQuery('#quoItemsBody .quo-item-row').length > 0;
        jQuery('#quoItemsEmptyRow').prop('hidden', hasRows);
    }

    function bindRow($row) {
        $row.on('input change', '.quo-qty, .quo-price, .quo-disc-flat, .quo-disc-pct', function () {
            recalcTotal();
        });
        $row.on('click', '.quo-remove-item', function () {
            $row.remove();
            syncEmptyRow();
            recalcTotal();
        });
    }

    jQuery('#apply_gst, #apply_gst_foot').on('change', function () {
        var checked = jQuery(this).is(':checked');
        jQuery('#apply_gst').prop('checked', checked);
        jQuery('#apply_gst_foot').prop('checked', checked);
        recalcTotal();
    });

    jQuery('#quoCashDiscAmt').on('input', function () {
        jQuery('#quoCashDiscPct').val('');
    });
    jQuery('#quoAddDiscAmt').on('input', function () {
        jQuery('#quoAddDiscPct').val('');
    });
    jQuery('#quoCashDiscPct, #quoCashDiscAmt, #quoAddDiscPct, #quoAddDiscAmt, #quoTcsAmount').on('input change', function () {
        recalcTotal();
    });
    jQuery('#quoTcsApply').on('change', function () {
        var on = jQuery(this).is(':checked');
        jQuery('#quoTcsAmount').prop('readonly', !on);
        if (!on) jQuery('#quoTcsAmount').val('0.00');
        recalcTotal();
    });

    jQuery('#quoItemsBody .quo-item-row').each(function () {
        bindRow(jQuery(this));
        recalcRow(jQuery(this));
    });
    syncEmptyRow();
    recalcTotal();

    var productAddLock = false;
    function addProductFromPicker($picker) {
        if (productAddLock) return;
        var rawVal = String($picker.val() || '');
        if (!rawVal) return;

        var $opt = $picker.find('option:selected');
        var pid = parseInt($opt.attr('data-product-id') || rawVal.split(':')[0], 10) || 0;
        var vid = parseInt($opt.attr('data-variant-id') || rawVal.split(':')[1] || '0', 10) || 0;
        if (pid <= 0) return;
        productAddLock = true;

        var label = jQuery.trim($opt.text() || '');
        var hsn = $opt.attr('data-hsn') || '';
        var unit = $opt.attr('data-unit') || '';
        var desc = $opt.attr('data-description') || '';
        var price = parseFloat($opt.attr('data-price')) || 0;
        var gstRate = parseFloat($opt.attr('data-gst-rate')) || 0;
        var tpl = document.getElementById('quoItemRowTpl');
        if (!tpl) {
            productAddLock = false;
            return;
        }

        var isDup = false;
        jQuery('#quoItemsBody .quo-item-row').each(function () {
            var rPid = String(jQuery(this).find('input[name="product_id[]"]').val() || '');
            var rVid = String(jQuery(this).find('input[name="variant_id[]"]').val() || '');
            if (rPid === String(pid) && rVid === String(vid)) {
                isDup = true;
                return false;
            }
        });
        if (isDup) {
            if (window.toastr) {
                toastr.warning('This product is already added.');
            }
            productAddLock = false;
            return;
        }

        // Prefer DOM import so <tr> always inserts correctly into <tbody>
        var node = document.importNode(tpl.content, true);
        jQuery('#quoItemsBody').append(node);
        var $row = jQuery('#quoItemsBody .quo-item-row').last();
        $row.find('input[name="product_id[]"]').val(pid);
        $row.find('input[name="variant_id[]"]').val(vid);
        $row.find('.quo-prod-name').text(label);
        $row.find('.quo-desc').val(desc);
        $row.find('.quo-hsn').val(hsn);
        $row.find('.quo-unit').val(unit);
        $row.find('.quo-qty').val('1');
        $row.find('.quo-price').val(money(price));
        $row.find('.quo-disc-flat').val('0.00');
        $row.find('.quo-disc-pct').val('0.00');
        $row.find('.quo-gst-rate').val(customerIsIndia() ? gstText(gstRate) : '0');
        bindRow($row);
        recalcRow($row);
        syncEmptyRow();
        recalcTotal();

        $picker.val(null).trigger('change.select2');
        setTimeout(function () { productAddLock = false; }, 0);
    }

    jQuery('#quoProductAddBtn').on('click', function () {
        var $picker = jQuery('#quoProductPicker');
        if (!$picker.val()) {
            if (window.toastr) toastr.error('Select an item first.');
            return;
        }
        addProductFromPicker($picker);
    });

    // CKEditor 5 v49 — Notes, Regards + Terms & Conditions
    var ckEditors = {};
    function initCkEditors() {
        var CKE = window.CKEDITOR;
        if (!CKE || !CKE.ClassicEditor) return;

        var plugins = [
            CKE.Essentials,
            CKE.Paragraph,
            CKE.Bold,
            CKE.Italic,
            CKE.Underline,
            CKE.Strikethrough,
            CKE.Heading,
            CKE.Link,
            CKE.List,
            CKE.BlockQuote,
            CKE.Table,
            CKE.TableToolbar,
            CKE.Alignment,
            CKE.Font,
            CKE.Indent,
            CKE.IndentBlock,
            CKE.Undo,
            CKE.RemoveFormat,
            CKE.SourceEditing
        ].filter(Boolean);

        var toolbar = [
            'undo', 'redo', '|',
            'heading', '|',
            'bold', 'italic', 'underline', 'strikethrough', '|',
            'fontSize', 'fontColor', 'fontBackgroundColor', '|',
            'alignment', '|',
            'bulletedList', 'numberedList', 'outdent', 'indent', '|',
            'link', 'blockQuote', 'insertTable', '|',
            'removeFormat', 'sourceEditing'
        ];

        jQuery('.js-ckeditor').each(function () {
            var el = this;
            var id = el.id || ('ck_' + Math.random().toString(36).slice(2));
            var isReadOnly = el.getAttribute('data-readonly') === '1';
            CKE.ClassicEditor.create(el, {
                licenseKey: 'GPL',
                plugins: plugins,
                toolbar: { items: isReadOnly ? [] : toolbar, shouldNotGroupWhenFull: true },
                placeholder: el.getAttribute('placeholder') || ''
            }).then(function (editor) {
                if (isReadOnly) {
                    editor.enableReadOnlyMode('quo-master-terms');
                }
                ckEditors[id] = editor;
            }).catch(function (err) {
                console.error('CKEditor init failed', err);
            });
        });
    }

    function findTemplate(list, id) {
        id = String(id || '');
        if (!id) return null;
        for (var i = 0; i < list.length; i++) {
            if (String(list[i].id) === id) return list[i];
        }
        return null;
    }

    function setEditorHtml(fieldId, html, tries) {
        tries = typeof tries === 'number' ? tries : 0;
        var editor = ckEditors[fieldId];
        if (editor && typeof editor.setData === 'function') {
            editor.setData(html || '');
            return;
        }
        if (tries < 20) {
            setTimeout(function () {
                setEditorHtml(fieldId, html, tries + 1);
            }, 100);
            return;
        }
        var el = document.getElementById(fieldId);
        if (el) el.value = html || '';
    }

    function applyTemplateFromSelect($sel) {
        var target = document.getElementById($sel.data('target') || 'terms_conditions_preview');
        if (!target) return;
        var tpl = findTemplate(window.QUO_TERMS_TEMPLATES || [], $sel.val());
        target.innerHTML = tpl ? (tpl.content || '') : '';
    }

    $form.on('submit', function () {
        Object.keys(ckEditors).forEach(function (fieldId) {
            var el = document.getElementById(fieldId);
            if (el) el.value = ckEditors[fieldId].getData();
        });
    });

    // Terms master → CKEditor
    $form.on('change', '.js-quo-tpl', function () {
        applyTemplateFromSelect(jQuery(this));
    });
    jQuery(document).on('select2:select select2:clear', '#terms_template', function () {
        applyTemplateFromSelect(jQuery(this));
    });

    jQuery('#quoTransportCharges, #quoFreightCharges').on('input change', function () {
        recalcTotal();
    });

    initCkEditors();

    function ymdLocal(d) {
        var m = String(d.getMonth() + 1).padStart(2, '0');
        var day = String(d.getDate()).padStart(2, '0');
        return d.getFullYear() + '-' + m + '-' + day;
    }

    function todayYmd() {
        var d = new Date();
        d.setHours(0, 0, 0, 0);
        return ymdLocal(d);
    }

    function tomorrowYmd() {
        var d = new Date();
        d.setHours(0, 0, 0, 0);
        d.setDate(d.getDate() + 1);
        return ymdLocal(d);
    }

    function syncExpiryMin() {
        var $exp = jQuery('#expiry_date');
        if (!$exp.length) return;
        var min = todayYmd();
        var cur = String($exp.val() || '');
        // Keep existing past value editable until user changes it
        if (!(cur && cur < min)) {
            $exp.attr('min', min);
        }
        if (cur && cur < min && document.activeElement === $exp[0]) {
            $exp.attr('min', min);
        }
    }

    function toYmd(val) {
        var s = String(val || '').trim();
        var m = s.match(/^(\d{2})-(\d{2})-(\d{4})$/);
        return m ? (m[3] + '-' + m[2] + '-' + m[1]) : s;
    }

    syncExpiryMin();
    jQuery('#expiry_date').on('change blur', function () {
        var min = todayYmd();
        jQuery(this).attr('min', min);
        var v = toYmd(jQuery(this).val());
        if (v && v < min) {
            jQuery(this).val('');
            if (window.toastr) {
                toastr.error('Expiry date cannot be before today.');
            }
        }
    });

    $form.on('submit', function (e) {
        var itemRows = jQuery('#quoItemsBody .quo-item-row');
        if (itemRows.length === 0) {
            e.preventDefault();
            if (window.toastr) {
                toastr.error('Please add at least one product item before saving.');
            } else {
                alert('Please add at least one product item before saving.');
            }
            return false;
        }
        var exp = toYmd(jQuery('#expiry_date').val());
        if (exp) {
            if (exp < todayYmd()) {
                e.preventDefault();
                if (window.toastr) {
                    toastr.error('Expiry date cannot be before today.');
                } else {
                    alert('Expiry date cannot be before today.');
                }
                return false;
            }
        }
        Object.keys(ckEditors).forEach(function (key) {
            var editor = ckEditors[key];
            if (editor && editor.sourceElement) {
                editor.sourceElement.value = editor.getData();
            }
        });
    });
})();
