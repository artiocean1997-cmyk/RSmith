(function () {
    if (!(window.jQuery && jQuery.fn.DataTable && document.getElementById('shareStockTable'))) {
        return;
    }
    var filterState = { record_status: 'active', q: '', warehouse_id: 0 };
    var dtInit = (window.CrmDt && CrmDt.init) ? CrmDt.init.bind(CrmDt) : function(s,o){ return jQuery(s).DataTable(o); };
    var table = dtInit('#shareStockTable', {
        processing: true,
        serverSide: true,
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        order: [[1, 'desc']],
        ajax: {
            url: window.SHARE_STOCK_AJAX_URL,
            type: 'POST',
            data: function (d) {
                d.record_status = filterState.record_status || 'active';
                d.q = filterState.q || '';
                d.warehouse_id = filterState.warehouse_id || 0;
            },
            dataSrc: 'data'
        },
        columnDefs: [{ orderable: false, targets: [0, 6, 7] }],
        language: { search: '', searchPlaceholder: 'Search...', emptyTable: 'No share records yet', zeroRecords: 'No matches' }
    });
    function readFilters() {
        filterState.q = (jQuery('#flt_q').val() || '').trim();
        filterState.warehouse_id = parseInt(jQuery('#flt_warehouse_id').val(), 10) || 0;
        filterState.record_status = (jQuery('#flt_record_status').val() || 'active');
    }
    jQuery('#shareStockFilterForm').on('submit', function (e) {
        e.preventDefault();
        readFilters();
        table.ajax.reload();
    });
    jQuery('#shareStockFilterReset').on('click', function () {
        if (window.CrmListFilter) CrmListFilter.resetFormFields('#shareStockFilterForm');
        readFilters();
        table.ajax.reload();
    });
    function ajaxAction(url, msg) {
        fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + 'ajax=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (window.toastr) toastr[d.ok ? 'success' : 'error'](d.message || msg); table.ajax.reload(null, false); });
    }
    jQuery(document).on('click', '#shareStockTable .btn-delete[data-ajax="1"]', function (e) {
        e.preventDefault();
        ajaxAction(this.getAttribute('href'), 'Deleted.');
    });
    jQuery(document).on('click', '#shareStockTable .btn-restore[data-ajax="1"]', function (e) {
        e.preventDefault();
        ajaxAction(this.getAttribute('href'), 'Restored.');
    });
    jQuery(document).on('click', '#shareStockTable .crm-action-dots', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var menu = this.parentNode;
        jQuery('#shareStockTable .crm-action-menu').removeClass('is-open').find('.crm-action-dropdown').attr('hidden', 'hidden');
        menu.classList.add('is-open');
        menu.querySelector('.crm-action-dropdown').removeAttribute('hidden');
    });
})();