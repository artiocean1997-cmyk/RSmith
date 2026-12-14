(function () {
    if (!(window.jQuery && jQuery.fn.DataTable && document.getElementById('poTable'))) return;
    var filterState = { record_status: 'active', q: '', po_status: '' };
    var dtInit = (window.CrmDt && CrmDt.init) ? CrmDt.init.bind(CrmDt) : function (s, o) { return jQuery(s).DataTable(o); };
    var table = dtInit('#poTable', {
        processing: true,
        serverSide: true,
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        order: [[1, 'desc']],
        ajax: (window.CrmDt && CrmDt.serverAjax)
            ? CrmDt.serverAjax(window.PO_AJAX_URL, function () { return filterState; })
            : {
                url: window.PO_AJAX_URL,
                type: 'POST',
                data: function (d) { Object.assign(d, filterState); },
                dataSrc: 'data'
            },
        columnDefs: [{ orderable: false, targets: [0, 7, 8] }],
        language: { search: '', searchPlaceholder: 'Search...', emptyTable: 'No purchase orders yet', zeroRecords: 'No matches' }
    });

    function readFilters() {
        filterState.q = (jQuery('#flt_q').val() || '').trim();
        filterState.record_status = (jQuery('#flt_record_status').val() || 'active');
        filterState.po_status = (jQuery('#flt_po_status').val() || '');
    }

    jQuery('#poFilterForm').on('submit', function (e) {
        e.preventDefault();
        readFilters();
        table.ajax.reload();
    });
    jQuery('#poFilterReset').on('click', function () {
        if (window.CrmListFilter) CrmListFilter.resetFormFields('#poFilterForm');
        readFilters();
        table.ajax.reload();
    });

    function closeMenus() {
        jQuery('#poTable .crm-action-menu').removeClass('is-open').find('.crm-action-dropdown').attr('hidden', 'hidden');
        jQuery('#poTable .crm-action-dots').attr('aria-expanded', 'false');
    }

    function ajaxAction(url, msg) {
        fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + 'ajax=1', {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (window.toastr) toastr[d.ok ? 'success' : 'error'](d.message || msg);
                table.ajax.reload(null, false);
            });
    }

    jQuery(document).on('click', '#poTable .btn-po-approve[data-ajax="1"]', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var href = this.getAttribute('href');
        var name = this.getAttribute('data-name') || 'this purchase order';
        closeMenus();
        var go = function () { ajaxAction(href, 'Purchase order approved.'); };
        if (window.CrmConfirm && typeof window.CrmConfirm.open === 'function') {
            window.CrmConfirm.open({
                title: 'Change to Approve',
                message: 'Approve ' + name + '? Create Inward will become available.',
                confirmText: 'Approve',
                onConfirm: go
            });
        } else if (window.confirm('Change ' + name + ' to Approve?')) {
            go();
        }
    });

    jQuery(document).on('click', '#poTable .btn-delete[data-ajax="1"]', function (e) {
        e.preventDefault();
        e.stopPropagation();
        closeMenus();
        ajaxAction(this.getAttribute('href'), 'Deleted.');
    });

    jQuery(document).on('click', '#poTable .btn-restore[data-ajax="1"]', function (e) {
        e.preventDefault();
        e.stopPropagation();
        closeMenus();
        ajaxAction(this.getAttribute('href'), 'Restored.');
    });

    jQuery(document).on('click', '#poTable .crm-action-dots', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var menu = this.parentNode;
        var wasOpen = menu.classList.contains('is-open');
        closeMenus();
        if (!wasOpen) {
            menu.classList.add('is-open');
            this.setAttribute('aria-expanded', 'true');
            var dd = menu.querySelector('.crm-action-dropdown');
            if (dd) dd.removeAttribute('hidden');
        }
    });

    jQuery(document).on('click', function () { closeMenus(); });
})();
