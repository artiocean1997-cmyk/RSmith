(function () {
    var subs = window.STOCK_ADD_SUBS || [];
    var products = window.STOCK_ADD_PRODUCTS || [];
    var pre = window.STOCK_ADD_PRE || {};
    var catSel = document.getElementById('product_category_id');
    var subSel = document.getElementById('product_subcategory_id');
    var prodSel = document.getElementById('product_pick');
    var pidInp = document.getElementById('stock_product_id');
    var vidInp = document.getElementById('stock_variant_id');
    if (!catSel || !subSel || !prodSel) return;

    function rebind($el) {
        if (window.jQuery && window.CrmSelect2 && typeof window.CrmSelect2.rebind === 'function') {
            window.CrmSelect2.rebind(window.jQuery($el));
        }
    }

    function fillSubs(catId, selected) {
        catId = String(catId || '');
        subSel.innerHTML = '<option value="">Select Sub Category</option>';
        if (catId !== '') {
            (subs || []).forEach(function (s) {
                if (String(s.product_category_id) !== catId) return;
                var opt = document.createElement('option');
                opt.value = String(s.id);
                opt.textContent = s.name || ('#' + s.id);
                if (selected && String(selected) === String(s.id)) opt.selected = true;
                subSel.appendChild(opt);
            });
        }
        rebind(subSel);
    }

    function fillProducts(catId, subId, selectedValue) {
        catId = String(catId || '');
        subId = String(subId || '');
        prodSel.innerHTML = '<option value="">Select Product</option>';
        // Product list only after both category + sub-category are chosen
        if (catId !== '' && subId !== '') {
            (products || []).forEach(function (p) {
                if (String(p.product_category_id) !== catId) return;
                if (String(p.product_subcategory_id) !== subId) return;
                var opt = document.createElement('option');
                opt.value = String(p.value);
                opt.textContent = p.name || '';
                opt.setAttribute('data-pid', String(p.id || 0));
                opt.setAttribute('data-vid', String(p.variant_id || 0));
                if (selectedValue && String(selectedValue) === String(p.value)) opt.selected = true;
                prodSel.appendChild(opt);
            });
        }
        rebind(prodSel);
        syncHidden();
    }

    function syncHidden() {
        var opt = prodSel.options[prodSel.selectedIndex];
        var pid = opt ? parseInt(opt.getAttribute('data-pid') || '0', 10) : 0;
        var vid = opt ? parseInt(opt.getAttribute('data-vid') || '0', 10) : 0;
        if (!pid && prodSel.value) {
            var parts = String(prodSel.value).split(':');
            pid = parseInt(parts[0], 10) || 0;
            vid = parseInt(parts[1] || '0', 10) || 0;
        }
        if (pidInp) pidInp.value = String(pid || 0);
        if (vidInp) vidInp.value = String(vid || 0);
    }

    function onCatChange() {
        fillSubs(catSel.value, '');
        fillProducts(catSel.value, '', '');
    }

    function onSubChange() {
        fillProducts(catSel.value, subSel.value, '');
    }

    if (window.jQuery) {
        var $ = window.jQuery;
        $(catSel).on('change select2:select select2:clear', onCatChange);
        $(subSel).on('change select2:select select2:clear', onSubChange);
        $(prodSel).on('change select2:select select2:clear', syncHidden);
    } else {
        catSel.addEventListener('change', onCatChange);
        subSel.addEventListener('change', onSubChange);
        prodSel.addEventListener('change', syncHidden);
    }

    // Init after Select2 binds on page
    function initCascade() {
        if (pre.cat) {
            catSel.value = String(pre.cat);
            rebind(catSel);
        }
        fillSubs(catSel.value, pre.sub || '');
        if (pre.sub) {
            subSel.value = String(pre.sub);
            rebind(subSel);
        }
        fillProducts(catSel.value, subSel.value, pre.value || '');
        syncHidden();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            setTimeout(initCascade, 50);
        });
    } else {
        setTimeout(initCascade, 50);
    }
})();
