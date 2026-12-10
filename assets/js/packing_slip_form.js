(function () {
    var form = document.getElementById('packingSlipForm');
    if (!form) return;

    var tbody = document.getElementById('packingItemsBody');
    var addBtn = document.getElementById('psAddItemBtn');
    var typeSel = document.getElementById('ps_add_type');
    var cartonInp = document.getElementById('ps_add_carton');
    var productSel = document.getElementById('ps_add_product');
    var qtyInp = document.getElementById('ps_add_qty');
    var weightInp = document.getElementById('ps_add_weight');
    var headerType = document.getElementById('ps_header_packing_type');

    function toastError(msg) {
        if (window.toastr) toastr.error(msg);
        else window.alert(msg);
    }

    function lineByDispatchItem(diId) {
        return document.querySelector('#psDispatchLines tr[data-dispatch-item-id="' + diId + '"]');
    }

    function packedQtyFor(diId) {
        var total = 0;
        tbody.querySelectorAll('tr.ps-item-row').forEach(function (tr) {
            var hid = tr.querySelector('input[name="dispatch_item_id[]"]');
            var q = tr.querySelector('input[name="qty[]"]');
            if (hid && parseInt(hid.value, 10) === diId && q) {
                total += parseFloat(q.value) || 0;
            }
        });
        return total;
    }

    function refreshRemainingDisplay() {
        document.querySelectorAll('#psDispatchLines tr[data-dispatch-item-id]').forEach(function (tr) {
            var di = parseInt(tr.getAttribute('data-dispatch-item-id'), 10) || 0;
            var baseRem = parseFloat(tr.getAttribute('data-remaining')) || 0;
            var used = packedQtyFor(di);
            var left = Math.max(0, Math.round((baseRem - used) * 100) / 100);
            var cell = tr.querySelector('.ps-remaining');
            if (cell) cell.textContent = left.toFixed(2);
            var opt = productSel ? productSel.querySelector('option[value="' + di + '"]') : null;
            if (opt) opt.setAttribute('data-remaining-live', String(left));
        });
    }

    function renumber() {
        var i = 1;
        tbody.querySelectorAll('tr.ps-item-row .ps-sr').forEach(function (el) {
            el.textContent = String(i++);
        });
    }

    function calcTotals() {
        var qty = 0;
        var weight = 0;
        tbody.querySelectorAll('tr.ps-item-row').forEach(function (tr) {
            var q = tr.querySelector('input[name="qty[]"]');
            var w = tr.querySelector('input[name="weight[]"]');
            qty += parseFloat(q && q.value) || 0;
            weight += parseFloat(w && w.value) || 0;
        });
        var qEl = document.getElementById('psTotalQty');
        var wEl = document.getElementById('psTotalWeight');
        var gq = document.getElementById('psGrandQty');
        var gw = document.getElementById('psGrandWeight');
        if (qEl) qEl.textContent = (Math.round(qty * 100) / 100).toFixed(2);
        if (wEl) wEl.textContent = (Math.round(weight * 100) / 100).toFixed(2);
        if (gq) gq.textContent = (Math.round(qty * 100) / 100).toFixed(2);
        if (gw) gw.textContent = (Math.round(weight * 100) / 100).toFixed(2);
    }

    function ensureEmptyRow() {
        var rows = tbody.querySelectorAll('tr.ps-item-row');
        var empty = document.getElementById('psItemsEmpty');
        if (rows.length === 0) {
            if (!empty) {
                tbody.innerHTML = '<tr class="ps-empty-row" id="psItemsEmpty"><td colspan="7" class="text-center">No packing items added yet.</td></tr>';
            }
        } else if (empty) {
            empty.parentNode.removeChild(empty);
        }
    }

    function addItem() {
        var typeId = typeSel ? (parseInt(typeSel.value, 10) || 0) : 0;
        var carton = cartonInp ? (cartonInp.value || '').trim() : '';
        var diId = productSel ? (parseInt(productSel.value, 10) || 0) : 0;
        var qty = qtyInp ? (parseFloat(qtyInp.value) || 0) : 0;
        var weight = weightInp ? (parseFloat(weightInp.value) || 0) : 0;

        if (typeId <= 0) {
            toastError('Please select Packing Type.');
            return;
        }
        if (carton === '') {
            toastError('Please enter Cartoon No.');
            return;
        }
        if (diId <= 0) {
            toastError('Please select Product.');
            return;
        }
        if (qty <= 0) {
            toastError('Please enter Qty.');
            return;
        }

        var line = lineByDispatchItem(diId);
        if (!line) {
            toastError('Product not found in dispatch.');
            return;
        }
        var baseRem = parseFloat(line.getAttribute('data-remaining')) || 0;
        var used = packedQtyFor(diId);
        var rem = Math.max(0, Math.round((baseRem - used) * 100) / 100);
        if (qty - rem > 0.0005) {
            toastError('Quantity cannot be greater than remaining quantity (' + rem.toFixed(2) + ').');
            return;
        }

        var name = line.getAttribute('data-product-name') || '';
        var pid = parseInt(line.getAttribute('data-product-id'), 10) || 0;
        var vid = parseInt(line.getAttribute('data-variant-id'), 10) || 0;
        var unit = line.getAttribute('data-unit') || '';
        var typeName = '';
        if (typeSel && typeSel.options && typeSel.selectedIndex >= 0) {
            typeName = (typeSel.options[typeSel.selectedIndex].text || '').trim();
        }
        if (!typeName) typeName = '-';

        ensureEmptyRow();
        var empty = document.getElementById('psItemsEmpty');
        if (empty) empty.parentNode.removeChild(empty);

        var tr = document.createElement('tr');
        tr.className = 'ps-item-row';
        tr.innerHTML =
            '<td class="col-del text-center actions-cell">' +
            '<button type="button" class="btn-sm btn-danger ps-remove-item" title="Remove"><i class="fa-solid fa-trash"></i></button>' +
            '<input type="hidden" name="dispatch_item_id[]" value="' + diId + '">' +
            '<input type="hidden" name="product_id[]" value="' + pid + '">' +
            '<input type="hidden" name="variant_id[]" value="' + vid + '">' +
            '<input type="hidden" name="product_name[]" value="' + name.replace(/"/g, '&quot;') + '">' +
            '<input type="hidden" name="item_packing_type_id[]" value="' + typeId + '">' +
            '<input type="hidden" name="carton_no[]" value="' + carton.replace(/"/g, '&quot;') + '">' +
            '<input type="hidden" name="qty[]" value="' + qty.toFixed(2) + '">' +
            '<input type="hidden" name="weight[]" value="' + weight.toFixed(3) + '">' +
            '<input type="hidden" name="unit[]" value="' + unit.replace(/"/g, '&quot;') + '">' +
            '</td>' +
            '<td class="col-sr ps-sr"></td>' +
            '<td class="col-type">' +
                (typeName !== '-'
                    ? '<span class="ps-type-badge"></span>'
                    : '<span class="ps-type-empty">-</span>') +
            '</td>' +
            '<td class="col-carton"></td>' +
            '<td class="col-item"></td>' +
            '<td class="col-qty text-right"></td>' +
            '<td class="col-kgs text-right"></td>';
        var badge = tr.querySelector('.ps-type-badge');
        if (badge) badge.textContent = typeName;
        tr.children[3].textContent = carton || '-';
        tr.children[4].textContent = name;
        tr.children[5].textContent = qty.toFixed(2);
        tr.children[6].textContent = weight.toFixed(2);
        tbody.appendChild(tr);

        if (headerType && !(parseInt(headerType.value, 10) > 0)) {
            headerType.value = String(typeId);
        }

        renumber();
        refreshRemainingDisplay();
        calcTotals();

        // Clear all add-row fields after successful Add
        function clearSelect(el) {
            if (!el) return;
            if (window.jQuery && jQuery.fn && jQuery.fn.select2 && jQuery(el).data('select2')) {
                jQuery(el).val(null).trigger('change');
            } else {
                el.value = '';
            }
        }
        clearSelect(typeSel);
        clearSelect(productSel);
        if (cartonInp) cartonInp.value = '';
        if (qtyInp) qtyInp.value = '';
        if (weightInp) weightInp.value = '';
        if (typeSel && typeof typeSel.focus === 'function') {
            try { typeSel.focus(); } catch (err) { /* ignore */ }
        }
    }

    if (addBtn) addBtn.addEventListener('click', addItem);

    form.addEventListener('click', function (e) {
        var btn = e.target.closest('.ps-remove-item');
        if (!btn) return;
        e.preventDefault();
        var tr = btn.closest('tr.ps-item-row');
        if (tr) tr.parentNode.removeChild(tr);
        ensureEmptyRow();
        renumber();
        refreshRemainingDisplay();
        calcTotals();
    });

    form.addEventListener('submit', function (e) {
        var rows = tbody.querySelectorAll('tr.ps-item-row');
        if (rows.length === 0) {
            e.preventDefault();
            toastError('Add at least one packing slip item.');
            return;
        }
        var need = {};
        for (var i = 0; i < rows.length; i++) {
            var tr = rows[i];
            var typeEl = tr.querySelector('input[name="item_packing_type_id[]"]');
            var cartonEl = tr.querySelector('input[name="carton_no[]"]');
            if (!typeEl || !(parseInt(typeEl.value, 10) > 0)) {
                e.preventDefault();
                toastError('Please select Packing Type from above and Add items.');
                return;
            }
            if (!cartonEl || !(cartonEl.value || '').trim()) {
                e.preventDefault();
                toastError('Please enter Cartoon No from above and Add items.');
                return;
            }
            var hid = tr.querySelector('input[name="dispatch_item_id[]"]');
            var q = tr.querySelector('input[name="qty[]"]');
            var di = hid ? (parseInt(hid.value, 10) || 0) : 0;
            var qty = q ? (parseFloat(q.value) || 0) : 0;
            if (di > 0) need[di] = (need[di] || 0) + qty;
        }
        for (var diKey in need) {
            if (!Object.prototype.hasOwnProperty.call(need, diKey)) continue;
            var line = lineByDispatchItem(parseInt(diKey, 10));
            var rem = line ? (parseFloat(line.getAttribute('data-remaining')) || 0) : 0;
            if (need[diKey] - rem > 0.0005) {
                e.preventDefault();
                toastError('Quantity cannot be greater than remaining quantity (' + rem.toFixed(2) + ').');
                return;
            }
        }
    });

    renumber();
    refreshRemainingDisplay();
    calcTotals();

    var alertEl = document.getElementById('packingFormAlert');
    if (alertEl && typeof alertEl.scrollIntoView === 'function') {
        setTimeout(function () {
            alertEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }, 60);
    }
})();
