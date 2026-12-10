(function () {
    var tbody = document.querySelector('#stItemsTable tbody');
    var addBtn = document.getElementById('stAddRow');
    if (!tbody) return;
    if (addBtn) addBtn.addEventListener('click', function () {
        var tr = tbody.querySelector('.st-item-row');
        if (!tr) return;
        tbody.appendChild(tr.cloneNode(true));
        var last = tbody.lastElementChild;
        last.querySelectorAll('input').forEach(function (el) {
            if (el.name && el.name.indexOf('qty') >= 0) el.value = '1';
            else if (el.name && el.name.indexOf('variant_id') >= 0) el.value = '0';
            else el.value = '';
        });
        var sel = last.querySelector('select');
        if (sel) sel.selectedIndex = 0;
    });
    tbody.addEventListener('click', function (e) {
        if (e.target.closest('.btn-remove-st-row') && tbody.querySelectorAll('.st-item-row').length > 1) {
            e.target.closest('tr').remove();
        }
    });
    tbody.addEventListener('change', function (e) {
        var sel = e.target.closest('.js-st-product');
        if (!sel) return;
        var o = sel.options[sel.selectedIndex];
        var unit = sel.closest('tr').querySelector('.st-unit');
        if (o && unit) unit.value = o.getAttribute('data-unit') || '';
    });
})();