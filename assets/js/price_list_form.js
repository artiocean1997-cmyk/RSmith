/**
 * Price List — Set Price List grid (category filter, bulk/net discount, inline rates)
 */
(function () {
    var form = document.getElementById('priceListForm');
    var tbody = document.querySelector('#plItemsTable tbody');
    var catSel = document.getElementById('flt_product_category_id');
    var subSel = document.getElementById('flt_product_subcategory_id');
    var bulkInput = document.getElementById('pl_bulk_discount');
    var applyBtn = document.getElementById('plApplyDiscount');
    var viewBtn = document.getElementById('plViewProducts');
    var titleInput = document.getElementById('pl_title');
    var titleText = document.getElementById('plSetTitleText');
    if (!form || !tbody) {
        return;
    }

    var tree = window.PL_SUBCATEGORY_TREE || {};
    var productsUrl = window.PL_PRODUCTS_URL || '';

    function money(n) {
        var v = Math.round((parseFloat(n) || 0) * 100) / 100;
        return v.toFixed(2);
    }

    function gstLabel(n) {
        var s = money(n);
        return s.replace(/\.?0+$/, '') || '0';
    }

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function syncTitle() {
        if (!titleText) return;
        var t = (titleInput && titleInput.value ? titleInput.value : '').trim();
        titleText.textContent = t !== '' ? t : '…';
    }

    function refreshSubcategories() {
        if (!subSel) return;
        var cid = catSel ? String(catSel.value || '') : '';
        var keep = subSel.value;
        var opts = '<option value="">Select sub category</option>';
        var list = cid && tree[cid] ? tree[cid] : [];
        list.forEach(function (s) {
            opts += '<option value="' + s.id + '"' + (String(s.id) === String(keep) ? ' selected' : '') + '>'
                + escapeHtml(s.name) + '</option>';
        });
        if (window.jQuery && window.CrmSelect2 && typeof window.CrmSelect2.destroy === 'function') {
            window.CrmSelect2.destroy(jQuery(subSel));
        }
        subSel.innerHTML = opts;
        if (!cid) {
            subSel.value = '';
        }
        if (window.jQuery && window.CrmSelect2) {
            if (typeof window.CrmSelect2.rebind === 'function') {
                window.CrmSelect2.rebind(jQuery(subSel));
            } else if (typeof window.CrmSelect2.init === 'function') {
                window.CrmSelect2.init(jQuery(subSel));
            }
        }
    }

    function clearEmptyRow() {
        var empty = tbody.querySelector('.pl-empty-row');
        if (empty) empty.remove();
    }

    function renumber() {
        tbody.querySelectorAll('.pl-item-row').forEach(function (tr, i) {
            var sr = tr.querySelector('.crm-sr');
            if (sr) sr.textContent = String(i + 1);
        });
    }

    function recalcRow(tr) {
        if (!tr) return;
        var baseEl = tr.querySelector('.pl-base');
        var gstEl = tr.querySelector('.pl-gst');
        var discEl = tr.querySelector('.pl-disc-pct');
        var rateEl = tr.querySelector('.pl-rate');
        var base = parseFloat(baseEl && baseEl.value) || 0;
        var gst = parseFloat(gstEl && gstEl.value) || 0;
        var rate = parseFloat(rateEl && rateEl.value) || 0;
        if (rate < 0) rate = 0;
        var discAmt = Math.max(0, Math.round((base - rate) * 100) / 100);
        var discPct = base > 0 ? Math.round((discAmt / base) * 10000) / 100 : 0;
        if (discEl) discEl.value = money(discPct);
        if (rateEl) rateEl.value = money(rate);

        var amt = tr.querySelector('.pl-disc-amt');
        var pctLabel = tr.querySelector('.pl-disc-pct-label');
        var priceBase = tr.querySelector('.pl-price-base');
        var priceInc = tr.querySelector('.pl-price-inc');
        if (amt) amt.textContent = money(discAmt);
        if (pctLabel) pctLabel.textContent = money(discPct) + '%';
        if (priceBase) priceBase.textContent = money(base);
        if (priceInc) {
            priceInc.textContent = 'Include: ' + money(base * (1 + gst / 100)) + ' (GST ' + gstLabel(gst) + '%)';
        }
    }

    function applyDiscountToRow(tr, pct) {
        var baseEl = tr.querySelector('.pl-base');
        var rateEl = tr.querySelector('.pl-rate');
        var discEl = tr.querySelector('.pl-disc-pct');
        var base = parseFloat(baseEl && baseEl.value) || 0;
        pct = Math.max(0, Math.min(100, parseFloat(pct) || 0));
        var rate = Math.round(base * (1 - pct / 100) * 100) / 100;
        if (rateEl) rateEl.value = money(rate);
        if (discEl) discEl.value = money(pct);
        recalcRow(tr);
    }

    function buildRow(p, existing) {
        existing = existing || {};
        var base = parseFloat(existing.base_price != null ? existing.base_price : p.base_price) || 0;
        var gst = parseFloat(existing.gst_rate != null ? existing.gst_rate : p.gst_rate) || 0;
        var disc = parseFloat(existing.discount_percent != null ? existing.discount_percent : 0) || 0;
        var rate = parseFloat(existing.rate != null ? existing.rate : 0) || 0;
        if (rate <= 0) {
            rate = disc > 0 ? Math.round(base * (1 - disc / 100) * 100) / 100 : base;
        }
        if (disc <= 0 && base > 0 && rate > 0 && rate < base) {
            disc = Math.round(((base - rate) / base) * 10000) / 100;
        }
        var inclusive = Math.round(base * (1 + gst / 100) * 100) / 100;
        var discAmt = Math.max(0, Math.round((base - rate) * 100) / 100);
        var name = p.name || existing.product_name || '';
        var code = p.code || existing.product_code || '';
        var unit = p.unit || existing.unit || '';
        var cat = p.category_name || existing.category_name || '—';
        var sub = p.subcategory_name || existing.subcategory_name || '';
        var pid = p.product_id || existing.product_id || 0;

        var tr = document.createElement('tr');
        tr.className = 'pl-item-row';
        tr.setAttribute('data-product-id', String(pid));
        tr.innerHTML =
            '<td class="pl-col-sr"><span class="crm-sr">1</span></td>' +
            '<td class="pl-col-cat"><div class="pl-cat-stack">' +
                '<span class="pl-cat-main">' + escapeHtml(cat) + '</span>' +
                (sub ? '<span class="pl-cat-sub">' + escapeHtml(sub) + '</span>' : '') +
            '</div></td>' +
            '<td class="pl-col-name">' +
                '<input type="hidden" name="product_id[]" value="' + pid + '">' +
                '<input type="hidden" name="variant_id[]" value="' + (parseInt(p.variant_id || p.product_variant_id || p.vid || 0, 10) || 0) + '">' +
                '<input type="hidden" name="product_name[]" value="' + escapeHtml(name) + '">' +
                '<input type="hidden" name="unit[]" value="' + escapeHtml(unit) + '">' +
                '<input type="hidden" name="base_price[]" class="pl-base" value="' + money(base) + '">' +
                '<input type="hidden" name="gst_rate[]" class="pl-gst" value="' + money(gst) + '">' +
                '<input type="hidden" name="discount_percent[]" class="pl-disc-pct" value="' + money(disc) + '">' +
                '<div class="pl-prod-meta">' +
                    '<div><span class="pl-meta-label">Name:</span> <span class="pl-meta-name">' + escapeHtml(name) + '</span></div>' +
                    (p.variant_name ? '<div><span class="pl-meta-label">Variant:</span> <span class="pl-meta-variant">' + escapeHtml(p.variant_name) + '</span></div>' : '') +
                    '<div><span class="pl-meta-label">Code:</span> <span class="pl-meta-code">' + escapeHtml(code || '—') + '</span></div>' +
                '</div>' +
            '</td>' +
            '<td class="pl-col-price"><div class="pl-price-meta">' +
                '<div class="pl-price-base">' + money(base) + '</div>' +
                '<div class="pl-price-inc">Include: ' + money(inclusive) + ' (GST ' + gstLabel(gst) + '%)</div>' +
            '</div></td>' +
            '<td class="pl-col-selling">' +
                '<input type="number" step="0.01" min="0" name="rate[]" class="form-control pl-rate" value="' + money(rate) + '">' +
            '</td>' +
            '<td class="pl-col-disc"><div class="pl-disc-meta">' +
                '<div><span class="pl-meta-label">Discount Amount:</span> <span class="pl-disc-amt">' + money(discAmt) + '</span></div>' +
                '<div><span class="pl-meta-label">Discount Percentage:</span> <span class="pl-disc-pct-label">' + money(disc) + '%</span></div>' +
            '</div></td>' +
            '<td class="pl-col-act"><div class="pl-row-actions">' +
                '<button type="button" class="btn-primary btn-sm pl-btn-net">Net Discount</button>' +
                '<button type="button" class="btn-danger btn-sm pl-btn-clear">Clear</button>' +
            '</div></td>';
        return tr;
    }

    function existingMap() {
        var map = {};
        tbody.querySelectorAll('.pl-item-row').forEach(function (tr) {
            var id = tr.getAttribute('data-product-id');
            if (!id) return;
            map[id] = {
                product_id: parseInt(id, 10),
                rate: tr.querySelector('.pl-rate') && tr.querySelector('.pl-rate').value,
                base_price: tr.querySelector('.pl-base') && tr.querySelector('.pl-base').value,
                gst_rate: tr.querySelector('.pl-gst') && tr.querySelector('.pl-gst').value,
                discount_percent: tr.querySelector('.pl-disc-pct') && tr.querySelector('.pl-disc-pct').value,
                product_name: tr.querySelector('input[name="product_name[]"]') && tr.querySelector('input[name="product_name[]"]').value,
                unit: tr.querySelector('input[name="unit[]"]') && tr.querySelector('input[name="unit[]"]').value,
                product_code: tr.querySelector('.pl-meta-code') && tr.querySelector('.pl-meta-code').textContent,
                category_name: tr.querySelector('.pl-cat-main') && tr.querySelector('.pl-cat-main').textContent,
                subcategory_name: tr.querySelector('.pl-cat-sub') && tr.querySelector('.pl-cat-sub').textContent
            };
        });
        return map;
    }

    function loadProducts() {
        if (!productsUrl) return;
        var catId = catSel ? String(catSel.value || '').trim() : '';
        var subId = subSel ? String(subSel.value || '').trim() : '';
        if (!catId || !subId) {
            if (window.toastr) toastr.error('Select product category and sub category first.');
            else alert('Select product category and sub category first.');
            return;
        }
        var body = new FormData();
        body.append('product_category_id', catId);
        body.append('product_subcategory_id', subId);
        viewBtn && (viewBtn.disabled = true);
        fetch(productsUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: body
        })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                var rows = (json && json.data) ? json.data : [];
                var keep = existingMap();
                var bulkPct = parseFloat(bulkInput && bulkInput.value) || 0;
                clearEmptyRow();
                if (!rows.length) {
                    if (!tbody.querySelector('.pl-item-row')) {
                        tbody.innerHTML = '<tr class="pl-empty-row"><td colspan="7" class="pl-empty-cell">No products found for selected category / sub category.</td></tr>';
                    }
                    if (window.toastr) toastr.warning('No products found for selected category / sub category.');
                    return;
                }
                var added = 0;
                rows.forEach(function (p) {
                    var pid = String(p.product_id);
                    if (keep[pid]) {
                        return;
                    }
                    var tr = buildRow(p, {});
                    tbody.appendChild(tr);
                    if (bulkPct > 0) {
                        applyDiscountToRow(tr, bulkPct);
                    } else {
                        recalcRow(tr);
                    }
                    added++;
                });
                renumber();
                if (window.toastr) {
                    if (added > 0) {
                        toastr.success(added + ' product(s) added for selected category / sub category.');
                    } else {
                        toastr.info('Those products are already in the list.');
                    }
                }
            })
            .catch(function () {
                if (window.toastr) toastr.error('Failed to load products.');
            })
            .finally(function () {
                if (viewBtn) viewBtn.disabled = false;
            });
    }

    if (titleInput) {
        titleInput.addEventListener('input', syncTitle);
        syncTitle();
    }

    if (catSel) {
        if (window.jQuery) {
            jQuery(catSel).on('change select2:select', refreshSubcategories);
        } else {
            catSel.addEventListener('change', refreshSubcategories);
        }
    }
    refreshSubcategories();

    if (viewBtn) {
        viewBtn.addEventListener('click', function (e) {
            e.preventDefault();
            loadProducts();
        });
    }

    if (applyBtn) {
        applyBtn.addEventListener('click', function (e) {
            e.preventDefault();
            var pct = parseFloat(bulkInput && bulkInput.value);
            if (isNaN(pct) || pct < 0 || pct > 100) {
                if (window.toastr) toastr.error('Enter a valid discount % (0–100).');
                else alert('Enter a valid discount % (0–100).');
                return;
            }
            var rows = tbody.querySelectorAll('.pl-item-row');
            if (!rows.length) {
                if (window.toastr) toastr.warning('Load products first.');
                return;
            }
            rows.forEach(function (tr) {
                applyDiscountToRow(tr, pct);
            });
            if (window.toastr) toastr.success('Discount ' + money(pct) + '% applied.');
        });
    }

    tbody.addEventListener('input', function (e) {
        var rate = e.target.closest('.pl-rate');
        if (!rate) return;
        recalcRow(rate.closest('tr'));
    });

    tbody.addEventListener('click', function (e) {
        var netBtn = e.target.closest('.pl-btn-net');
        var clearBtn = e.target.closest('.pl-btn-clear');
        var tr = e.target.closest('.pl-item-row');
        if (!tr) return;

        if (netBtn) {
            e.preventDefault();
            var current = tr.querySelector('.pl-disc-pct');
            var raw = window.prompt('Enter net discount %', current ? current.value : '0');
            if (raw === null) return;
            var pct = parseFloat(raw);
            if (isNaN(pct) || pct < 0 || pct > 100) {
                if (window.toastr) toastr.error('Invalid discount %.');
                return;
            }
            applyDiscountToRow(tr, pct);
            return;
        }

        if (clearBtn) {
            e.preventDefault();
            var baseEl = tr.querySelector('.pl-base');
            var rateEl = tr.querySelector('.pl-rate');
            var discEl = tr.querySelector('.pl-disc-pct');
            var base = parseFloat(baseEl && baseEl.value) || 0;
            if (rateEl) rateEl.value = money(base);
            if (discEl) discEl.value = '0.00';
            recalcRow(tr);
        }
    });

    form.addEventListener('submit', function (e) {
        var rows = tbody.querySelectorAll('.pl-item-row');
        if (!rows.length) {
            e.preventDefault();
            if (window.toastr) toastr.error('Please add at least one product rate.');
            else alert('Please add at least one product rate.');
        }
    });
})();
