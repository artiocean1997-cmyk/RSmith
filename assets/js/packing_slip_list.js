(function () {
    if (!(window.jQuery && jQuery.fn.DataTable && document.getElementById('packingSlipTable'))) return;

    var filterState = { record_status: 'active', q: '' };
    var dtInit = (window.CrmDt && CrmDt.init) ? CrmDt.init.bind(CrmDt) : function (s, o) { return jQuery(s).DataTable(o); };
    var table = dtInit('#packingSlipTable', {
        processing: true,
        serverSide: true,
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        order: [[1, 'desc']],
        ajax: (window.CrmDt && CrmDt.serverAjax)
            ? CrmDt.serverAjax(window.PACKING_SLIP_AJAX_URL, function () { return filterState; })
            : {
                url: window.PACKING_SLIP_AJAX_URL,
                type: 'POST',
                data: function (d) { Object.assign(d, filterState); },
                dataSrc: 'data'
            },
        columnDefs: [{ orderable: false, targets: [0, 7, 8] }]
    });

    function readFilters() {
        filterState.q = (jQuery('#flt_q').val() || '').trim();
        if (jQuery('#flt_record_status').length) {
            filterState.record_status = (jQuery('#flt_record_status').val() || 'active');
        }
    }

    jQuery('#psFilterForm').on('submit', function (e) {
        e.preventDefault();
        readFilters();
        table.ajax.reload();
    });
    jQuery('#psFilterReset').on('click', function () {
        if (window.CrmListFilter) CrmListFilter.resetFormFields('#psFilterForm');
        readFilters();
        table.ajax.reload();
    });

    function closeMenus() {
        jQuery('#packingSlipTable .crm-action-menu').removeClass('is-open')
            .find('.crm-action-dropdown').attr('hidden', 'hidden');
        jQuery('#packingSlipTable .crm-action-dots').attr('aria-expanded', 'false');
    }

    function ajaxAction(url, okMsg) {
        if (!url) return;
        fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + 'ajax=1', {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (window.toastr) {
                    toastr[d && d.ok ? 'success' : 'error']((d && d.message) || okMsg || 'Done.');
                }
                table.ajax.reload(null, false);
            })
            .catch(function () {
                if (window.toastr) toastr.error('Action failed.');
            });
    }

    jQuery(document).on('click', '#packingSlipTable .crm-action-dots', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var menu = this.closest('.crm-action-menu') || this.parentNode;
        var wasOpen = menu && menu.classList.contains('is-open');
        closeMenus();
        if (!menu || wasOpen) return;
        menu.classList.add('is-open');
        this.setAttribute('aria-expanded', 'true');
        var dd = menu.querySelector('.crm-action-dropdown');
        if (dd) dd.removeAttribute('hidden');
    });

    jQuery(document).on('click', function (e) {
        if (e.target.closest && e.target.closest('#packingSlipTable .crm-action-menu')) return;
        closeMenus();
    });

    jQuery(document).on('click', '#packingSlipTable .btn-delete[data-ajax="1"]', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var href = this.getAttribute('href');
        var name = this.getAttribute('data-name') || 'this packing slip';
        var go = function () { ajaxAction(href, 'Packing slip deleted.'); };
        if (window.ConfirmDelete && typeof window.ConfirmDelete.ask === 'function') {
            window.ConfirmDelete.ask('Delete "' + name + '"? This will soft-delete it. You can restore later from Inactive.', go, {
                title: 'Delete Packing Slip',
                yesLabel: 'Yes, delete it!'
            });
        } else if (window.confirm('Delete "' + name + '"?')) {
            go();
        }
        closeMenus();
    });

    jQuery(document).on('click', '#packingSlipTable .btn-restore[data-ajax="1"]', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var href = this.getAttribute('href');
        var name = this.getAttribute('data-name') || 'this packing slip';
        var go = function () { ajaxAction(href, 'Packing slip restored.'); };
        if (window.ConfirmDelete && typeof window.ConfirmDelete.ask === 'function') {
            window.ConfirmDelete.ask('Restore "' + name + '" back to active?', go, {
                title: 'Restore Packing Slip',
                yesHtml: '<i class="fa-solid fa-rotate-left"></i> Yes, Restore',
                iconClass: 'fa-solid fa-rotate-left',
                tone: 'brand'
            });
        } else if (window.confirm('Restore "' + name + '"?')) {
            go();
        }
        closeMenus();
    });
})();
