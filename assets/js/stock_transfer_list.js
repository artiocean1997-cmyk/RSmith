(function () {
    if (!(window.jQuery && jQuery.fn.DataTable && document.getElementById('stTable'))) return;
    var filterState = { record_status: 'active', q: '' };
    var dtInit = (window.CrmDt && CrmDt.init) ? CrmDt.init.bind(CrmDt) : function(s,o){ return jQuery(s).DataTable(o); };
    var table = dtInit('#stTable', {
        pageLength: 10, order: [[1, 'desc']],
        ajax: { url: window.ST_AJAX_URL, type: 'POST', data: function () { return filterState; }, dataSrc: 'data' },
        columnDefs: [{ orderable: false, targets: [0, 6, 7] }]
    });
    function readFilters() {
        filterState.q = (jQuery('#flt_q').val() || '').trim();
        filterState.record_status = (jQuery('#flt_record_status').val() || 'active');
    }
    jQuery('#stFilterForm').on('submit', function (e) {
        e.preventDefault();
        readFilters();
        table.ajax.reload();
    });
    jQuery('#stFilterReset').on('click', function () {
        if (window.CrmListFilter) CrmListFilter.resetFormFields('#stFilterForm');
        readFilters();
        table.ajax.reload();
    });
    function ajaxAction(url, msg) {
        fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + 'ajax=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (window.toastr) toastr[d.ok ? 'success' : 'error'](d.message || msg); table.ajax.reload(null, false); });
    }
    jQuery(document).on('click', '#stTable .btn-delete[data-ajax="1"]', function (e) { e.preventDefault(); ajaxAction(this.getAttribute('href'), 'Deleted.'); });
    jQuery(document).on('click', '#stTable .btn-restore[data-ajax="1"]', function (e) { e.preventDefault(); ajaxAction(this.getAttribute('href'), 'Restored.'); });
    jQuery(document).on('click', '#stTable .crm-action-dots', function (e) {
        e.preventDefault(); e.stopPropagation();
        var menu = this.parentNode;
        jQuery('#stTable .crm-action-menu').removeClass('is-open').find('.crm-action-dropdown').attr('hidden', 'hidden');
        menu.classList.add('is-open');
        menu.querySelector('.crm-action-dropdown').removeAttribute('hidden');
    });
})();