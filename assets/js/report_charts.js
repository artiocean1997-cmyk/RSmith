/**
 * Shared Chart.js helpers for CRM reports.
 */
(function (window) {
    'use strict';

    function brandColor() {
        var raw = (getComputedStyle(document.documentElement).getPropertyValue('--brand') || '').trim();
        if (raw.indexOf('#') === 0) {
            return raw;
        }
        var rgb = (getComputedStyle(document.documentElement).getPropertyValue('--brand-rgb') || '234,88,12').trim();
        return 'rgb(' + rgb + ')';
    }

    function brandRgb() {
        var raw = (getComputedStyle(document.documentElement).getPropertyValue('--brand-rgb') || '234,88,12').trim();
        var parts = raw.split(',').map(function (p) { return parseInt(p.trim(), 10); });
        if (parts.length >= 3 && !parts.some(isNaN)) {
            return { r: parts[0], g: parts[1], b: parts[2] };
        }
        return { r: 234, g: 88, b: 12 };
    }

    function destroy(chart) {
        if (chart && typeof chart.destroy === 'function') {
            chart.destroy();
        }
        return null;
    }

    function moneyTick(v) {
        var n = Number(v) || 0;
        if (Math.abs(n) >= 100000) {
            return (n / 100000).toFixed(1).replace(/\.0$/, '') + 'L';
        }
        if (Math.abs(n) >= 1000) {
            return (n / 1000).toFixed(1).replace(/\.0$/, '') + 'K';
        }
        return String(Math.round(n));
    }

    /**
     * @param {HTMLCanvasElement} canvas
     * @param {string[]} labels
     * @param {Array<{label:string,data:number[],color?:string}>} series
     * @param {{stacked?:boolean,yMoney?:boolean}} [opts]
     */
    function renderBar(canvas, labels, series, opts) {
        if (!canvas || typeof Chart === 'undefined') {
            return null;
        }
        opts = opts || {};
        var rgb = brandRgb();
        var brand = brandColor();
        var palette = [
            brand,
            '#0f172a',
            '#0284c7',
            '#16a34a',
            '#ca8a04',
            '#7c3aed',
            '#db2777'
        ];
        var datasets = (series || []).map(function (s, i) {
            var c = s.color || palette[i % palette.length];
            return {
                label: s.label || ('Series ' + (i + 1)),
                data: s.data || [],
                backgroundColor: c,
                borderColor: c,
                borderWidth: 0,
                borderRadius: 6,
                maxBarThickness: series.length > 1 ? 28 : 42,
                categoryPercentage: 0.7,
                barPercentage: 0.8
            };
        });

        return new Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels: labels || [],
                datasets: datasets
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    x: {
                        stacked: !!opts.stacked,
                        grid: { display: false },
                        ticks: {
                            maxRotation: 45,
                            minRotation: 0,
                            font: { size: 11, weight: '600' },
                            color: '#64748b'
                        }
                    },
                    y: {
                        stacked: !!opts.stacked,
                        beginAtZero: true,
                        grid: { color: 'rgba(148,163,184,0.25)' },
                        ticks: {
                            callback: opts.yMoney === false ? undefined : moneyTick,
                            font: { size: 11 },
                            color: '#64748b'
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: datasets.length > 1,
                        position: 'top',
                        align: 'end',
                        labels: {
                            usePointStyle: true,
                            pointStyle: 'rectRounded',
                            boxWidth: 10,
                            padding: 14,
                            font: { size: 11, weight: '700' },
                            color: '#475569'
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                var v = ctx.parsed.y;
                                var label = ctx.dataset.label ? ctx.dataset.label + ': ' : '';
                                if (opts.yMoney === false) {
                                    return label + (Number(v) || 0);
                                }
                                return label + (Number(v) || 0).toLocaleString('en-IN', {
                                    minimumFractionDigits: 2,
                                    maximumFractionDigits: 2
                                });
                            }
                        }
                    }
                }
            }
        });
    }

    function setViewMode(mode, tableEl, chartEl) {
        var isChart = mode === 'chart';
        if (tableEl) {
            if (isChart) {
                tableEl.setAttribute('hidden', 'hidden');
            } else {
                tableEl.removeAttribute('hidden');
            }
        }
        if (chartEl) {
            if (isChart) {
                chartEl.removeAttribute('hidden');
            } else {
                chartEl.setAttribute('hidden', 'hidden');
            }
        }
    }

    function topN(rows, valueFn, n) {
        n = n || 12;
        return (rows || []).slice().sort(function (a, b) {
            return (Number(valueFn(b)) || 0) - (Number(valueFn(a)) || 0);
        }).slice(0, n);
    }

    window.CrmReportChart = {
        brandColor: brandColor,
        brandRgb: brandRgb,
        destroy: destroy,
        renderBar: renderBar,
        setViewMode: setViewMode,
        topN: topN,
        moneyTick: moneyTick
    };
})(window);
