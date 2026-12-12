(function () {
    'use strict';

    var form = document.getElementById('psReportFilterForm');
    if (!form) {
        return;
    }

    var ajaxUrl = form.getAttribute('data-ajax-url') || '';
    var table = document.getElementById('psReportTable');
    var rangeInput = document.getElementById('flt_date_range');
    var fromHidden = document.getElementById('flt_date_from');
    var toHidden = document.getElementById('flt_date_to');
    var customerSel = document.getElementById('flt_customer_id');
    var companySel = document.getElementById('flt_company');
    var categorySel = document.getElementById('flt_category_id');
    var subcategorySel = document.getElementById('flt_subcategory_id');
    var productSel = document.getElementById('flt_product_id');
    var lastPayload = null;
    var rangePicker = null;
    var chartPeriod = null;
    var chartProducts = null;
    var tableCard = document.getElementById('psReportTableCard');
    var chartCard = document.getElementById('psReportChartCard');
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

    function qtyFmt(n) {
        var v = Number(n) || 0;
        if (Math.abs(v - Math.round(v)) < 0.00001) {
            return String(Math.round(v));
        }
        return v.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function $sel(el) {
        return window.jQuery && el ? window.jQuery(el) : null;
    }

    function initRangePicker() {
        if (!rangeInput || typeof flatpickr === 'undefined') {
            return;
        }
        var defFrom = parseYmd(form.getAttribute('data-default-from') || '');
        var defTo = parseYmd(form.getAttribute('data-default-to') || '');
        var defaults = [];
        if (defFrom) defaults.push(defFrom);
        if (defTo) defaults.push(defTo);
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

    function fillSelect(sel, items, emptyLabel, emptyValue) {
        if (!sel) return;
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
        if (!ajaxUrl || !customerSel) return;
        var params = new URLSearchParams({
            action: 'customers',
            company: companySel ? companySel.value : ''
        });
        fetch(ajaxUrl + '?' + params.toString(), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data && data.ok) {
                    fillSelect(customerSel, data.customers || [], 'Filter by Customer', '0');
                }
            })
            .catch(function () {});
    }

    function reloadSubcategories(thenProducts) {
        if (!ajaxUrl || !subcategorySel) return;
        var params = new URLSearchParams({
            action: 'subcategories',
            category_id: categorySel ? categorySel.value : '0'
        });
        fetch(ajaxUrl + '?' + params.toString(), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data && data.ok) {
                    fillSelect(subcategorySel, data.items || [], 'Filter by Sub Category', '0');
                }
                if (thenProducts !== false) {
                    reloadProducts();
                }
            })
            .catch(function () {
                if (thenProducts !== false) reloadProducts();
            });
    }

    function reloadProducts() {
        if (!ajaxUrl || !productSel) return;
        var params = new URLSearchParams({
            action: 'products',
            category_id: categorySel ? categorySel.value : '0',
            subcategory_id: subcategorySel ? subcategorySel.value : '0'
        });
        fetch(ajaxUrl + '?' + params.toString(), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data && data.ok) {
                    fillSelect(productSel, data.items || [], 'Filter by Product', '0');
                }
            })
            .catch(function () {});
    }

    function renderReport(data) {
        if (!table) return;
        lastPayload = data;
        var periods = (data && data.periods) || [];
        var rows = (data && data.rows) || [];
        var totals = (data && data.totals) || { price: 0, qty: 0, periods: {} };
        var colSpan = 5 + (periods.length * 2);

        var thead = table.querySelector('thead');
        var row1 = '<tr>'
            + '<th rowspan="2" class="ps-sticky ps-sticky-1">SR NO</th>'
            + '<th rowspan="2" class="ps-sticky ps-sticky-2">CUSTOMER NAME</th>'
            + '<th rowspan="2" class="ps-sticky ps-sticky-3">PRODUCT NAME</th>'
            + '<th rowspan="2" class="ps-sticky ps-sticky-4 num">PRICE</th>'
            + '<th rowspan="2" class="ps-sticky ps-sticky-5 num">QTY</th>';
        periods.forEach(function (p) {
            row1 += '<th colspan="2" class="ps-period-head so-month-col">' + esc(p) + '</th>';
        });
        row1 += '</tr>';

        var row2 = '<tr>';
        periods.forEach(function () {
            row2 += '<th class="num so-month-col">PRICE</th><th class="num so-month-col">QTY</th>';
        });
        row2 += '</tr>';
        thead.innerHTML = row1 + row2;

        var tbody = '';
        if (!rows.length) {
            tbody = '<tr><td colspan="' + colSpan + '" class="so-report-empty">No product sales found for selected filters.</td></tr>';
        } else {
            var srStart = rows.length;
            rows.forEach(function (row, idx) {
                var sr = srStart - idx;
                tbody += '<tr>';
                tbody += '<td class="ps-sticky ps-sticky-1">' + esc(String(sr)) + '</td>';
                tbody += '<td class="ps-sticky ps-sticky-2">' + esc(row.customer_name || '') + '</td>';
                tbody += '<td class="ps-sticky ps-sticky-3 ps-product-name">' + esc(row.product_name || '') + '</td>';
                tbody += '<td class="ps-sticky ps-sticky-4 num"><strong>' + money(row.price) + '</strong></td>';
                tbody += '<td class="ps-sticky ps-sticky-5 num"><strong>' + qtyFmt(row.qty) + '</strong></td>';
                periods.forEach(function (p) {
                    var cell = (row.periods && row.periods[p]) ? row.periods[p] : { price: 0, qty: 0 };
                    tbody += '<td class="num so-month-col">' + money(cell.price) + '</td>';
                    tbody += '<td class="num so-month-col">' + qtyFmt(cell.qty) + '</td>';
                });
                tbody += '</tr>';
            });
        }
        table.querySelector('tbody').innerHTML = tbody;

        var tfoot = '';
        if (rows.length) {
            tfoot = '<tr class="so-report-total-row">'
                + '<td class="ps-sticky ps-sticky-1"></td>'
                + '<td class="ps-sticky ps-sticky-2"><strong>TOTAL SALES</strong></td>'
                + '<td class="ps-sticky ps-sticky-3"></td>'
                + '<td class="ps-sticky ps-sticky-4 num"><strong>' + money(totals.price) + '</strong></td>'
                + '<td class="ps-sticky ps-sticky-5 num"><strong>' + qtyFmt(totals.qty) + '</strong></td>';
            periods.forEach(function (p) {
                var cell = (totals.periods && totals.periods[p]) ? totals.periods[p] : { price: 0, qty: 0 };
                tfoot += '<td class="num so-month-col"><strong>' + money(cell.price) + '</strong></td>';
                tfoot += '<td class="num so-month-col"><strong>' + qtyFmt(cell.qty) + '</strong></td>';
            });
            tfoot += '</tr>';
        }
        table.querySelector('tfoot').innerHTML = tfoot;
        table.classList.add('ps-report-table--sticky');
        syncPsStickyOffsets();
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
        var totals = (data && data.totals) || { price: 0, qty: 0, periods: {} };

        chartPeriod = CrmReportChart.destroy(chartPeriod);
        chartProducts = CrmReportChart.destroy(chartProducts);

        var c1 = document.getElementById('psReportChartPeriod');
        var c2 = document.getElementById('psReportChartProducts');
        if (c1) {
            chartPeriod = CrmReportChart.renderBar(c1, periods, [
                {
                    label: 'Price',
                    data: periods.map(function (p) {
                        return (totals.periods && totals.periods[p]) ? Number(totals.periods[p].price) || 0 : 0;
                    })
                },
                {
                    label: 'Qty',
                    data: periods.map(function (p) {
                        return (totals.periods && totals.periods[p]) ? Number(totals.periods[p].qty) || 0 : 0;
                    }),
                    color: '#0f172a'
                }
            ]);
        }

        // Aggregate by product name
        var byProduct = {};
        rows.forEach(function (r) {
            var key = r.product_name || ('#' + r.product_id);
            if (!byProduct[key]) {
                byProduct[key] = { product_name: key, price: 0, qty: 0 };
            }
            byProduct[key].price += Number(r.price) || 0;
            byProduct[key].qty += Number(r.qty) || 0;
        });
        var top = CrmReportChart.topN(Object.keys(byProduct).map(function (k) {
            return byProduct[k];
        }), function (r) { return r.price; }, 12);

        if (c2) {
            chartProducts = CrmReportChart.renderBar(c2, top.map(function (r) {
                return shortLabel(r.product_name, 26);
            }), [
                { label: 'Price', data: top.map(function (r) { return Number(r.price) || 0; }) },
                { label: 'Qty', data: top.map(function (r) { return Number(r.qty) || 0; }), color: '#0f172a' }
            ]);
        }
    }

    function applyDisplayMode() {
        var mode = displaySel && displaySel.value === 'chart' ? 'chart' : 'table';
        if (window.CrmReportChart) {
            CrmReportChart.setViewMode(mode, tableCard, chartCard);
        }
        if (mode === 'chart' && lastPayload) {
            renderCharts(lastPayload);
        }
        if (mode === 'table') {
            syncPsStickyOffsets();
        }
    }

    function syncPsStickyOffsets() {
        if (!table || !table.classList.contains('ps-report-table--sticky')) {
            return;
        }
        var sample = table.querySelector('thead tr') || table.querySelector('tbody tr');
        if (!sample) {
            return;
        }
        var cells = [
            sample.querySelector('.ps-sticky-1'),
            sample.querySelector('.ps-sticky-2'),
            sample.querySelector('.ps-sticky-3'),
            sample.querySelector('.ps-sticky-4'),
            sample.querySelector('.ps-sticky-5')
        ];
        if (cells.some(function (c) { return !c; })) {
            return;
        }
        var left = 0;
        cells.forEach(function (cell, i) {
            var w = Math.ceil(cell.getBoundingClientRect().width);
            table.style.setProperty('--ps-sticky-' + (i + 1) + '-left', left + 'px');
            table.style.setProperty('--ps-sticky-' + (i + 1) + '-w', w + 'px');
            left += w;
        });
    }

    function loadReport() {
        if (!ajaxUrl) return;
        var params = new URLSearchParams({
            type: (document.getElementById('flt_type') || {}).value || 'month',
            date_from: fromHidden ? fromHidden.value : '',
            date_to: toHidden ? toHidden.value : '',
            company: companySel ? companySel.value : '',
            customer_id: customerSel ? customerSel.value : '0',
            category_id: categorySel ? categorySel.value : '0',
            subcategory_id: subcategorySel ? subcategorySel.value : '0',
            product_id: productSel ? productSel.value : '0'
        });
        table.querySelector('tbody').innerHTML =
            '<tr><td colspan="5" class="so-report-empty">Loading…</td></tr>';
        table.querySelector('tfoot').innerHTML = '';

        fetch(ajaxUrl + '?' + params.toString(), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data || !data.ok) {
                    table.querySelector('tbody').innerHTML =
                        '<tr><td colspan="5" class="so-report-empty">' +
                        esc((data && data.message) || 'Failed to load report.') +
                        '</td></tr>';
                    return;
                }
                renderReport(data);
            })
            .catch(function () {
                table.querySelector('tbody').innerHTML =
                    '<tr><td colspan="5" class="so-report-empty">Failed to load report.</td></tr>';
            });
    }

    function resetFilters() {
        var typeEl = document.getElementById('flt_type');
        if (typeEl) typeEl.value = 'month';
        var disp = document.getElementById('flt_display');
        if (disp) disp.value = 'table';
        var defFrom = form.getAttribute('data-default-from') || '';
        var defTo = form.getAttribute('data-default-to') || '';
        if (fromHidden) fromHidden.value = defFrom;
        if (toHidden) toHidden.value = defTo;
        var dFrom = parseYmd(defFrom);
        var dTo = parseYmd(defTo);
        if (rangePicker && dFrom && dTo) {
            rangePicker.setDate([dFrom, dTo], true);
            rangeInput.value = fmtDisp(dFrom) + ' to ' + fmtDisp(dTo);
        }
        if (companySel) {
            var $c = $sel(companySel);
            if ($c) $c.val('').trigger('change');
            else companySel.value = '';
        }
        if (categorySel) {
            var $cat = $sel(categorySel);
            if ($cat) $cat.val('0').trigger('change');
            else categorySel.value = '0';
        }
        reloadCustomers();
        reloadSubcategories(true);
        setTimeout(loadReport, 80);
    }

    function exportExcel() {
        if (!lastPayload || !lastPayload.rows || !lastPayload.rows.length) {
            if (window.toastr) toastr.info('No data to export.');
            return;
        }
        var periods = lastPayload.periods || [];
        var header1 = ['SR NO', 'CUSTOMER NAME', 'PRODUCT NAME', 'PRICE', 'QTY'];
        var header2 = ['', '', '', '', ''];
        periods.forEach(function (p) {
            header1.push(p, '');
            header2.push('PRICE', 'QTY');
        });
        var lines = [
            header1.map(function (h) { return '"' + String(h).replace(/"/g, '""') + '"'; }).join(','),
            header2.map(function (h) { return '"' + String(h).replace(/"/g, '""') + '"'; }).join(',')
        ];
        var srStart = lastPayload.rows.length;
        lastPayload.rows.forEach(function (row, idx) {
            var cols = [
                srStart - idx,
                row.customer_name || '',
                row.product_name || '',
                Number(row.price || 0).toFixed(2),
                Number(row.qty || 0)
            ];
            periods.forEach(function (p) {
                var cell = (row.periods && row.periods[p]) ? row.periods[p] : { price: 0, qty: 0 };
                cols.push(Number(cell.price || 0).toFixed(2), Number(cell.qty || 0));
            });
            lines.push(cols.map(function (c, i) {
                if (i === 1 || i === 2) return '"' + String(c).replace(/"/g, '""') + '"';
                return String(c);
            }).join(','));
        });
        var totals = lastPayload.totals || {};
        var tcols = ['', 'TOTAL SALES', '', Number(totals.price || 0).toFixed(2), Number(totals.qty || 0)];
        periods.forEach(function (p) {
            var cell = (totals.periods && totals.periods[p]) ? totals.periods[p] : { price: 0, qty: 0 };
            tcols.push(Number(cell.price || 0).toFixed(2), Number(cell.qty || 0));
        });
        lines.push(tcols.join(','));

        var blob = new Blob(['\ufeff' + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'product_sales_report.csv';
        document.body.appendChild(a);
        a.click();
        setTimeout(function () {
            URL.revokeObjectURL(a.href);
            a.remove();
        }, 500);
    }

    var settingsMenu = document.getElementById('psReportSettingsMenu');
    var settingsBtn = document.getElementById('psReportSettingsBtn');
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

    var resetBtn = document.getElementById('psReportFilterReset');
    if (resetBtn) resetBtn.addEventListener('click', resetFilters);

    if (companySel) {
        companySel.addEventListener('change', reloadCustomers);
        var $co = $sel(companySel);
        if ($co) $co.on('change select2:select select2:clear', reloadCustomers);
    }
    if (categorySel) {
        var onCat = function () { reloadSubcategories(true); };
        categorySel.addEventListener('change', onCat);
        var $cat = $sel(categorySel);
        if ($cat) $cat.on('change select2:select select2:clear', onCat);
    }
    if (subcategorySel) {
        subcategorySel.addEventListener('change', reloadProducts);
        var $sub = $sel(subcategorySel);
        if ($sub) $sub.on('change select2:select select2:clear', reloadProducts);
    }

    var exportBtn = document.getElementById('psReportExportExcel');
    if (exportBtn) exportBtn.addEventListener('click', exportExcel);
    var printBtn = document.getElementById('psReportPrintBtn');
    if (printBtn) printBtn.addEventListener('click', function () { window.print(); });

    initRangePicker();
    loadReport();
    window.addEventListener('resize', function () {
        syncPsStickyOffsets();
    });
})();
