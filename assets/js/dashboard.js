/**
 * Industry dashboard — redesigned month-wise sales chart
 */
(function () {
    var cfg = window.IND_DASH_CHART || null;
    var canvas = document.getElementById('indSalesChart');
    if (!cfg || !canvas || typeof window.Chart === 'undefined') {
        return;
    }
    if (!cfg.labels || !cfg.labels.length) {
        return;
    }

    function hexToRgb(hex) {
        hex = String(hex || '').replace('#', '').trim();
        if (hex.length === 3) {
            hex = hex[0] + hex[0] + hex[1] + hex[1] + hex[2] + hex[2];
        }
        if (hex.length !== 6) {
            return { r: 234, g: 94, b: 32 };
        }
        return {
            r: parseInt(hex.slice(0, 2), 16),
            g: parseInt(hex.slice(2, 4), 16),
            b: parseInt(hex.slice(4, 6), 16)
        };
    }

    function money(v) {
        return '₹ ' + Number(v || 0).toLocaleString('en-IN', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 0
        });
    }

    function shortMoney(v) {
        v = Number(v || 0);
        if (v >= 10000000) return (v / 10000000).toFixed(1).replace(/\.0$/, '') + 'Cr';
        if (v >= 100000) return (v / 100000).toFixed(1).replace(/\.0$/, '') + 'L';
        if (v >= 1000) return (v / 1000).toFixed(0) + 'k';
        return String(v);
    }

    var brand = cfg.brand || '#ea5e20';
    var rgb = hexToRgb(brand);
    var ctx = canvas.getContext('2d');

    var barGradient = ctx.createLinearGradient(0, 0, 0, 280);
    barGradient.addColorStop(0, 'rgba(' + rgb.r + ', ' + rgb.g + ', ' + rgb.b + ', 0.95)');
    barGradient.addColorStop(0.55, 'rgba(' + rgb.r + ', ' + rgb.g + ', ' + rgb.b + ', 0.72)');
    barGradient.addColorStop(1, 'rgba(' + rgb.r + ', ' + rgb.g + ', ' + rgb.b + ', 0.28)');

    var areaGradient = ctx.createLinearGradient(0, 0, 0, 280);
    areaGradient.addColorStop(0, 'rgba(15, 23, 42, 0.14)');
    areaGradient.addColorStop(1, 'rgba(15, 23, 42, 0.01)');

    new Chart(ctx, {
        data: {
            labels: cfg.labels,
            datasets: [
                {
                    type: 'bar',
                    label: 'Sales',
                    data: cfg.sales || [],
                    backgroundColor: barGradient,
                    hoverBackgroundColor: 'rgba(' + rgb.r + ', ' + rgb.g + ', ' + rgb.b + ', 1)',
                    borderWidth: 0,
                    borderRadius: {
                        topLeft: 8,
                        topRight: 8,
                        bottomLeft: 2,
                        bottomRight: 2
                    },
                    borderSkipped: false,
                    maxBarThickness: 34,
                    categoryPercentage: 0.62,
                    barPercentage: 0.78,
                    yAxisID: 'y',
                    order: 2
                },
                {
                    type: 'line',
                    label: 'Orders',
                    data: cfg.orders || [],
                    borderColor: '#0f172a',
                    backgroundColor: areaGradient,
                    fill: true,
                    borderWidth: 2.5,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    pointBackgroundColor: '#fff',
                    pointBorderColor: '#0f172a',
                    pointBorderWidth: 2,
                    pointHoverBackgroundColor: brand,
                    pointHoverBorderColor: '#fff',
                    pointHoverBorderWidth: 2,
                    tension: 0.38,
                    yAxisID: 'y1',
                    order: 1
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            layout: {
                padding: { top: 8, right: 6, bottom: 0, left: 2 }
            },
            interaction: {
                mode: 'index',
                intersect: false
            },
            plugins: {
                legend: {
                    position: 'top',
                    align: 'end',
                    labels: {
                        usePointStyle: true,
                        pointStyle: 'rectRounded',
                        boxWidth: 10,
                        boxHeight: 10,
                        padding: 16,
                        font: {
                            size: 11,
                            weight: '700',
                            family: 'inherit'
                        },
                        color: '#475569'
                    }
                },
                tooltip: {
                    backgroundColor: '#0f172a',
                    titleColor: '#fff',
                    bodyColor: 'rgba(255,255,255,0.88)',
                    borderColor: 'rgba(255,255,255,0.08)',
                    borderWidth: 1,
                    cornerRadius: 10,
                    padding: 12,
                    displayColors: true,
                    boxPadding: 6,
                    titleFont: { size: 12, weight: '700' },
                    bodyFont: { size: 12, weight: '600' },
                    callbacks: {
                        title: function (items) {
                            return items && items[0] ? String(items[0].label || '') : '';
                        },
                        label: function (ctx) {
                            var v = ctx.parsed.y;
                            if (ctx.dataset.label === 'Sales') {
                                return ' Sales  ' + money(v);
                            }
                            return ' Orders  ' + v;
                        }
                    }
                }
            },
            scales: {
                x: {
                    grid: {
                        display: false,
                        drawBorder: false
                    },
                    border: { display: false },
                    ticks: {
                        color: '#64748b',
                        font: { size: 11, weight: '700' },
                        maxRotation: 0,
                        autoSkip: true,
                        padding: 8
                    }
                },
                y: {
                    position: 'left',
                    beginAtZero: true,
                    border: { display: false },
                    grid: {
                        color: 'rgba(148, 163, 184, 0.16)',
                        drawTicks: false
                    },
                    ticks: {
                        color: '#94a3b8',
                        font: { size: 10, weight: '600' },
                        padding: 8,
                        maxTicksLimit: 6,
                        callback: function (v) {
                            return shortMoney(v);
                        }
                    }
                },
                y1: {
                    position: 'right',
                    beginAtZero: true,
                    border: { display: false },
                    grid: { drawOnChartArea: false, drawTicks: false },
                    ticks: {
                        color: '#94a3b8',
                        font: { size: 10, weight: '600' },
                        padding: 8,
                        precision: 0,
                        maxTicksLimit: 6
                    }
                }
            }
        }
    });
})();

/**
 * Second chart — doughnut pipeline (different visual language)
 */
(function () {
    var cfg = window.IND_DASH_PIPELINE || null;
    var canvas = document.getElementById('indPipelineChart');
    if (!cfg || !canvas || typeof window.Chart === 'undefined') {
        return;
    }
    if (!cfg.labels || !cfg.labels.length) {
        return;
    }

    var legendEl = document.getElementById('indPipeLegend');
    var totalEl = document.getElementById('indPipeTotal');
    var total = Number(cfg.total || 0);
    if (totalEl) {
        totalEl.textContent = String(total);
    }
    if (legendEl) {
        var html = '';
        cfg.labels.forEach(function (label, i) {
            var val = Number((cfg.values && cfg.values[i]) || 0);
            var color = (cfg.colors && cfg.colors[i]) || '#94a3b8';
            var pct = total > 0 ? Math.round((val / total) * 100) : 0;
            html += '<li><i style="background:' + color + '"></i>'
                + '<span>' + String(label) + '</span>'
                + '<em>' + val + ' · ' + pct + '%</em></li>';
        });
        legendEl.innerHTML = html;
    }

    new Chart(canvas.getContext('2d'), {
        type: 'doughnut',
        data: {
            labels: cfg.labels,
            datasets: [{
                data: cfg.values || [],
                backgroundColor: cfg.colors || [],
                borderColor: '#ffffff',
                borderWidth: 3,
                hoverOffset: 8,
                hoverBorderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '72%',
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#0f172a',
                    titleColor: '#fff',
                    bodyColor: 'rgba(255,255,255,0.9)',
                    cornerRadius: 10,
                    padding: 10,
                    callbacks: {
                        label: function (ctx) {
                            var v = Number(ctx.raw || 0);
                            var pct = total > 0 ? Math.round((v / total) * 100) : 0;
                            return ' ' + ctx.label + ': ' + v + ' (' + pct + '%)';
                        }
                    }
                }
            }
        }
    });
})();
