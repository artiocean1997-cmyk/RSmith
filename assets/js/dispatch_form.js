(function () {
    var form = document.getElementById('dispatchForm');
    if (!form) return;

    var whSel = document.getElementById('dispatch_warehouse_id');
    var soSel = document.getElementById('dispatch_so_id');
    var soHidden = form.querySelector('input[name="sales_order_id"]');
    var tbody = document.getElementById('dispatchItemsBody');

    function soIdValue() {
        if (soHidden && soHidden.value) return parseInt(soHidden.value, 10) || 0;
        if (soSel && !soSel.disabled) return parseInt(soSel.value, 10) || 0;
        return 0;
    }

    function reloadWithWarehouse() {
        var soId = soIdValue();
        var whId = whSel ? (parseInt(whSel.value, 10) || 0) : 0;
        if (soId <= 0) return;
        var url = new URL(window.location.href);
        url.searchParams.set('sales_order_id', String(soId));
        if (whId > 0) {
            url.searchParams.set('warehouse_id', String(whId));
        } else {
            url.searchParams.delete('warehouse_id');
        }
        window.location.href = url.toString();
    }

    function syncEmptyState() {
        if (!tbody) return;
        var rows = tbody.querySelectorAll('tr.dispatch-item-row');
        var empty = document.getElementById('dispatchItemsEmpty');
        var submitBtn = form.querySelector('button[type="submit"]');
        if (rows.length === 0) {
            if (!empty) {
                tbody.innerHTML =
                    '<tr class="dispatch-empty-row" id="dispatchItemsEmpty">' +
                    '<td colspan="7" class="quo-empty-row">All products removed from this dispatch. Add Stock for remaining items, or go back and Create Dispatch again later.</td></tr>';
            }
            if (submitBtn) submitBtn.disabled = true;
        } else if (submitBtn) {
            submitBtn.disabled = false;
        }
    }

    if (whSel) {
        whSel.addEventListener('change', reloadWithWarehouse);
    }

    if (soSel && !soSel.disabled) {
        soSel.addEventListener('change', function () {
            var soId = parseInt(soSel.value, 10) || 0;
            if (soId <= 0) return;
            var whId = whSel ? (parseInt(whSel.value, 10) || 0) : 0;
            var url = 'add.php?sales_order_id=' + soId;
            if (whId > 0) url += '&warehouse_id=' + whId;
            window.location.href = url;
        });
    }

    // Remove product from this dispatch only (not from sales order)
    form.addEventListener('click', function (e) {
        var btn = e.target.closest('.dispatch-remove-item');
        if (!btn) return;
        e.preventDefault();
        var tr = btn.closest('tr.dispatch-item-row');
        if (!tr) return;
        tr.parentNode.removeChild(tr);
        syncEmptyState();
    });

    syncEmptyState();

    var alertEl = document.getElementById('dispatchFormAlert');
    if (alertEl && typeof alertEl.scrollIntoView === 'function') {
        setTimeout(function () {
            alertEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }, 60);
    }
})();
