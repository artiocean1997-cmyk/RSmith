/**
 * Sales order form — customer preview + items qty/rate/amount
 */
(function () {
    if (!window.jQuery) return;

    var $form = jQuery('#salesOrderForm');
    if (!$form.length) return;

    if (window.CrmSelect2 && typeof window.CrmSelect2.init === 'function') {
        window.CrmSelect2.init($form);
    }

    function esc(s) {
        return jQuery('<div>').text(s || '').html();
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

        var head = '<div class="quo-prev-head">';
        head += '<strong><i class="fa-solid fa-user-check"></i> ' + esc(name) + '</strong>';
        if (code) head += '<span class="quo-prev-badge">' + esc(code) + '</span>';
        if (company) head += '<span class="quo-prev-company"><i class="fa-solid fa-building"></i> ' + esc(company) + '</span>';
        head += '</div>';

        var meta = [];
        if (contact && contact !== name) {
            meta.push('<span class="quo-prev-item"><i class="fa-solid fa-id-badge"></i> ' + esc(contact) + '</span>');
        }
        if (gstin) {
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
        if (!$gstin.length) return '';
        var $opt = jQuery('#customer_id option:selected');
        var id = parseInt($opt.val(), 10) || 0;
        var gstin = id > 0 ? jQuery.trim($opt.attr('data-gstin') || '') : '';
        if (force || jQuery.trim($gstin.val()) === '') {
            $gstin.val(gstin);
        }
        return gstin;
    }

    function syncApplyGstFromCustomer() {
        var $opt = jQuery('#customer_id option:selected');
        var id = parseInt($opt.val(), 10) || 0;
        var gstin = fillCustomerGstin(true);
        var checked = id > 0 && gstin !== '';
        jQuery('#apply_gst').prop('checked', checked);
        jQuery('#apply_gst_foot').prop('checked', checked);
        jQuery('#apply_gst').triggerHandler('change');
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

    function escAttr(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;');
    }

    function rebuildProductPicker(items, priceListId) {
        var $picker = jQuery('#quoProductPicker');
        if (!$picker.length) return;
        if (window.CrmSelect2 && typeof window.CrmSelect2.destroy === 'function') {
            window.CrmSelect2.destroy($picker);
        }
        var html = '<option value="">Search &amp; select product…</option>';
        if (!items || !items.length) {
            html += '<option value="" disabled>' +
                (priceListId > 0
                    ? 'No products in this customer price list'
                    : 'No products found') +
                '</option>';
        } else {
            items.forEach(function (it) {
                html += '<option value="' + escAttr(it.value) + '"'
                    + ' data-product-id="' + (it.product_id || 0) + '"'
                    + ' data-variant-id="' + (it.variant_id || 0) + '"'
                    + ' data-hsn="' + escAttr(it.hsn || '') + '"'
                    + ' data-unit="' + escAttr(it.unit || '') + '"'
                    + ' data-price="' + escAttr(it.price != null ? it.price : 0) + '"'
                    + ' data-gst-rate="' + escAttr(it.gst_rate != null ? it.gst_rate : 0) + '"'
                    + ' data-description="' + escAttr(it.description || '') + '">'
                    + esc(it.label || '') + '</option>';
            });
        }
        $picker.html(html).val('');
        if (window.CrmSelect2) {
            if (typeof window.CrmSelect2.rebind === 'function') {
                window.CrmSelect2.rebind($picker);
            } else if (typeof window.CrmSelect2.init === 'function') {
                window.CrmSelect2.init($picker);
            }
        }
        var $help = jQuery('#quoProductPickerHelp');
        if ($help.length) {
            var n = items ? items.length : 0;
            if (n <= 0) {
                $help.text(priceListId > 0 ? 'No products in price list' : 'No products available');
            } else {
                $help.text(n + ' product(s) available' + (priceListId > 0 ? ' (from price list)' : ' (all products)'));
            }
        }
    }

    function clearItemRows() {
        var $body = jQuery('#quoItemsBody');
        if (!$body.length) return;
        $body.find('.quo-item-row').remove();
        var $empty = jQuery('#quoItemsEmptyRow');
        if ($empty.length) {
            $empty.prop('hidden', false);
        } else {
            $body.append(
                '<tr class="quo-empty-row" id="quoItemsEmptyRow">' +
                '<td colspan="9" class="quo-empty-row">Select a product above to add it to the grid.</td></tr>'
            );
        }
        jQuery('#quoSubtotal').text('0.00');
        jQuery('#quoTaxTotal').text('0.00');
        var transport = parseFloat(jQuery('#quoTransportCharges').val()) || 0;
        var freight = parseFloat(jQuery('#quoFreightCharges').val()) || 0;
        jQuery('#quoGrandTotal').text((transport + freight).toFixed(2));
    }

    function loadProductsForCustomer() {
        var url = window.SO_PRODUCTS_URL || '';
        if (!url) return;
        var $opt = jQuery('#customer_id option:selected');
        var customerId = parseInt($opt.val(), 10) || 0;
        var priceListId = parseInt($opt.attr('data-price-list-id'), 10) || 0;
        if (customerId <= 0) {
            rebuildProductPicker([], 0);
            return;
        }
        var body = new FormData();
        body.append('customer_id', String(customerId));
        body.append('price_list_id', String(priceListId));
        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: body
        })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                var items = (json && json.data) ? json.data : [];
                var plId = (json && json.price_list_id) ? parseInt(json.price_list_id, 10) || 0 : priceListId;
                rebuildProductPicker(items, plId);
                if (plId > 0 && items.length === 0 && window.toastr) {
                    toastr.warning('No products found in customer price list.');
                }
            })
            .catch(function () {
                if (window.toastr) toastr.error('Failed to load products.');
            });
    }

    jQuery('#customer_id').on('change select2:select select2:clear', function () {
        updateCustomerPreview();
        fillCustomerAddresses(true);
        syncApplyGstFromCustomer();
        clearItemRows();
        loadProductsForCustomer();
    });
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
        return n.toFixed(2);
    }

    function isGstEnabled() {
        var $chk = jQuery('#apply_gst');
        return $chk.length ? $chk.is(':checked') : true;
    }

    function recalcRow($row) {
        var qty = parseFloat($row.find('.quo-qty').val()) || 0;
        var rate = parseFloat($row.find('.quo-rate').val()) || 0;
        var base = qty * rate;
        var gstRate = parseFloat($row.find('.quo-gst-rate').val()) || 0;
        var taxAmt = isGstEnabled() ? (base * gstRate / 100) : 0;
        $row.find('.quo-tax-amount').val(money(taxAmt));
        // Line Amount: include GST when Apply GST is on
        $row.find('.quo-amount').val(money(isGstEnabled() ? (base + taxAmt) : base));
        $row.attr('data-base-amount', String(base));
    }

    function recalcTotal() {
        var subtotal = 0;
        var taxTotal = 0;
        jQuery('#quoItemsBody .quo-item-row').each(function () {
            var $row = jQuery(this);
            var qty = parseFloat($row.find('.quo-qty').val()) || 0;
            var rate = parseFloat($row.find('.quo-rate').val()) || 0;
            // Subtotal stays exclusive (qty × rate); GST is shown separately
            subtotal += qty * rate;
            taxTotal += parseFloat($row.find('.quo-tax-amount').val()) || 0;
        });
        var transport = parseFloat(jQuery('#quoTransportCharges').val()) || 0;
        var freight = parseFloat(jQuery('#quoFreightCharges').val()) || 0;
        jQuery('#quoSubtotal').text(money(subtotal));
        jQuery('#quoTaxTotal').text(money(taxTotal));
        jQuery('#quoGrandTotal').text(money(subtotal + taxTotal + transport + freight));
    }

    function syncEmptyRow() {
        var hasRows = jQuery('#quoItemsBody .quo-item-row').length > 0;
        jQuery('#quoItemsEmptyRow').prop('hidden', hasRows);
    }

    function bindRow($row) {
        $row.on('input change', '.quo-qty', function () {
            recalcRow($row);
            recalcTotal();
        });
        $row.on('input change', '.quo-rate', function () {
            jQuery(this).data('touched', true);
            recalcRow($row);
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
        jQuery('#quoItemsBody .quo-item-row').each(function () {
            recalcRow(jQuery(this));
        });
        recalcTotal();
    });

    // New SO: default Apply GST from selected customer's GSTIN
    if ((parseInt(jQuery('#salesOrderForm input[name="id"]').val(), 10) || 0) <= 0) {
        syncApplyGstFromCustomer();
    }

    jQuery('#quoItemsBody .quo-item-row').each(function () {
        bindRow(jQuery(this));
        recalcRow(jQuery(this));
    });
    syncEmptyRow();
    recalcTotal();

    var productAddLock = false;

    function hasProductLine(pid, vid) {
        var found = false;
        jQuery('#quoItemsBody .quo-item-row').each(function () {
            var rPid = parseInt(jQuery(this).find('input[name="product_id[]"]').val(), 10) || 0;
            var rVid = parseInt(jQuery(this).find('input[name="variant_id[]"]').val(), 10) || 0;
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

        var label = jQuery.trim($opt.text() || '');
        var hsn = $opt.attr('data-hsn') || '';
        var unit = $opt.attr('data-unit') || '';
        var price = parseFloat($opt.attr('data-price')) || 0;
        var gstRate = parseFloat($opt.attr('data-gst-rate')) || 0;
        var tpl = document.getElementById('quoItemRowTpl');
        if (!tpl) {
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
        $row.find('.quo-hsn').val(hsn);
        $row.find('.quo-unit').val(unit);
        $row.find('.quo-qty').val('1');
        $row.find('.quo-rate').val(money(price));
        $row.find('.quo-gst-rate').val(money(gstRate));
        bindRow($row);
        recalcRow($row);
        syncEmptyRow();
        recalcTotal();

        $picker.val(null).trigger('change.select2');
        setTimeout(function () { productAddLock = false; }, 0);
    }

    // Select2 fires select + change — lock prevents double-add
    jQuery('#quoProductPicker').on('change', function () {
        addProductFromPicker(jQuery(this));
    });
    jQuery(document).on('select2:select', '#quoProductPicker', function () {
        addProductFromPicker(jQuery(this));
    });

    // CKEditor 5 v49 — Remarks + Terms & Conditions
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
            CKE.ClassicEditor.create(el, {
                licenseKey: 'GPL',
                plugins: plugins,
                toolbar: { items: toolbar, shouldNotGroupWhenFull: true },
                placeholder: el.getAttribute('placeholder') || ''
            }).then(function (editor) {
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
        var target = $sel.data('target') || 'terms_conditions';
        var tplId = $sel.val();
        // Empty selection = keep manual editor content (do not clear)
        if (!tplId) return;
        var list = window.QUO_TERMS_TEMPLATES || [];
        var tpl = findTemplate(list, tplId);
        if (!tpl) return;
        setEditorHtml(target, tpl.content || '');
    }

    // Terms master → CKEditor (optional)
    $form.on('change', '.js-quo-tpl', function () {
        applyTemplateFromSelect(jQuery(this));
    });
    jQuery(document).on('select2:select', '#terms_template', function () {
        applyTemplateFromSelect(jQuery(this));
    });

    jQuery('#quoTransportCharges, #quoFreightCharges').on('input change', function () {
        recalcTotal();
    });

    initCkEditors();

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
        Object.keys(ckEditors).forEach(function (key) {
            var editor = ckEditors[key];
            if (editor && editor.sourceElement) {
                editor.sourceElement.value = editor.getData();
            }
        });
    });
})();
