(function () {
    if (!(window.jQuery && jQuery.fn.DataTable && document.getElementById('productionTable'))) return;

    var filterState = { q: '' };
    var dtInit = (window.CrmDt && CrmDt.init) ? CrmDt.init.bind(CrmDt) : function (s, o) { return jQuery(s).DataTable(o); };
    var table = dtInit('#productionTable', {
        processing: true,
        serverSide: true,
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        ajax: (window.CrmDt && CrmDt.serverAjax)
            ? CrmDt.serverAjax(window.PRODUCTION_AJAX_URL, function () { return filterState; })
            : {
                url: window.PRODUCTION_AJAX_URL,
                type: 'POST',
                data: function (d) { Object.assign(d, filterState); },
                dataSrc: 'data'
            },
        columnDefs: [
            { orderable: false, targets: [6] }
        ],
        order: [[1, 'desc']]
    });

    function readFilters() {
        filterState.q = (jQuery('#flt_q').val() || '').trim();
    }

    jQuery('#productionFilterForm').on('submit', function (e) {
        e.preventDefault();
        readFilters();
        table.ajax.reload();
    });
    jQuery('#productionFilterReset').on('click', function () {
        if (window.CrmListFilter) CrmListFilter.resetFormFields('#productionFilterForm');
        readFilters();
        table.ajax.reload();
    });
})();
