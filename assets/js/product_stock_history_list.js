(function () {
    if (!(window.jQuery && jQuery.fn.DataTable && document.getElementById('stockHistTable'))) {
        return;
    }
    var filterState = { warehouse_id: 0, ref_type: '', q: '', date_from: '', date_to: '' };
    function readFilters() {
        filterState.warehouse_id = parseInt(jQuery('#flt_warehouse_id').val(), 10) || 0;
        filterState.ref_type = (jQuery('#flt_ref_type').val() || '').trim();
        filterState.q = (jQuery('#flt_q').val() || '').trim();
        filterState.date_from = (jQuery('#flt_date_from').val() || '').trim();
        filterState.date_to = (jQuery('#flt_date_to').val() || '').trim();
    }
    readFilters();
    var dtInit = (window.CrmDt && CrmDt.init) ? CrmDt.init.bind(CrmDt) : function(s,o){ return jQuery(s).DataTable(o); };
    var table = dtInit('#stockHistTable', {
        processing: true,
        serverSide: true,
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        order: [[1, 'desc']],
        ajax: {
            url: window.STOCK_HIST_AJAX_URL,
            type: 'POST',
            data: function (d) {
                d.warehouse_id = filterState.warehouse_id || 0;
                d.ref_type = filterState.ref_type || '';
                d.q = filterState.q || '';
                d.date_from = filterState.date_from || '';
                d.date_to = filterState.date_to || '';
            },
            dataSrc: 'data'
        },
        columnDefs: [{ orderable: false, targets: [0] }],
        language: {
            search: '',
            searchPlaceholder: 'Search...',
            lengthMenu: '_MENU_ per page',
            emptyTable: 'No stock history',
            zeroRecords: 'No matches'
        }
    });
    jQuery('#stockHistFilterForm').on('submit', function (e) {
        e.preventDefault();
        readFilters();
        table.ajax.reload();
    });
    jQuery('#stockHistFilterReset').on('click', function () {
        if (window.CrmListFilter) CrmListFilter.resetFormFields('#stockHistFilterForm');
        readFilters();
        table.ajax.reload();
    });
})();