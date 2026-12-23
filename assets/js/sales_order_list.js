/**
 * Sales order list — DataTable + filters + three-dot actions
 */
(function () {
    if (!(window.jQuery && jQuery.fn.DataTable && document.getElementById('salesOrderTable'))) {
        return;
    }

    var filterState = {
        record_status: 'active',
        q: ''
    };
    var isProductionView = !!window.SO_PRODUCTION_VIEW;
    // Prod: Sr, No, Date, Inquiry, Sales Status, Items, Action
    // Full: Sr, No, Date, Inquiry, Sales Status, Customer, Items, Total, Action
    var actionCol = isProductionView ? 6 : 8;
    var itemsCol = isProductionView ? 5 : 6;
    var statusCol = 4;
    var exportHeaders = isProductionView
        ? ['Sr.', 'Sales Order No', 'Date', 'Inquiry', 'Sales Status', 'Items']
        : ['Sr.', 'Sales Order No', 'Date', 'Inquiry', 'Sales Status', 'Customer', 'Items', 'Total'];

    function readFilters() {
        filterState.record_status = (jQuery('#flt_record_status').val() || 'active').toString();
        filterState.q = (jQuery('#flt_q').val() || '').toString().trim();
    }

    var table = jQuery('#salesOrderTable').DataTable({
        processing: true,
        serverSide: true,
        autoWidth: true,
        scrollX: false,
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        order: [[1, 'desc']],
        ajax: {
            url: window.SALES_ORDER_AJAX_URL,
            type: 'POST',
            data: function (d) {
                d.record_status = filterState.record_status || 'active';
                d.q = filterState.q || '';
            },
            dataSrc: 'data'
        },
        columnDefs: [
            { orderable: false, searchable: false, targets: [0, actionCol] },
            { className: 'text-center', targets: [0, statusCol, itemsCol, actionCol] },
            { width: '42px', targets: 0 },
            { width: '78px', targets: actionCol }
        ],
        language: {
            search: '',
            searchPlaceholder: 'Search...',
            lengthMenu: '_MENU_ per page',
            info: 'Showing _START_–_END_ of _TOTAL_',
            zeroRecords: 'No matching sales orders found',
            emptyTable: 'No sales orders yet',
            paginate: {
                previous: '<i class="fa-solid fa-chevron-left"></i>',
                next: '<i class="fa-solid fa-chevron-right"></i>'
            }
        },
        dom: '<"crm-dt-toolbar"<"crm-dt-left"l><"crm-dt-right"f>>rt<"crm-dt-footer"<"crm-dt-info"i><"crm-dt-pager"p>>',
        drawCallback: function () {
            var api = this.api();
            var info = api.page.info();
            api.column(0, { page: 'current' }).nodes().each(function (cell, i) {
                cell.innerHTML = '<span class="crm-sr">' + (info.start + i + 1) + '</span>';
            });
            jQuery(api.table().container()).find('.dataTables_filter input')
                .attr('placeholder', 'Search sales orders...')
                .addClass('crm-dt-search');
        }
    });

    function setFilterVisible(show) {
        var card = document.getElementById('salesOrderFilterCard');
        var btn = document.getElementById('salesOrderFilterToggle');
        if (!card || !btn) return;
        if (show) {
            card.removeAttribute('hidden');
            btn.classList.add('is-active');
            btn.setAttribute('aria-expanded', 'true');
        } else {
            card.setAttribute('hidden', 'hidden');
            btn.classList.remove('is-active');
            btn.setAttribute('aria-expanded', 'false');
        }
    }

    jQuery('#salesOrderFilterToggle').on('click', function () {
        var card = document.getElementById('salesOrderFilterCard');
        setFilterVisible(card && card.hasAttribute('hidden'));
    });

    // Settings menu (gear)
    function closeSettingsMenu() {
        var wrap = document.getElementById('salesOrderSettingsMenu');
        if (!wrap) return;
        var menu = wrap.querySelector('.crm-tool-menu');
        var btn = document.getElementById('salesOrderSettingsBtn');
        if (menu) menu.setAttribute('hidden', 'hidden');
        if (btn) btn.setAttribute('aria-expanded', 'false');
        wrap.classList.remove('is-open');
    }
    function toggleSettingsMenu() {
        var wrap = document.getElementById('salesOrderSettingsMenu');
        if (!wrap) return;
        var menu = wrap.querySelector('.crm-tool-menu');
        var btn = document.getElementById('salesOrderSettingsBtn');
        if (!menu || !btn) return;
        if (!menu.hasAttribute('hidden')) {
            closeSettingsMenu();
        } else {
            menu.removeAttribute('hidden');
            btn.setAttribute('aria-expanded', 'true');
            wrap.classList.add('is-open');
        }
    }

    function cellPlainText(html) {
        var tmp = document.createElement('div');
        tmp.innerHTML = html == null ? '' : String(html);
        tmp.querySelectorAll('.crm-action-dropdown, [hidden]').forEach(function (el) { el.remove(); });
        return String(tmp.textContent || '').replace(/\s+/g, ' ').trim();
    }

    function exportSalesOrderExcel() {
        closeSettingsMenu();
        var headers = exportHeaders;
        var rows = [];
        table.rows({ search: 'applied' }).every(function (rowIdx) {
            var d = this.data() || [];
            var line = [];
            for (var c = 0; c < headers.length; c++) { line.push(cellPlainText(d[c])); }
            line[0] = String(rowIdx + 1);
            rows.push(line);
        });
        function csvEscape(v) {
            var s = String(v == null ? '' : v);
            if (/[",\n\r]/.test(s)) return '"' + s.replace(/"/g, '""') + '"';
            return s;
        }
        var lines = [headers.map(csvEscape).join(',')];
        rows.forEach(function (r) { lines.push(r.map(csvEscape).join(',')); });
        var blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
        var a = document.createElement('a');
        var dt = new Date();
        a.href = URL.createObjectURL(blob);
        a.download = 'quotation-export-' + dt.getFullYear() + String(dt.getMonth() + 1).padStart(2, '0') + String(dt.getDate()).padStart(2, '0') + '.csv';
        document.body.appendChild(a);
        a.click();
        setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 0);
        if (window.toastr) toastr.success('Excel export downloaded.');
    }

    function printSalesOrderList() {
        closeSettingsMenu();
        var headers = exportHeaders;
        var bodyRows = [];
        table.rows({ search: 'applied' }).every(function (rowIdx) {
            var d = this.data() || [];
            var tds = '';
            for (var c = 0; c < headers.length; c++) {
                var txt = c === 0 ? String(rowIdx + 1) : cellPlainText(d[c]);
                tds += '<td>' + jQuery('<div/>').text(txt).html() + '</td>';
            }
            bodyRows.push('<tr>' + tds + '</tr>');
        });
        var win = window.open('', '_blank');
        if (!win) {
            if (window.toastr) toastr.error('Please allow pop-ups to print.');
            return;
        }
        win.document.write(
            '<!DOCTYPE html><html><head><title>Sales order List</title>' +
            '<style>body{font-family:Calibri,Arial,sans-serif;padding:16px;color:#0f172a}' +
            'h1{font-size:18px;margin:0 0 12px}' +
            'table{width:100%;border-collapse:collapse;font-size:12px}' +
            'th,td{border:1px solid #cbd5e1;padding:6px 8px;text-align:left}' +
            'th{background:#f1f5f9}@media print{body{padding:0}}</style></head><body>' +
            '<h1>Sales order List</h1>' +
            '<table><thead><tr>' +
            headers.map(function (h) { return '<th>' + h + '</th>'; }).join('') +
            '</tr></thead><tbody>' + bodyRows.join('') + '</tbody></table>' +
            '</body></html>'
        );
        win.document.close();
        win.focus();
        setTimeout(function () { win.print(); }, 250);
    }

    jQuery('#salesOrderSettingsBtn').on('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        toggleSettingsMenu();
    });
    jQuery('#quotationExportExcel').on('click', function (e) {
        e.preventDefault();
        exportSalesOrderExcel();
    });
    jQuery('#quotationPrintBtn').on('click', function (e) {
        e.preventDefault();
        printSalesOrderList();
    });

    jQuery('#salesOrderFilterForm').on('submit', function (e) {
        e.preventDefault();
        readFilters();
        table.ajax.reload();
    });

    jQuery('#salesOrderFilterReset').on('click', function () {
        if (window.CrmListFilter) CrmListFilter.resetFormFields('#salesOrderFilterForm');
        readFilters();
        table.ajax.reload();
    });

    function toast(type, msg) {
        if (window.toastr) {
            toastr.options = { closeButton: true, progressBar: true, positionClass: 'toast-top-right', timeOut: 3500 };
            toastr[type](msg);
        } else if (window.Toast) {
            Toast[type](msg);
        }
    }

    function ajaxAction(url, fallbackMsg) {
        fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + 'ajax=1', {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data && data.ok) {
                    toast('success', data.message || fallbackMsg);
                    table.ajax.reload(null, false);
                } else {
                    toast('error', (data && data.message) ? data.message : 'Action failed.');
                }
            })
            .catch(function () { toast('error', 'Network error.'); });
    }

    jQuery(document).on('click', '#salesOrderTable .crm-action-dots', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var menu = this.parentNode;
        var open = menu.classList.contains('is-open');
        jQuery('#salesOrderTable .crm-action-menu').removeClass('is-open')
            .find('.crm-action-dropdown').attr('hidden', 'hidden');
        jQuery('#salesOrderTable .crm-action-dots').attr('aria-expanded', 'false');
        if (!open) {
            menu.classList.add('is-open');
            var dd = menu.querySelector('.crm-action-dropdown');
            if (dd) dd.removeAttribute('hidden');
            this.setAttribute('aria-expanded', 'true');
        }
    });

    jQuery(document).on('click', function (e) {
        var settingsWrap = document.getElementById('salesOrderSettingsMenu');
        if (settingsWrap && !settingsWrap.contains(e.target)) {
            closeSettingsMenu();
        }
        jQuery('#salesOrderTable .crm-action-menu').removeClass('is-open')
            .find('.crm-action-dropdown').attr('hidden', 'hidden');
        jQuery('#salesOrderTable .crm-action-dots').attr('aria-expanded', 'false');
    });

    jQuery(document).on('click', '#salesOrderTable .btn-delete[data-ajax="1"]', function (e) {
        e.preventDefault();
        var href = this.getAttribute('href');
        var name = this.getAttribute('data-name') || 'this quotation';
        var go = function () { ajaxAction(href, 'Sales order deleted.'); };
        if (window.CrmConfirm && typeof window.CrmConfirm.open === 'function') {
            window.CrmConfirm.open({
                title: 'Delete Sales Order',
                message: 'Delete ' + name + '?',
                confirmText: 'Delete',
                onConfirm: go
            });
        } else if (window.confirm('Delete ' + name + '?')) {
            go();
        }
    });

    jQuery(document).on('click', '#salesOrderTable .btn-restore[data-ajax="1"]', function (e) {
        e.preventDefault();
        var href = this.getAttribute('href');
        var name = this.getAttribute('data-name') || 'this quotation';
        var go = function () { ajaxAction(href, 'Sales order restored.'); };
        if (window.CrmConfirm && typeof window.CrmConfirm.open === 'function') {
            window.CrmConfirm.open({
                title: 'Restore Sales Order',
                message: 'Restore ' + name + '?',
                confirmText: 'Restore',
                onConfirm: go
            });
        } else if (window.confirm('Restore ' + name + '?')) {
            go();
        }
    });

    jQuery(document).on('click', '#salesOrderTable .btn-so-approve[data-ajax="1"]', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var href = this.getAttribute('href');
        var name = this.getAttribute('data-name') || 'this sales order';
        var go = function () { ajaxAction(href, 'Sales order approved.'); };
        if (window.CrmConfirm && typeof window.CrmConfirm.open === 'function') {
            window.CrmConfirm.open({
                title: 'Change to Approve',
                message: 'Approve ' + name + '? Create Production will become available.',
                confirmText: 'Approve',
                onConfirm: go
            });
        } else if (window.confirm('Approve ' + name + '?')) {
            go();
        }
    });
})();
