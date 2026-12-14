(function () {
    if (!(window.jQuery && jQuery.fn.DataTable && document.getElementById('priceListTable'))) {
        return;
    }
    var filterState = { record_status: 'active', q: '' };
    var initFn = (window.CrmDt && typeof window.CrmDt.init === 'function')
        ? window.CrmDt.init.bind(window.CrmDt)
        : function (sel, opts) { return jQuery(sel).DataTable(opts); };

    var table = initFn('#priceListTable', {
        processing: true,
        serverSide: true,
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        order: [[1, 'desc']],
        ajax: (window.CrmDt && CrmDt.serverAjax)
            ? CrmDt.serverAjax(window.PRICE_LIST_AJAX_URL, function () { return filterState; })
            : {
                url: window.PRICE_LIST_AJAX_URL,
                type: 'POST',
                data: function (d) {
                    d.record_status = filterState.record_status || 'active';
                    d.q = filterState.q || '';
                },
                dataSrc: 'data'
            },
        columnDefs: [
            { orderable: false, searchable: false, targets: [0, 4, 5] },
            { className: 'text-center', targets: [0, 3, 4, 5] }
        ],
        language: {
            searchPlaceholder: 'Search price lists...',
            emptyTable: 'No price lists yet',
            zeroRecords: 'No matching price lists'
        }
    });

    function readFilters() {
        filterState.q = (jQuery('#flt_q').val() || '').trim();
        filterState.record_status = (jQuery('#flt_record_status').val() || 'active');
    }
    jQuery('#priceListFilterForm').on('submit', function (e) {
        e.preventDefault();
        readFilters();
        table.ajax.reload();
    });
    jQuery('#priceListFilterReset').on('click', function () {
        if (window.CrmListFilter) CrmListFilter.resetFormFields('#priceListFilterForm');
        readFilters();
        table.ajax.reload();
    });

    function ajaxAction(url, msg) {
        fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + 'ajax=1', {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (window.toastr) toastr[d.ok ? 'success' : 'error'](d.message || msg);
                table.ajax.reload(null, false);
            });
    }

    jQuery(document).on('click', '#priceListTable .btn-delete[data-ajax="1"]', function (e) {
        e.preventDefault();
        ajaxAction(this.getAttribute('href'), 'Deleted.');
    });
    jQuery(document).on('click', '#priceListTable .btn-restore[data-ajax="1"]', function (e) {
        e.preventDefault();
        ajaxAction(this.getAttribute('href'), 'Restored.');
    });
    jQuery(document).on('click', '#priceListTable .crm-action-dots', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var menu = this.parentNode;
        jQuery('#priceListTable .crm-action-menu').removeClass('is-open')
            .find('.crm-action-dropdown').attr('hidden', 'hidden');
        menu.classList.add('is-open');
        var dd = menu.querySelector('.crm-action-dropdown');
        if (dd) dd.removeAttribute('hidden');
    });
    jQuery(document).on('click', function () {
        jQuery('#priceListTable .crm-action-menu').removeClass('is-open')
            .find('.crm-action-dropdown').attr('hidden', 'hidden');
    });
})();
