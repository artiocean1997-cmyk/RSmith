(function () {
    if (!(window.jQuery && jQuery.fn.DataTable && document.getElementById('attTable'))) {
        return;
    }
    var filterState = { record_status: 'active', q: '', date_from: '', date_to: '', user_id: '' };
    var dtInit = (window.CrmDt && CrmDt.init) ? CrmDt.init.bind(CrmDt) : function(s,o){ return jQuery(s).DataTable(o); };
    var table = dtInit('#attTable', {
        processing: true,
        serverSide: true,
        pageLength: 25,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        order: [[1, 'desc']],
        ajax: {
            url: window.ATT_AJAX_URL,
            type: 'POST',
            data: function (d) {
                d.record_status = filterState.record_status || 'active';
                d.q = filterState.q || '';
                d.date_from = filterState.date_from || '';
                d.date_to = filterState.date_to || '';
                d.user_id = filterState.user_id || '';
            },
            dataSrc: 'data'
        },
        columnDefs: [{ orderable: false, targets: [0, 7, 8] }],
        language: { search: '', searchPlaceholder: 'Search...', emptyTable: 'No attendance yet', zeroRecords: 'No matches' }
    });
    function readFilters() {
        filterState.q = (jQuery('#flt_q').val() || '').trim();
        filterState.date_from = (jQuery('#flt_date_from').val() || '').trim();
        filterState.date_to = (jQuery('#flt_date_to').val() || '').trim();
        filterState.user_id = (jQuery('#flt_user_id').val() || '').toString();
        filterState.record_status = (jQuery('#flt_record_status').val() || 'active');
    }
    readFilters();
    jQuery('#attFilterForm').on('submit', function (e) {
        e.preventDefault();
        readFilters();
        table.ajax.reload();
    });
    jQuery('#attFilterReset').on('click', function () {
        if (window.CrmListFilter) CrmListFilter.resetFormFields('#attFilterForm');
        readFilters();
        table.ajax.reload();
    });
    function ajaxAction(url, msg) {
        fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + 'ajax=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (window.toastr) toastr[d.ok ? 'success' : 'error'](d.message || msg); table.ajax.reload(null, false); });
    }
    jQuery(document).on('click', '#attTable .btn-delete[data-ajax="1"]', function (e) {
        e.preventDefault();
        ajaxAction(this.getAttribute('href'), 'Deleted.');
    });
    jQuery(document).on('click', '#attTable .btn-restore[data-ajax="1"]', function (e) {
        e.preventDefault();
        ajaxAction(this.getAttribute('href'), 'Restored.');
    });
    jQuery(document).on('click', '#attTable .crm-action-dots', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var menu = this.parentNode;
        jQuery('#attTable .crm-action-menu').removeClass('is-open').find('.crm-action-dropdown').attr('hidden', 'hidden');
        menu.classList.add('is-open');
        menu.querySelector('.crm-action-dropdown').removeAttribute('hidden');
    });
})();