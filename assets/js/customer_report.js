(function () {
    'use strict';

    var form = document.getElementById('custReportFilterForm');
    if (!form || !window.jQuery) {
        return;
    }

    var $ = window.jQuery;
    var ajaxUrl = form.getAttribute('data-ajax-url') || '';
    var rangeInput = document.getElementById('flt_date_range');
    var fromHidden = document.getElementById('flt_date_from');
    var toHidden = document.getElementById('flt_date_to');
    var customerSel = document.getElementById('flt_customer_id');
    var companySel = document.getElementById('flt_company');
    var typeSel = document.getElementById('flt_customer_type_id');
    var titleEl = document.getElementById('custReportTitle');
    var dt = null;
    var lastRows = [];
    var rangePicker = null;
    var chartInst = null;
    var tableCard = document.getElementById('custReportTableCard');
    var chartCard = document.getElementById('custReportChartCard');
    var displaySel = document.getElementById('flt_display');
    var lastDateLabel = '';

    function pad2(n) {
        return (n < 10 ? '0' : '') + n;
    }

    function fmtDisp(d) {
        if (!(d instanceof Date) || isNaN(d.getTime())) {
            return '';
        }
        return pad2(d.getDate()) + '-' + pad2(d.getMonth() + 1) + '-' + d.getFullYear();
    }

    function fmtYmd(d) {
        if (!(d instanceof Date) || isNaN(d.getTime())) {
            return '';
        }
        return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate());
    }

    function parseYmd(s) {
        var m = String(s || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (!m) {
            return null;
        }
        return new Date(parseInt(m[1], 10), parseInt(m[2], 10) - 1, parseInt(m[3], 10));
    }

    function money(n) {
        var v = Number(n) || 0;
        return v.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function orderValueHtml(value, count) {
        var m = money(value);
        var c = parseInt(count, 10) || 0;
        if (c > 0) {
            return m + ' (' + c + ')';
        }
        return m;
    }

    function initRangePicker() {
        if (!rangeInput || typeof flatpickr === 'undefined') {
            return;
        }
        var defFrom = parseYmd(form.getAttribute('data-default-from') || '');
        var defTo = parseYmd(form.getAttribute('data-default-to') || '');
        var defaults = [];
        if (defFrom) {
            defaults.push(defFrom);
        }
        if (defTo) {
            defaults.push(defTo);
        }
        rangePicker = flatpickr(rangeInput, {
            mode: 'range',
            dateFormat: 'd-m-Y',
            defaultDate: defaults.length ? defaults : null,
            allowInput: false,
            disableMobile: true,
            appendTo: document.body,
            monthSelectorType: 'dropdown',
            onChange: function (selectedDates) {
                if (selectedDates.length === 2) {
                    fromHidden.value = fmtYmd(selectedDates[0]);
                    toHidden.value = fmtYmd(selectedDates[1]);
                    rangeInput.value = fmtDisp(selectedDates[0]) + ' to ' + fmtDisp(selectedDates[1]);
                } else if (selectedDates.length === 1) {
                    fromHidden.value = fmtYmd(selectedDates[0]);
                    toHidden.value = fmtYmd(selectedDates[0]);
                }
            },
            onClose: function (selectedDates) {
                if (selectedDates.length === 2) {
                    rangeInput.value = fmtDisp(selectedDates[0]) + ' to ' + fmtDisp(selectedDates[1]);
                }
            }
        });
    }

    function setSelectOptions(sel, items, emptyLabel, emptyValue) {
        if (!sel) {
            return;
        }
        var prev = sel.value;
        var html = '<option value="' + emptyValue + '">' + emptyLabel + '</option>';
        (items || []).forEach(function (it) {
            html += '<option value="' + String(it.id) + '">' + $('<div/>').text(it.label).html() + '</option>';
        });
        sel.innerHTML = html;
        if (prev && Array.prototype.some.call(sel.options, function (o) { return o.value === prev; })) {
            sel.value = prev;
        } else {
            sel.value = String(emptyValue);
        }
        var $j = $(sel);
        if ($j.data('select2')) {
            $j.trigger('change.select2');
        }
    }

    function reloadCustomers() {
        if (!ajaxUrl || !customerSel) {
            return;
        }
        var params = new URLSearchParams({
            action: 'customers',
            company: companySel ? companySel.value : '',
            customer_type_id: typeSel ? typeSel.value : '0'
        });
        fetch(ajaxUrl + '?' + params.toString(), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data || !data.ok) {
                    return;
                }
                setSelectOptions(customerSel, data.customers || [], 'Filter by Customer', '0');
            })
            .catch(function () { /* ignore */ });
    }

    function ensureDataTable() {
        if (dt) {
            return dt;
        }
        dt = $('#custReportTable').DataTable({
            data: [],
            columns: [
                { data: 'company_name' },
                { data: 'customer_name' },
                { data: 'customer_type' },
                { data: 'state_city' },
                {
                    data: 'quotation_value',
                    className: 'num',
                    render: function (v) {
                        return money(v);
                    }
                },
                {
                    data: null,
                    className: 'num',
                    render: function (_v, _t, row) {
                        return orderValueHtml(row.order_value, row.order_count);
                    }
                },
                {
                    data: 'dispatch_count',
                    className: 'num',
                    render: function (v) {
                        return String(parseInt(v, 10) || 0);
                    }
                }
            ],
            order: [],
            pageLength: 10,
            lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, 'All']],
            language: {
                emptyTable: 'No customers found for selected filters.',
                zeroRecords: 'No matching customers.'
            },
            autoWidth: false
        });
        return dt;
    }

    function loadReport() {
        if (!ajaxUrl) {
            return;
        }
        var params = new URLSearchParams({
            q: (document.getElementById('flt_q') || {}).value || '',
            date_from: fromHidden ? fromHidden.value : '',
            date_to: toHidden ? toHidden.value : '',
            company: companySel ? companySel.value : '',
            customer_type_id: typeSel ? typeSel.value : '0',
            customer_id: customerSel ? customerSel.value : '0'
        });

        var table = ensureDataTable();
        table.clear().draw();

        fetch(ajaxUrl + '?' + params.toString(), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data || !data.ok) {
                    if (window.toastr) {
                        toastr.error((data && data.message) || 'Failed to load report.');
                    }
                    return;
                }
                lastRows = data.rows || [];
                lastDateLabel = data.date_label || '';
                if (titleEl) {
                    titleEl.textContent = 'CUSTOMER REPORT — ' + lastDateLabel;
                }
                table.clear();
                table.rows.add(lastRows);
                table.draw();
                applyDisplayMode();
            })
            .catch(function () {
                if (window.toastr) {
                    toastr.error('Failed to load report.');
                }
            });
    }

    function shortLabel(s, max) {
        s = String(s || '');
        max = max || 22;
        return s.length > max ? s.slice(0, max - 1) + '…' : s;
    }

    function renderCharts() {
        if (!window.CrmReportChart || typeof Chart === 'undefined') {
            return;
        }
        chartInst = CrmReportChart.destroy(chartInst);
        var canvas = document.getElementById('custReportChart');
        if (!canvas) {
            return;
        }
        var top = CrmReportChart.topN(lastRows, function (r) {
            return Math.max(Number(r.order_value) || 0, Number(r.quotation_value) || 0);
        }, 12);
        chartInst = CrmReportChart.renderBar(canvas, top.map(function (r) {
            return shortLabel(r.customer_name || r.company_name, 24);
        }), [
            { label: 'Quotation Value', data: top.map(function (r) { return Number(r.quotation_value) || 0; }) },
            { label: 'Order Value', data: top.map(function (r) { return Number(r.order_value) || 0; }) }
        ]);
        var sub = document.getElementById('custReportChartSub');
        if (sub) {
            sub.textContent = lastDateLabel || '';
        }
    }

    function applyDisplayMode() {
        var mode = displaySel && displaySel.value === 'chart' ? 'chart' : 'table';
        if (window.CrmReportChart) {
            CrmReportChart.setViewMode(mode, tableCard, chartCard);
        }
        if (mode === 'chart') {
            renderCharts();
        }
    }

    function resetFilters() {
        var qEl = document.getElementById('flt_q');
        if (qEl) {
            qEl.value = '';
        }
        if (displaySel) {
            displaySel.value = 'table';
        }
        var defFrom = form.getAttribute('data-default-from') || '';
        var defTo = form.getAttribute('data-default-to') || '';
        if (fromHidden) {
            fromHidden.value = defFrom;
        }
        if (toHidden) {
            toHidden.value = defTo;
        }
        var dFrom = parseYmd(defFrom);
        var dTo = parseYmd(defTo);
        if (rangePicker && dFrom && dTo) {
            rangePicker.setDate([dFrom, dTo], true);
            rangeInput.value = fmtDisp(dFrom) + ' to ' + fmtDisp(dTo);
        }
        if (companySel) {
            $(companySel).val('').trigger('change');
        }
        if (typeSel) {
            $(typeSel).val('0').trigger('change');
        }
        reloadCustomers();
        setTimeout(loadReport, 50);
    }

    function exportExcel() {
        if (!lastRows.length) {
            if (window.toastr) {
                toastr.info('No data to export.');
            }
            return;
        }
        var lines = [];
        lines.push(['COMPANY NAME', 'CUSTOMER NAME', 'CUSTOMER TYPE', 'CUSTOMER STATE CITY', 'QUOTATION VALUE', 'ORDER VALUE', 'ORDER COUNT', 'TOTAL DISPATCH']
            .map(function (h) { return '"' + h + '"'; }).join(','));
        lastRows.forEach(function (row) {
            var cols = [
                row.company_name || '',
                row.customer_name || '',
                row.customer_type || '',
                row.state_city || '',
                Number(row.quotation_value || 0).toFixed(2),
                Number(row.order_value || 0).toFixed(2),
                String(parseInt(row.order_count, 10) || 0),
                String(parseInt(row.dispatch_count, 10) || 0)
            ];
            lines.push(cols.map(function (c) {
                return '"' + String(c).replace(/"/g, '""') + '"';
            }).join(','));
        });
        var blob = new Blob(['\ufeff' + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'customer_report.csv';
        document.body.appendChild(a);
        a.click();
        setTimeout(function () {
            URL.revokeObjectURL(a.href);
            a.remove();
        }, 500);
    }

    var settingsMenu = document.getElementById('custReportSettingsMenu');
    var settingsBtn = document.getElementById('custReportSettingsBtn');
    if (settingsMenu && settingsBtn) {
        var menu = settingsMenu.querySelector('.crm-tool-menu');
        function closeSettings() {
            if (!menu) return;
            menu.setAttribute('hidden', 'hidden');
            settingsMenu.classList.remove('is-open');
            settingsBtn.setAttribute('aria-expanded', 'false');
        }
        settingsBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (!menu) return;
            if (menu.hasAttribute('hidden')) {
                menu.removeAttribute('hidden');
                settingsMenu.classList.add('is-open');
                settingsBtn.setAttribute('aria-expanded', 'true');
            } else {
                closeSettings();
            }
        });
        document.addEventListener('click', closeSettings);
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        loadReport();
    });
    if (displaySel) {
        displaySel.addEventListener('change', applyDisplayMode);
    }

    var resetBtn = document.getElementById('custReportFilterReset');
    if (resetBtn) {
        resetBtn.addEventListener('click', resetFilters);
    }

    if (companySel) {
        $(companySel).on('change select2:select select2:clear', reloadCustomers);
    }
    if (typeSel) {
        $(typeSel).on('change select2:select select2:clear', reloadCustomers);
    }

    var exportBtn = document.getElementById('custReportExportExcel');
    if (exportBtn) {
        exportBtn.addEventListener('click', exportExcel);
    }
    var printBtn = document.getElementById('custReportPrintBtn');
    if (printBtn) {
        printBtn.addEventListener('click', function () {
            window.print();
        });
    }

    initRangePicker();
    ensureDataTable();
    loadReport();
})();
