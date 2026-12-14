(function () {
    if (!(window.jQuery && jQuery.fn.DataTable && document.getElementById('inwTable'))) return;
    var filterState = { record_status: 'active', q: '' };
    var dtInit = (window.CrmDt && CrmDt.init) ? CrmDt.init.bind(CrmDt) : function (s, o) { return jQuery(s).DataTable(o); };
    var table = dtInit('#inwTable', {
        processing: true,
        serverSide: true,
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        order: [[1, 'desc']],
        ajax: (window.CrmDt && CrmDt.serverAjax)
            ? CrmDt.serverAjax(window.INW_AJAX_URL, function () { return filterState; })
            : {
                url: window.INW_AJAX_URL,
                type: 'POST',
                data: function (d) { Object.assign(d, filterState); },
                dataSrc: 'data'
            },
        columnDefs: [{ orderable: false, targets: [0, 5, 6] }],
        language: { search: '', searchPlaceholder: 'Search...', emptyTable: 'No inwards yet', zeroRecords: 'No matches' }
    });

    function readFilters() {
        filterState.q = (jQuery('#flt_q').val() || '').trim();
        filterState.record_status = (jQuery('#flt_record_status').val() || 'active');
    }

    function closeMenus() {
        jQuery('#inwTable .crm-action-menu').removeClass('is-open')
            .find('.crm-action-dropdown').attr('hidden', 'hidden');
        jQuery('#inwTable .crm-action-dots').attr('aria-expanded', 'false');
    }

    jQuery('#inwFilterForm').on('submit', function (e) {
        e.preventDefault();
        readFilters();
        table.ajax.reload();
    });
    jQuery('#inwFilterReset').on('click', function () {
        if (window.CrmListFilter) CrmListFilter.resetFormFields('#inwFilterForm');
        readFilters();
        table.ajax.reload();
    });

    function ajaxAction(url, msg) {
        fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + 'ajax=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (window.toastr) toastr[d.ok ? 'success' : 'error'](d.message || msg);
                closeMenus();
                table.ajax.reload(null, false);
            });
    }

    jQuery(document).on('click', '#inwTable .btn-delete[data-ajax="1"]', function (e) {
        e.preventDefault();
        e.stopPropagation();
        closeMenus();
        ajaxAction(this.getAttribute('href'), 'Deleted.');
    });
    jQuery(document).on('click', '#inwTable .btn-restore[data-ajax="1"]', function (e) {
        e.preventDefault();
        e.stopPropagation();
        closeMenus();
        ajaxAction(this.getAttribute('href'), 'Restored.');
    });

    jQuery(document).on('click', '#inwTable .crm-action-dots', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var menu = this.closest ? this.closest('.crm-action-menu') : this.parentNode;
        var wasOpen = menu && menu.classList.contains('is-open');
        closeMenus();
        if (!menu || wasOpen) return;
        menu.classList.add('is-open');
        this.setAttribute('aria-expanded', 'true');
        var dd = menu.querySelector('.crm-action-dropdown');
        if (dd) dd.removeAttribute('hidden');
    });

    jQuery(document).on('click', function (e) {
        if (e.target.closest && e.target.closest('#inwTable .crm-action-menu')) return;
        closeMenus();
    });
})();
