
document.addEventListener('DOMContentLoaded', function () {

    const confirmDialog = document.getElementById('appConfirmDialog');
    const confirmMessage = document.getElementById('appConfirmMessage');
    let pendingConfirmForm = null;
    if (confirmDialog && confirmMessage && typeof confirmDialog.showModal === 'function') {
        document.addEventListener('submit', function (event) {
            const form = event.target.closest('form[data-confirm]');
            if (!form) return;
            if (form.dataset.confirmApproved === 'true') {
                delete form.dataset.confirmApproved;
                return;
            }
            event.preventDefault();
            pendingConfirmForm = form;
            confirmMessage.textContent = form.dataset.confirm || 'Apakah Anda yakin ingin melanjutkan?';
            confirmDialog.showModal();
        });
        confirmDialog.querySelector('[data-confirm-cancel]')?.addEventListener('click', function () {
            pendingConfirmForm = null;
            confirmDialog.close();
        });
        confirmDialog.querySelector('[data-confirm-accept]')?.addEventListener('click', function () {
            const form = pendingConfirmForm;
            pendingConfirmForm = null;
            confirmDialog.close();
            if (form) {
                form.dataset.confirmApproved = 'true';
                form.requestSubmit();
            }
        });
        confirmDialog.addEventListener('close', function () { pendingConfirmForm = null; });
    }

    document.addEventListener('keydown', function (event) {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            document.querySelector('.search-box input[name="search"]')?.focus();
        }
    });

    // ==========================================
    // K3 INSIGHT - CHART CONFIGURATION
    // ==========================================

    Chart.defaults.font.family = '"Times New Roman", Times, serif';
    Chart.defaults.color = '#84929b';
    Chart.defaults.responsive = true;

    const chartColors = {
        green: '#07865b',
        greenLight: '#75c99b',
        greenSoft: '#22a875',
        yellow: '#f5c542',
        yellowLight: '#f2d77d',
        red: '#e47b6d',
        navy: '#19334b',
        grid: '#edf1ee'
    };

    const tooltipStyle = {
        backgroundColor: chartColors.navy,
        titleColor: '#ffffff',
        bodyColor: '#e7f0eb',
        padding: 12,
        cornerRadius: 9,
        displayColors: true,
        boxPadding: 5
    };


    // ==========================================
    // 1. GRAFIK TREN KECELAKAAN
    // ==========================================

    const accidentCanvas = document.getElementById('accidentChart');

    if (accidentCanvas && typeof monthLabels !== 'undefined') {

        new Chart(accidentCanvas, {
            type: 'line',

            data: {
                labels: monthLabels,

                datasets: [
                    {
                        label: 'Total kasus',
                        data: monthlyCases,

                        borderColor: chartColors.green,
                        backgroundColor: 'rgba(7, 134, 91, 0.10)',

                        fill: true,
                        tension: 0.4,

                        borderWidth: 2.5,

                        pointRadius: 3,
                        pointHoverRadius: 6,
                        pointHitRadius: 12,

                        pointBackgroundColor: chartColors.green,
                        pointBorderColor: '#ffffff',
                        pointBorderWidth: 2
                    },

                    {
                        label: 'Kasus berat',
                        data: monthlySevere,

                        borderColor: chartColors.yellow,
                        backgroundColor: 'transparent',

                        fill: false,
                        tension: 0.4,

                        borderWidth: 2.5,

                        pointRadius: 3,
                        pointHoverRadius: 6,
                        pointHitRadius: 12,

                        pointBackgroundColor: chartColors.yellow,
                        pointBorderColor: '#ffffff',
                        pointBorderWidth: 2
                    }
                ]
            },

            options: {
                responsive: true,
                maintainAspectRatio: false,

                interaction: {
                    intersect: false,
                    mode: 'index'
                },

                animation: {
                    duration: 1000,
                    easing: 'easeOutQuart'
                },

                plugins: {
                    legend: {
                        display: false
                    },

                    tooltip: {
                        ...tooltipStyle,

                        callbacks: {
                            label: function (context) {
                                return context.dataset.label + ': ' +
                                    context.parsed.y + ' kasus';
                            }
                        }
                    }
                },

                scales: {
                    y: {
                        beginAtZero: true,

                        border: {
                            display: false
                        },

                        grid: {
                            color: chartColors.grid,
                            drawTicks: false
                        },

                        ticks: {
                            precision: 0,
                            padding: 10,
                            font: {
                                size: 10
                            }
                        }
                    },

                    x: {
                        border: {
                            display: false
                        },

                        grid: {
                            display: false
                        },

                        ticks: {
                            font: {
                                size: 10
                            },
                            maxRotation: 0
                        }
                    }
                }
            }
        });
    }


    // ==========================================
    // 2. GRAFIK TINGKAT KEPARAHAN
    // ==========================================

    const severityCanvas = document.getElementById('severityChart');

    if (severityCanvas && typeof severityValues !== 'undefined') {

        const totalSeverity = severityValues.reduce(
            (sum, value) => sum + Number(value),
            0
        );

        new Chart(severityCanvas, {
            type: 'doughnut',

            data: {
                labels: ['Ringan', 'Sedang', 'Berat'],

                datasets: [{
                    data: severityValues,

                    backgroundColor: [
                        chartColors.greenLight,
                        chartColors.yellow,
                        chartColors.red
                    ],

                    borderColor: '#ffffff',
                    borderWidth: 4,

                    hoverOffset: 7,
                    borderRadius: 4,
                    spacing: 2
                }]
            },

            options: {
                responsive: true,
                maintainAspectRatio: false,

                cutout: '76%',

                animation: {
                    animateRotate: true,
                    duration: 1000
                },

                plugins: {
                    legend: {
                        display: false
                    },

                    tooltip: {
                        ...tooltipStyle,

                        callbacks: {
                            label: function (context) {
                                const value = Number(context.raw);
                                const percentage = totalSeverity > 0
                                    ? ((value / totalSeverity) * 100).toFixed(1)
                                    : 0;

                                return context.label + ': ' +
                                    value + ' kasus (' +
                                    percentage + '%)';
                            }
                        }
                    }
                }
            }
        });
    }


    // ==========================================
    // 3. GRAFIK KECELAKAAN BERDASARKAN SEKTOR
    // ==========================================

    const sectorCanvas = document.getElementById('sectorChart');

    if (sectorCanvas && typeof sectorLabels !== 'undefined') {

        const sectorPalette = [
            chartColors.green,
            chartColors.greenSoft,
            chartColors.greenLight,
            chartColors.yellow,
            chartColors.yellowLight,
            '#a8d9bd'
        ];

        const sectorBackgrounds = sectorLabels.map(
            (_, index) => sectorPalette[index % sectorPalette.length]
        );

        new Chart(sectorCanvas, {
            type: 'bar',

            data: {
                labels: sectorLabels,

                datasets: [{
                    label: 'Jumlah kasus',
                    data: sectorData,

                    backgroundColor: sectorBackgrounds,

                    borderRadius: 6,
                    borderSkipped: false,

                    barThickness: 19,
                    maxBarThickness: 25
                }]
            },

            options: {
                indexAxis: 'y',

                responsive: true,
                maintainAspectRatio: false,

                animation: {
                    duration: 1000,
                    easing: 'easeOutQuart'
                },

                plugins: {
                    legend: {
                        display: false
                    },

                    tooltip: {
                        ...tooltipStyle,

                        callbacks: {
                            label: function (context) {
                                return ' ' + context.parsed.x + ' kasus';
                            }
                        }
                    }
                },

                scales: {
                    x: {
                        beginAtZero: true,

                        border: {
                            display: false
                        },

                        grid: {
                            color: chartColors.grid,
                            drawTicks: false
                        },

                        ticks: {
                            precision: 0,
                            padding: 8,
                            font: {
                                size: 10
                            }
                        }
                    },

                    y: {
                        border: {
                            display: false
                        },

                        grid: {
                            display: false
                        },

                        ticks: {
                            font: {
                                size: 10
                            }
                        }
                    }
                }
            }
        });
    }

    // ==========================================
    // 4. HALAMAN ANALISIS RISIKO
    // ==========================================
    const riskData = window.riskAnalysisData;
    if (riskData && typeof Chart !== 'undefined') {
        const riskTooltip = { ...tooltipStyle };
        const makeBar = (id, labels, datasets, horizontal = true) => {
            const canvas = document.getElementById(id);
            if (!canvas || !labels.length) return;
            new Chart(canvas, {
                type: 'bar',
                data: { labels, datasets },
                options: {
                    indexAxis: horizontal ? 'y' : 'x',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: datasets.length > 1, position: 'bottom', labels: { usePointStyle: true, boxWidth: 7, font: { size: 10 } } }, tooltip: riskTooltip },
                    scales: {
                        x: { beginAtZero: true, stacked: false, border: { display: false }, grid: { color: chartColors.grid }, ticks: { precision: 0, font: { size: 9 } } },
                        y: { beginAtZero: true, border: { display: false }, grid: { display: !horizontal }, ticks: { precision: 0, font: { size: 9 } } }
                    }
                }
            });
        };

        const trendCanvas = document.getElementById('riskTrendChart');
        if (trendCanvas) new Chart(trendCanvas, {
            type: 'line',
            data: { labels: riskData.monthLabels, datasets: [{ label: 'Kasus', data: riskData.monthlyTotals, borderColor: chartColors.green, backgroundColor: 'rgba(7,134,91,.10)', fill: true, tension: .35, borderWidth: 2.5, pointRadius: 3, pointBackgroundColor: chartColors.green }] },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { ...riskTooltip, callbacks: { label: context => `${context.parsed.y} kasus` } } }, scales: { y: { beginAtZero: true, border: { display: false }, grid: { color: chartColors.grid }, ticks: { precision: 0 } }, x: { border: { display: false }, grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 6, font: { size: 9 } } } } }
        });

        const severityCanvasRisk = document.getElementById('riskSeverityChart');
        if (severityCanvasRisk) new Chart(severityCanvasRisk, {
            type: 'doughnut', data: { labels: riskData.severityLabels, datasets: [{ data: riskData.severityValues, backgroundColor: [chartColors.greenLight, chartColors.yellow, chartColors.red], borderColor: '#fff', borderWidth: 4, borderRadius: 4, spacing: 2 }] },
            options: { responsive: true, maintainAspectRatio: false, cutout: '68%', plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 16, font: { size: 10 } } }, tooltip: { ...riskTooltip, callbacks: { label: context => { const total = context.dataset.data.reduce((sum, n) => sum + Number(n), 0); const value = Number(context.raw); return `${context.label}: ${value} (${total ? (value / total * 100).toFixed(1) : 0}%)`; } } } } }
        });

        makeBar('riskSectorChart', riskData.sectorLabels, [
            { label: 'Semua kasus', data: riskData.sectorTotals, backgroundColor: chartColors.green, borderRadius: 5, borderSkipped: false },
            { label: 'Kasus berat', data: riskData.sectorSevere, backgroundColor: chartColors.yellow, borderRadius: 5, borderSkipped: false }
        ]);
        makeBar('riskRegionChart', riskData.regionLabels, [{ label: 'Kasus', data: riskData.regionTotals, backgroundColor: chartColors.green, borderRadius: 5, borderSkipped: false }]);
        makeBar('riskTypeChart', riskData.typeLabels, [{ label: 'Kasus', data: riskData.typeTotals, backgroundColor: chartColors.greenSoft, borderRadius: 5, borderSkipped: false }]);
    }

    const forecastData = window.k3TrendForecast;
    const forecastCanvas = document.getElementById('trendForecastChart');
    if (forecastData && forecastCanvas && typeof Chart !== 'undefined') {
        new Chart(forecastCanvas, {
            type: 'line',
            data: {
                labels: forecastData.labels,
                datasets: [
                    { label: 'Kasus aktual', data: forecastData.actual, borderColor: chartColors.green, backgroundColor: 'rgba(7,134,91,.09)', fill: true, tension: .25, borderWidth: 3, pointRadius: 3.5, pointHoverRadius: 6, pointBorderWidth: 2, pointBackgroundColor: '#fff', pointBorderColor: chartColors.green, spanGaps: false },
                    ...(forecastData.hasForecast ? [{ label: 'Baseline prediksi', data: forecastData.forecast, borderColor: chartColors.yellow, backgroundColor: 'transparent', borderDash: [7, 5], fill: false, tension: 0, borderWidth: 2.5, pointRadius: 5, pointHoverRadius: 7, pointStyle: 'triangle', pointBackgroundColor: '#fff', pointBorderColor: chartColors.yellow, pointBorderWidth: 2, spanGaps: true }] : [])
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                layout: { padding: { top: 8, right: 8, bottom: 0, left: 4 } },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        ...tooltipStyle,
                        mode: 'index',
                        intersect: false,
                        callbacks: { label: context => `${context.dataset.label}: ${context.parsed.y === null ? '—' : context.parsed.y + ' kasus'}` }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0, padding: 10, font: { size: 11 } },
                        grid: { color: 'rgba(31, 65, 49, .08)', drawTicks: false },
                        border: { display: false }
                    },
                    x: {
                        grid: { display: false },
                        border: { color: 'rgba(31, 65, 49, .12)' },
                        ticks: { autoSkip: true, maxTicksLimit: 12, maxRotation: 0, minRotation: 0, padding: 8, font: { size: 11 } }
                    }
                }
            }
        });
    }

});
