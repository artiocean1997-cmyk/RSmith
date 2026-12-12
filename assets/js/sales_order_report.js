(function () {
    'use strict';

    var form = document.getElementById('soReportFilterForm');
    if (!form) {
        return;
    }

    var ajaxUrl = form.getAttribute('data-ajax-url') || '';
    var table = document.getElementById('soReportTable');
    var rangeInput = document.getElementById('flt_date_range');
    var fromHidden = document.getElementById('flt_date_from');
    var toHidden = document.getElementById('flt_date_to');
    var customerSel = document.getElementById('flt_customer_id');
    var companySel = document.getElementById('flt_company');
    var typeSel = document.getElementById('flt_customer_type_id');
    var lastPayload = null;
    var rangePicker = null;
    var chartPeriod = null;
    var chartCustomers = null;
    var tableCard = document.getElementById('soReportTableCard');
    var chartCard = document.getElementById('soReportChartCard');
    var displaySel = document.getElementById('flt_display');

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

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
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

    function $sel(el) {
        return window.jQuery && el ? window.jQuery(el) : null;
    }

    function setSelectOptions(sel, items, emptyLabel, emptyValue) {
        if (!sel) {
            return;
        }
        var prev = sel.value;
        var html = '<option value="' + esc(emptyValue) + '">' + esc(emptyLabel) + '</option>';
        (items || []).forEach(function (it) {
            html += '<option value="' + esc(String(it.id)) + '">' + esc(it.label) + '</option>';
        });
        sel.innerHTML = html;
        if (prev && Array.prototype.some.call(sel.options, function (o) { return o.value === prev; })) {
            sel.value = prev;
        } else {
            sel.value = String(emptyValue);
        }
        var $j = $sel(sel);
        if ($j && $j.data('select2')) {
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

    function renderReport(data) {
        if (!table) {
            return;
        }
        lastPayload = data;
        var periods = (data && data.periods) || [];
        var rows = (data && data.rows) || [];
        var totals = (data && data.totals) || { total: 0, periods: {} };

        var thead = '<tr>'
            + '<th class="so-sticky so-sticky-1">SR NO</th>'
            + '<th class="so-sticky so-sticky-2">CUSTOMER NAME</th>'
            + '<th class="so-sticky so-sticky-3 num">TOTAL SALES</th>';
        periods.forEach(function (p) {
            thead += '<th class="num so-month-col">' + esc(p) + '</th>';
        });
        thead += '</tr>';
        table.querySelector('thead').innerHTML = thead;

        var tbody = '';
        if (!rows.length) {
            tbody = '<tr><td colspan="' + (3 + periods.length) + '" class="so-report-empty">No sales orders found for selected filters.</td></tr>';
        } else {
            rows.forEach(function (row, idx) {
                var sr = row.customer_id > 0 ? row.customer_id : (idx + 1);
                tbody += '<tr>';
                tbody += '<td class="so-sticky so-sticky-1">' + esc(String(sr)) + '</td>';
                tbody += '<td class="so-sticky so-sticky-2 so-report-customer">' + esc(row.customer_name || '') + '</td>';
                tbody += '<td class="so-sticky so-sticky-3 num"><strong>' + money(row.total) + '</strong></td>';
                periods.forEach(function (p) {
                    var amt = (row.periods && row.periods[p] != null) ? row.periods[p] : 0;
                    tbody += '<td class="num so-month-col">' + money(amt) + '</td>';
                });
                tbody += '</tr>';
            });
        }
        table.querySelector('tbody').innerHTML = tbody;

        var tfoot = '';
        if (rows.length) {
            tfoot = '<tr class="so-report-total-row">'
                + '<td class="so-sticky so-sticky-1"></td>'
                + '<td class="so-sticky so-sticky-2"><strong>TOTAL SALES</strong></td>'
                + '<td class="so-sticky so-sticky-3 num"><strong>' + money(totals.total) + '</strong></td>';
            periods.forEach(function (p) {
                var amt = (totals.periods && totals.periods[p] != null) ? totals.periods[p] : 0;
                tfoot += '<td class="num so-month-col"><strong>' + money(amt) + '</strong></td>';
            });
            tfoot += '</tr>';
        }
        table.querySelector('tfoot').innerHTML = tfoot;
        table.classList.add('so-report-table--sticky');
        syncStickyOffsets();
        applyDisplayMode();
    }

    function shortLabel(s, max) {
        s = String(s || '');
        max = max || 22;
        return s.length > max ? s.slice(0, max - 1) + '…' : s;
    }

    function renderCharts(data) {
        if (!window.CrmReportChart || typeof Chart === 'undefined') {
            return;
        }
        var periods = (data && data.periods) || [];
        var rows = (data && data.rows) || [];
        var totals = (data && data.totals) || { total: 0, periods: {} };
        var periodVals = periods.map(function (p) {
            return (totals.periods && totals.periods[p] != null) ? Number(totals.periods[p]) : 0;
        });

        chartPeriod = CrmReportChart.destroy(chartPeriod);
        chartCustomers = CrmReportChart.destroy(chartCustomers);

        var c1 = document.getElementById('soReportChart');
        var c2 = document.getElementById('soReportChartCustomers');
        if (c1) {
            chartPeriod = CrmReportChart.renderBar(c1, periods, [
                { label: 'Total Sales', data: periodVals }
            ]);
        }
        var top = CrmReportChart.topN(rows, function (r) { return r.total; }, 12);
        if (c2) {
            chartCustomers = CrmReportChart.renderBar(c2, top.map(function (r) {
                return shortLabel(r.customer_name, 24);
            }), [
                { label: 'Total Sales', data: top.map(function (r) { return Number(r.total) || 0; }) }
            ]);
        }
        var sub = document.getElementById('soReportChartSub');
        if (sub) {
            sub.textContent = rows.length
                ? (rows.length + ' customers · Total ' + money(totals.total || 0))
                : 'No data for selected filters';
        }
    }

    function applyDisplayMode() {
        var mode = displaySel && displaySel.value === 'chart' ? 'chart' : 'table';
        if (window.CrmReportChart) {
            CrmReportChart.setViewMode(mode, tableCard, chartCard);
        } else if (tableCard && chartCard) {
            if (mode === 'chart') {
                tableCard.setAttribute('hidden', 'hidden');
                chartCard.removeAttribute('hidden');
            } else {
                chartCard.setAttribute('hidden', 'hidden');
                tableCard.removeAttribute('hidden');
            }
        }
        if (mode === 'chart' && lastPayload) {
            renderCharts(lastPayload);
        }
        if (mode === 'table') {
            syncStickyOffsets();
        }
    }

    function syncStickyOffsets() {
        if (!table || !table.classList.contains('so-report-table--sticky')) {
            return;
        }
        var sample = table.querySelector('thead tr') || table.querySelector('tbody tr');
        if (!sample) {
            return;
        }
        var c1 = sample.querySelector('.so-sticky-1');
        var c2 = sample.querySelector('.so-sticky-2');
        var c3 = sample.querySelector('.so-sticky-3');
        if (!c1 || !c2 || !c3) {
            return;
        }
        var w1 = Math.ceil(c1.getBoundingClientRect().width);
        var w2 = Math.ceil(c2.getBoundingClientRect().width);
        table.style.setProperty('--so-sticky-1-w', w1 + 'px');
        table.style.setProperty('--so-sticky-2-w', w2 + 'px');
        table.style.setProperty('--so-sticky-3-left', (w1 + w2) + 'px');
    }

    function loadReport() {
        if (!ajaxUrl) {
            return;
        }
        var params = new URLSearchParams({
            type: (document.getElementById('flt_type') || {}).value || 'month',
            date_from: fromHidden ? fromHidden.value : '',
            date_to: toHidden ? toHidden.value : '',
            company: companySel ? companySel.value : '',
            customer_type_id: typeSel ? typeSel.value : '0',
            customer_id: customerSel ? customerSel.value : '0'
        });
        table.querySelector('tbody').innerHTML =
            '<tr><td colspan="3" class="so-report-empty">Loading…</td></tr>';
        table.querySelector('tfoot').innerHTML = '';

        fetch(ajaxUrl + '?' + params.toString(), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data || !data.ok) {
                    table.querySelector('tbody').innerHTML =
                        '<tr><td colspan="3" class="so-report-empty">' +
                        esc((data && data.message) || 'Failed to load report.') +
                        '</td></tr>';
                    return;
                }
                renderReport(data);
            })
            .catch(function () {
                table.querySelector('tbody').innerHTML =
                    '<tr><td colspan="3" class="so-report-empty">Failed to load report.</td></tr>';
            });
    }

    function resetFilters() {
        var typeEl = document.getElementById('flt_type');
        if (typeEl) {
            typeEl.value = 'month';
        }
        var disp = document.getElementById('flt_display');
        if (disp) {
            disp.value = 'table';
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
            companySel.value = '';
            var $c = $sel(companySel);
            if ($c) {
                $c.val('').trigger('change');
            }
        }
        if (typeSel) {
            typeSel.value = '0';
            var $t = $sel(typeSel);
            if ($t) {
                $t.val('0').trigger('change');
            }
        }
        reloadCustomers();
        setTimeout(loadReport, 50);
    }

    function exportExcel() {
        if (!lastPayload || !lastPayload.rows || !lastPayload.rows.length) {
            if (window.toastr) {
                toastr.info('No data to export.');
            }
            return;
        }
        var periods = lastPayload.periods || [];
        var lines = [];
        var header = ['SR NO', 'CUSTOMER NAME', 'TOTAL SALES'].concat(periods);
        lines.push(header.map(function (h) {
            return '"' + String(h).replace(/"/g, '""') + '"';
        }).join(','));
        lastPayload.rows.forEach(function (row, idx) {
            var sr = row.customer_id > 0 ? row.customer_id : (idx + 1);
            var cols = [sr, row.customer_name || '', Number(row.total || 0).toFixed(2)];
            periods.forEach(function (p) {
                var amt = (row.periods && row.periods[p] != null) ? row.periods[p] : 0;
                cols.push(Number(amt).toFixed(2));
            });
            lines.push(cols.map(function (c, i) {
                if (i === 1) {
                    return '"' + String(c).replace(/"/g, '""') + '"';
                }
                return String(c);
            }).join(','));
        });
        var totals = lastPayload.totals || {};
        var tcols = ['', 'TOTAL SALES', Number(totals.total || 0).toFixed(2)];
        periods.forEach(function (p) {
            var amt = (totals.periods && totals.periods[p] != null) ? totals.periods[p] : 0;
            tcols.push(Number(amt).toFixed(2));
        });
        lines.push(tcols.join(','));

        var blob = new Blob(['\ufeff' + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'sales_order_report.csv';
        document.body.appendChild(a);
        a.click();
        setTimeout(function () {
            URL.revokeObjectURL(a.href);
            a.remove();
        }, 500);
    }

    // Settings menu
    var settingsMenu = document.getElementById('soReportSettingsMenu');
    var settingsBtn = document.getElementById('soReportSettingsBtn');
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

    var resetBtn = document.getElementById('soReportFilterReset');
    if (resetBtn) {
        resetBtn.addEventListener('click', resetFilters);
    }

    if (companySel) {
        companySel.addEventListener('change', reloadCustomers);
        var $co = $sel(companySel);
        if ($co) {
            $co.on('change select2:select select2:clear', reloadCustomers);
        }
    }
    if (typeSel) {
        typeSel.addEventListener('change', reloadCustomers);
        var $ty = $sel(typeSel);
        if ($ty) {
            $ty.on('change select2:select select2:clear', reloadCustomers);
        }
    }

    var exportBtn = document.getElementById('soReportExportExcel');
    if (exportBtn) {
        exportBtn.addEventListener('click', exportExcel);
    }
    var printBtn = document.getElementById('soReportPrintBtn');
    if (printBtn) {
        printBtn.addEventListener('click', function () {
            window.print();
        });
    }

    initRangePicker();
    loadReport();
    window.addEventListener('resize', function () {
        syncStickyOffsets();
    });
})();
