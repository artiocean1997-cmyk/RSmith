(function () {
    if (!(window.jQuery && jQuery.fn.DataTable && document.getElementById('complainTable'))) {
        return;
    }
    var filterState = { record_status: 'active', q: '' };
    var dtInit = (window.CrmDt && CrmDt.init) ? CrmDt.init.bind(CrmDt) : function(s,o){ return jQuery(s).DataTable(o); };
    var table = dtInit('#complainTable', {
        processing: true,
        serverSide: true,
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        order: [[1, 'desc']],
        ajax: {
            url: window.COMPLAIN_AJAX_URL,
            type: 'POST',
            data: function (d) {
                d.record_status = filterState.record_status || 'active';
                d.q = filterState.q || '';
            },
            dataSrc: 'data'
        },
        columnDefs: [{ orderable: false, targets: [0, 8, 9] }],
        language: { search: '', searchPlaceholder: 'Search...', emptyTable: 'No complains yet', zeroRecords: 'No matches' }
    });
    function readFilters() {
        filterState.q = (jQuery('#flt_q').val() || '').trim();
        filterState.record_status = (jQuery('#flt_record_status').val() || 'active');
    }
    jQuery('#complainFilterForm').on('submit', function (e) {
        e.preventDefault();
        readFilters();
        table.ajax.reload();
    });
    jQuery('#complainFilterReset').on('click', function () {
        if (window.CrmListFilter) CrmListFilter.resetFormFields('#complainFilterForm');
        readFilters();
        table.ajax.reload();
    });
    function ajaxAction(url, msg) {
        fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + 'ajax=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (window.toastr) toastr[d.ok ? 'success' : 'error'](d.message || msg); table.ajax.reload(null, false); });
    }
    jQuery(document).on('click', '#complainTable .btn-delete[data-ajax="1"]', function (e) {
        e.preventDefault();
        ajaxAction(this.getAttribute('href'), 'Deleted.');
    });
    jQuery(document).on('click', '#complainTable .btn-restore[data-ajax="1"]', function (e) {
        e.preventDefault();
        ajaxAction(this.getAttribute('href'), 'Restored.');
    });
    jQuery(document).on('click', '#complainTable .crm-action-dots', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var menu = this.parentNode;
        jQuery('#complainTable .crm-action-menu').removeClass('is-open').find('.crm-action-dropdown').attr('hidden', 'hidden');
        menu.classList.add('is-open');
        menu.querySelector('.crm-action-dropdown').removeAttribute('hidden');
    });
})();