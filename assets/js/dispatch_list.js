(function () {
    if (!(window.jQuery && jQuery.fn.DataTable && document.getElementById('dispatchTable'))) return;

    var filterState = { record_status: 'active', q: '' };
    var dtInit = (window.CrmDt && CrmDt.init) ? CrmDt.init.bind(CrmDt) : function (s, o) { return jQuery(s).DataTable(o); };
    var table = dtInit('#dispatchTable', {
        processing: true,
        serverSide: true,
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        ajax: (window.CrmDt && CrmDt.serverAjax)
            ? CrmDt.serverAjax(window.DISPATCH_AJAX_URL, function () { return filterState; })
            : {
                url: window.DISPATCH_AJAX_URL,
                type: 'POST',
                data: function (d) { Object.assign(d, filterState); },
                dataSrc: 'data'
            },
        columnDefs: [
            { orderable: false, targets: [0, 7, 8] },
            { className: 'text-center', targets: [0] }
        ],
        order: [[1, 'desc']]
    });

    function readFilters() {
        filterState.q = (jQuery('#flt_q').val() || '').trim();
        if (jQuery('#flt_record_status').length) {
            filterState.record_status = (jQuery('#flt_record_status').val() || 'active');
        }
    }

    jQuery('#dispatchFilterForm').on('submit', function (e) {
        e.preventDefault();
        readFilters();
        table.ajax.reload();
    });
    jQuery('#dispatchFilterReset').on('click', function () {
        if (window.CrmListFilter) CrmListFilter.resetFormFields('#dispatchFilterForm');
        readFilters();
        table.ajax.reload();
    });

    function closeMenus() {
        jQuery('#dispatchTable .crm-action-menu').removeClass('is-open')
            .find('.crm-action-dropdown').attr('hidden', 'hidden');
        jQuery('#dispatchTable .crm-action-dots').attr('aria-expanded', 'false');
    }

    function toastError(msg) {
        if (window.toastr) {
            toastr.error(msg);
        } else {
            window.alert(msg);
        }
    }

    function selectedChecks() {
        return Array.prototype.slice.call(document.querySelectorAll('#dispatchTable .dsp-row-check:checked'));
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

    jQuery(document).on('change', '#dispatchCheckAll', function () {
        var on = !!this.checked;
        jQuery('#dispatchTable .dsp-row-check').prop('checked', on);
    });

    jQuery(document).on('change', '#dispatchTable .dsp-row-check', function () {
        var all = jQuery('#dispatchTable .dsp-row-check');
        var checked = all.filter(':checked');
        var master = document.getElementById('dispatchCheckAll');
        if (master) {
            master.checked = all.length > 0 && checked.length === all.length;
            master.indeterminate = checked.length > 0 && checked.length < all.length;
        }
    });

    /* TEMP: Packing Slip disabled
    jQuery('#btnCreatePackingSlip').on('click', function (e) {
        e.preventDefault();
        var checks = selectedChecks();
        if (checks.length === 0) {
            toastError('Please select at least one dispatch.');
            return;
        }

        var soIds = {};
        var ids = [];
        checks.forEach(function (el) {
            var id = parseInt(el.value, 10) || 0;
            if (id > 0) ids.push(id);
            soIds[String(el.getAttribute('data-so-id') || '0')] = true;
        });
        if (ids.length === 0) {
            toastError('Please select at least one dispatch.');
            return;
        }

        var uniqueSo = Object.keys(soIds);

        // Same sales order + multiple dispatches → packing slip nathi
        if (ids.length > 1 && uniqueSo.length === 1) {
            toastError('Please select only one dispatch.');
            return;
        }

        // Single dispatch → create form
        if (ids.length === 1) {
            var base = window.PACKING_SLIP_CREATE_URL || '';
            if (!base) {
                toastError('Packing Slip create URL missing.');
                return;
            }
            window.location.href = base + (base.indexOf('?') >= 0 ? '&' : '?') + 'dispatch_id=' + ids[0];
            return;
        }

        // Different sales orders + multiple dispatches → multiple packing slips
        var batch = window.PACKING_SLIP_BATCH_URL || '';
        if (!batch) {
            toastError('Packing Slip batch URL missing.');
            return;
        }
        var form = document.createElement('form');
        form.method = 'POST';
        form.action = batch;
        ids.forEach(function (id) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'dispatch_ids[]';
            input.value = String(id);
            form.appendChild(input);
        });
        document.body.appendChild(form);
        form.submit();
    });
    */

    if (window.DISPATCH_TOAST_ERROR && window.toastr) {
        toastr.error(window.DISPATCH_TOAST_ERROR);
    }
    if (window.DISPATCH_TOAST_SUCCESS && window.toastr) {
        toastr.success(window.DISPATCH_TOAST_SUCCESS);
    }

    jQuery(document).on('click', '#dispatchTable .crm-action-dots', function (e) {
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
        if (e.target.closest && e.target.closest('#dispatchTable .crm-action-menu')) return;
        closeMenus();
    });

    jQuery(document).on('click', '#dispatchTable .btn-delete[data-ajax="1"]', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var href = this.getAttribute('href');
        var name = this.getAttribute('data-name') || 'this dispatch';
        var go = function () { ajaxAction(href, 'Dispatch deleted.'); };
        if (window.ConfirmDelete && typeof window.ConfirmDelete.ask === 'function') {
            window.ConfirmDelete.ask('Delete "' + name + '"? This will soft-delete it. You can restore later from Inactive.', go, {
                title: 'Delete Dispatch',
                yesLabel: 'Yes, delete it!'
            });
        } else if (window.confirm('Delete "' + name + '"?')) {
            go();
        }
        closeMenus();
    });

    jQuery(document).on('click', '#dispatchTable .btn-restore[data-ajax="1"]', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var href = this.getAttribute('href');
        var name = this.getAttribute('data-name') || 'this dispatch';
        var go = function () { ajaxAction(href, 'Dispatch restored.'); };
        if (window.ConfirmDelete && typeof window.ConfirmDelete.ask === 'function') {
            window.ConfirmDelete.ask('Restore "' + name + '" back to active?', go, {
                title: 'Restore Dispatch',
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
