import Chart from 'chart.js/auto';

const designTokens = getComputedStyle(document.documentElement);
const colors = {
    brand: designTokens.getPropertyValue('--chart-primary').trim(),
    bar: designTokens.getPropertyValue('--chart-bar').trim(),
    safe: designTokens.getPropertyValue('--safe').trim(),
    border: designTokens.getPropertyValue('--border-light').trim(),
    secondary: designTokens.getPropertyValue('--chart-secondary').trim(),
    muted: designTokens.getPropertyValue('--text-muted').trim(),
};

Chart.defaults.font.family = designTokens.getPropertyValue('--font-sans').trim();
Chart.defaults.font.size = 11;
Chart.defaults.color = colors.muted;
const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
Chart.defaults.animation = reduceMotion
    ? false
    : {
        duration: 650,
        easing: 'easeOutQuart',
    };

const charts = new Map();

function getBarBackground(data, highlightLatest) {
    if (!highlightLatest) {
        return colors.bar;
    }

    return data.map((_, index) => (
        index === data.length - 1 ? colors.brand : colors.bar
    ));
}

function formatCurrency(value) {
    return `Rp${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(value)}`;
}

function updateChartColors() {
    const theme = getComputedStyle(document.documentElement);

    colors.brand = theme.getPropertyValue('--chart-primary').trim();
    colors.bar = theme.getPropertyValue('--chart-bar').trim();
    colors.border = theme.getPropertyValue('--border-light').trim();
    colors.secondary = theme.getPropertyValue('--chart-secondary').trim();
    colors.muted = theme.getPropertyValue('--text-muted').trim();
    Chart.defaults.color = colors.muted;

    charts.forEach((chart) => {
        chart.data.datasets.forEach((dataset, index) => {
            const isBarChart = chart.config.type !== 'line';
            dataset.borderColor = index === 0
                ? (isBarChart ? colors.bar : colors.brand)
                : colors.secondary;
            dataset.backgroundColor = index === 0 && isBarChart
                ? getBarBackground(dataset.data, chart.canvas.dataset.chartHighlightLatest === 'true')
                : 'transparent';
        });

        chart.options.scales.x.border.color = colors.border;
        chart.options.scales.x.ticks.color = colors.muted;
        chart.options.scales.y.grid.color = colors.border;
        chart.update(reduceMotion ? 'none' : undefined);
    });

}

document.querySelectorAll('canvas[data-chart-type]').forEach((canvas) => {
    const labels = JSON.parse(canvas.dataset.chartLabels ?? '[]');
    const values = JSON.parse(canvas.dataset.chartValues ?? '[]');
    const secondary = JSON.parse(canvas.dataset.chartSecondary ?? '[]');
    const isLine = canvas.dataset.chartType === 'line';
    const maxValue = values.reduce((maximum, value) => Math.max(maximum, Number(value) || 0), 0);
    const highlightLatest = canvas.dataset.chartHighlightLatest === 'true';
    const primaryChartColor = isLine ? colors.brand : colors.bar;
    const datasets = [{
        data: values,
        borderColor: primaryChartColor,
        backgroundColor: isLine ? 'transparent' : getBarBackground(values, highlightLatest),
        borderWidth: isLine ? 2 : 1.5,
        pointRadius: isLine ? 2 : 0,
        pointHoverRadius: isLine ? 4 : 2,
        spanGaps: isLine,
        tension: 0.35,
        borderRadius: 0,
        categoryPercentage: 0.62,
        barPercentage: 0.72,
    }];

    if (secondary.length > 0) {
        datasets.push({
            data: secondary,
            borderColor: colors.secondary,
            backgroundColor: 'transparent',
            borderWidth: 1,
            pointRadius: 0,
            tension: 0,
            borderDash: [2, 3],
        });
    }

    const chart = new Chart(canvas, {
        type: canvas.dataset.chartType,
        data: { labels, datasets },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: reduceMotion
                ? false
                : {
                    duration: 450,
                    easing: 'easeOutQuart',
                },
            plugins: {
                legend: { display: false },
                tooltip: {
                    enabled: true,
                    mode: isLine ? 'index' : 'nearest',
                    intersect: true,
                    backgroundColor: 'rgba(28, 41, 33, 0.92)',
                    titleColor: '#FFFFFF',
                    bodyColor: '#FFFFFF',
                    borderColor: 'rgba(255, 255, 255, 0.14)',
                    borderWidth: 1,
                    padding: 10,
                    cornerRadius: 8,
                    displayColors: false,
                    callbacks: canvas.dataset.chartValueFormat === 'currency'
                        ? {
                            label: (context) => `Total pendapatan: ${formatCurrency(context.parsed.y ?? 0)}`,
                        }
                        : canvas.dataset.chartValueFormat === 'temperature'
                            ? {
                                label: (context) => `${Number(context.parsed.y).toLocaleString('id-ID', {
                                    minimumFractionDigits: 1,
                                    maximumFractionDigits: 1,
                                })} °C`,
                            }
                        : undefined,
                    animation: false,
                },
            },
            scales: {
                x: {
                    grid: { display: false },
                    border: { color: colors.border },
                    ticks: { color: colors.muted, maxRotation: 0, font: { size: 12 } },
                },
                y: {
                    beginAtZero: !isLine,
                    grid: { color: colors.border, drawTicks: false },
                    border: { display: false },
                    ticks: {
                        display: true,
                        count: isLine ? 4 : undefined,
                        autoSkip: true,
                        maxTicksLimit: 5,
                        precision: 0,
                        stepSize: !isLine && maxValue <= 1 ? 1 : undefined,
                        color: colors.muted,
                        font: { size: 12 },
                        callback: canvas.dataset.chartValueFormat === 'temperature'
                            ? (value) => `${Number(value).toLocaleString('id-ID', { maximumFractionDigits: 1 })} °C`
                            : canvas.dataset.chartValueFormat === 'currency'
                                ? (value) => formatCurrency(value)
                                : undefined,
                    },
                },
            },
        },
    });

    charts.set(canvas.id, chart);
    window.operatorCharts = window.operatorCharts ?? new WeakMap();
    window.operatorCharts.set(canvas, chart);
    if ('ResizeObserver' in window) {
        let lastWidth = 0;
        let lastHeight = 0;
        const container = canvas.closest('.chart-card__plot') ?? canvas.parentElement;
        const observer = new ResizeObserver((entries) => {
            const rect = entries[0]?.contentRect;
            if (!rect) return;
            const width = Math.round(rect.width);
            const height = Math.round(rect.height);
            if (width === lastWidth && height === lastHeight) return;
            lastWidth = width;
            lastHeight = height;
            chart.resize();
        });
        if (container) {
            observer.observe(container);
        }
    }
});

updateChartColors();

const temperatureRefresh = document.querySelector('[data-temperature-refresh-url]');

if (temperatureRefresh) {
    const temperatureCard = temperatureRefresh.querySelector('[data-temperature-reading]');
    const temperatureCanvas = document.getElementById('dashboard-temperature-chart');
    const temperatureChart = temperatureCanvas ? charts.get(temperatureCanvas.id) : null;
    const refreshInterval = Number(temperatureRefresh.dataset.temperatureRefreshInterval);
    const dashboardClock = document.querySelector('[data-dashboard-clock]');
    const temperatureAlert = temperatureRefresh.querySelector('[data-temperature-alert]');
    const fullDateFormatter = new Intl.DateTimeFormat('id-ID', {
        weekday: 'long',
        day: '2-digit',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
        timeZone: 'Asia/Jakarta',
    });
    let refreshInProgress = false;
    let currentAbortController = null;
    let temperatureIsStale = temperatureCard?.dataset.temperatureIsStale === 'true';
    let lastTemperatureRecordedAt = temperatureCard?.dataset.temperatureLastReading ?? '';

    const dateParts = (formatter, date) => Object.fromEntries(
        formatter.formatToParts(date).map(({ type, value }) => [type, value]),
    );

    const updateDashboardClock = () => {
        const now = new Date();
        const fullDate = dateParts(fullDateFormatter, now);

        if (dashboardClock) {
            dashboardClock.dateTime = now.toISOString();
            dashboardClock.textContent = `Waktu saat ini ${fullDate.weekday}, ${fullDate.day} ${fullDate.month} ${fullDate.year} · ${fullDate.hour}.${fullDate.minute} WIB`;
        }
    };

    const updateTemperatureMeta = () => {
        if (!temperatureCard) {
            return;
        }

        const detail = temperatureCard.querySelector('.stat-card__detail');
        let meta = detail?.querySelector('.stat-card__detail-meta');

        if (detail) {
            if (!meta) {
                meta = document.createElement('span');
                meta.className = 'stat-card__detail-meta';
                detail.append(meta);
            }

            meta.textContent = [
                temperatureCard.dataset.temperatureDeviceId,
                lastTemperatureRecordedAt || 'Belum ada data sensor',
            ].filter(Boolean).join(' · ');
        }
    };

    updateDashboardClock();
    updateTemperatureMeta();
    window.setInterval(updateDashboardClock, 1000);

    const refreshTemperature = async () => {
        if (refreshInProgress || document.hidden) {
            return;
        }

        refreshInProgress = true;
        const abortController = new AbortController();
        currentAbortController = abortController;
        let timedOut = false;
        const timeoutId = window.setTimeout(() => {
            timedOut = true;
            abortController.abort();
        }, 3500);

        try {
            const response = await fetch(temperatureRefresh.dataset.temperatureRefreshUrl, {
                cache: 'no-store',
                headers: { Accept: 'application/json' },
                signal: abortController.signal,
            });

            if (!response.ok) {
                throw new Error(`Pembaruan suhu gagal (${response.status}).`);
            }

            const temperature = await response.json();
            const hasReading = temperature.value !== null && Number.isFinite(Number(temperature.value));

            if (temperatureCard) {
                const value = temperatureCard.querySelector('.stat-card__value');
                const detail = temperatureCard.querySelector('.stat-card__detail');
                const status = detail?.querySelector('span:not(.stat-card__detail-meta)');

                if (value) {
                    value.textContent = hasReading
                        ? `${Number(temperature.value).toLocaleString('id-ID', {
                            minimumFractionDigits: 1,
                            maximumFractionDigits: 1,
                        })} °C`
                        : '—';
                }
                if (status) {
                    status.textContent = temperature.status;
                }
                temperatureCard.dataset.temperatureDeviceId = temperature.device_id ?? '';
                temperatureIsStale = temperature.is_stale === true;
                lastTemperatureRecordedAt = temperature.recorded_at ?? '';
                temperatureCard.dataset.temperatureIsStale = String(temperatureIsStale);
                temperatureCard.dataset.temperatureLastReading = lastTemperatureRecordedAt;
                updateTemperatureMeta();
            }

            const emptyMessage = temperatureRefresh.querySelector('[data-temperature-empty]');
            if (emptyMessage) {
                emptyMessage.hidden = Boolean(temperature.recorded_at);
            }

            if (temperatureAlert) {
                temperatureAlert.hidden = !temperatureIsStale;
            }

            if (temperatureChart && Array.isArray(temperature.chart?.labels) && Array.isArray(temperature.chart?.values)) {
                temperatureCanvas.dataset.chartLabels = JSON.stringify(temperature.chart.labels);
                temperatureCanvas.dataset.chartValues = JSON.stringify(temperature.chart.values);
                temperatureChart.data.labels = temperature.chart.labels;
                temperatureChart.data.datasets[0].data = temperature.chart.values;
                temperatureChart.update(reduceMotion ? 'none' : undefined);
            }
        } catch (error) {
            if (!(error instanceof DOMException && error.name === 'AbortError' && !timedOut)) {
                console.error('Gagal memperbarui data suhu perangkat IoT.', error);
            }
        } finally {
            window.clearTimeout(timeoutId);
            currentAbortController = null;
            refreshInProgress = false;
        }
    };

    const pollingInterval = Math.max(Number.isFinite(refreshInterval) ? refreshInterval : 0, 15000);
    if (pollingInterval > 0) {
        window.setInterval(refreshTemperature, pollingInterval);
    }
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            refreshTemperature();
        }
    });
    window.addEventListener('pagehide', () => {
        currentAbortController?.abort();
    }, { once: true });
}

document.querySelectorAll('[data-chart-period]').forEach((button) => {
    button.addEventListener('click', () => {
        const chartCard = button.closest('.chart-card');
        const canvas = chartCard?.querySelector('canvas');
        const chart = canvas ? charts.get(canvas.id) : null;

        if (!chart || !canvas) {
            return;
        }

        const useDailyData = button.dataset.chartPeriod === 'Hari';
        const alternateLabels = JSON.parse(canvas.dataset.chartAltLabels ?? '[]');
        const alternateValues = JSON.parse(canvas.dataset.chartAltValues ?? '[]');
        chart.data.labels = useDailyData ? alternateLabels : JSON.parse(canvas.dataset.chartLabels ?? '[]');
        chart.data.datasets[0].data = useDailyData ? alternateValues : JSON.parse(canvas.dataset.chartValues ?? '[]');
        chart.update(reduceMotion ? 'none' : undefined);

        chartCard.querySelectorAll('[data-chart-period]').forEach((control) => {
            control.classList.toggle('chart-card__control--active', control === button);
        });
    });
});

document.querySelectorAll('[data-dashboard-chart-period]').forEach((select) => {
    let salesAbortController = null;

    const resolveChart = () => {
        const targetId = select.dataset.chartTarget;
        const canvas = targetId ? document.getElementById(targetId) : null;
        if (!canvas) {
            return null;
        }

        const existing = charts.get(targetId) ?? Chart.getChart(canvas);
        if (existing) {
            charts.set(targetId, existing);
            return existing;
        }

        return null;
    };

    const applySeries = (chart, mode, labels, values, totalText) => {
        const panel = select.closest('.dashboard__panel');
        const summaryLabel = panel?.querySelector('[data-dashboard-sales-label]');
        const summaryTotal = panel?.querySelector('[data-dashboard-sales-total]');
        const selectedOption = Array.from(select.options).find((option) => option.value === mode) ?? select.selectedOptions[0];
        const canvas = chart?.canvas;
        if (!chart || !canvas || !canvas.isConnected) {
            return;
        }
        const useDailyData = mode === 'day';
        const safeLabels = Array.isArray(labels) ? [...labels] : [];
        const safeValues = Array.isArray(values) ? values.map((value) => Number(value) || 0) : [];
        const nextMaxValue = safeValues.reduce((maximum, value) => Math.max(maximum, value), 0);

        try {
            chart.stop();
            chart.setActiveElements?.([]);
            chart.tooltip?.setActiveElements?.([], { x: 0, y: 0 });
            chart.data.labels = safeLabels;
            chart.data.datasets[0].data = safeValues;
            chart.data.datasets[0].backgroundColor = getBarBackground(
                safeValues,
                canvas.dataset.chartHighlightLatest === 'true',
            );
            chart.options.animation = false;
            if (chart.options?.hover) {
                chart.options.hover.animationDuration = 0;
            }
            if (chart.options?.plugins?.tooltip) {
                chart.options.plugins.tooltip.enabled = true;
                chart.options.plugins.tooltip.animation = false;
                chart.options.plugins.tooltip.intersect = true;
                chart.options.plugins.tooltip.mode = 'nearest';
            }

            if (chart.options?.scales?.x) {
                chart.options.scales.x.type = 'category';
            }
            if (chart.options?.scales?.y) {
                chart.options.scales.y.suggestedMax = nextMaxValue > 0 ? undefined : 1;
                if (chart.options.scales.y.ticks && chart.config.type !== 'line') {
                    chart.options.scales.y.ticks.stepSize = nextMaxValue <= 1 ? 1 : undefined;
                }
            }

            chart.update('none');
        } catch (error) {
            console.error('Gagal memperbarui grafik pendapatan.', error);
        }

        if (summaryLabel && selectedOption?.dataset.summaryLabel) {
            summaryLabel.textContent = selectedOption.dataset.summaryLabel;
        }
        if (summaryTotal && totalText) {
            summaryTotal.textContent = totalText;
        }

        canvas.setAttribute(
            'aria-label',
            useDailyData
                ? 'Grafik pendapatan harian, hari ini sampai 5 hari ke belakang'
                : 'Grafik pendapatan lima jam terakhir',
        );
    };

    const applyFromDataset = (chart, mode) => {
        const canvas = chart.canvas;
        const useDailyData = mode === 'day';
        const option = Array.from(select.options).find((item) => item.value === mode);
        const labels = JSON.parse(useDailyData
            ? canvas.dataset.chartAltLabels ?? '[]'
            : canvas.dataset.chartLabels ?? '[]');
        const values = JSON.parse(useDailyData
            ? canvas.dataset.chartAltValues ?? '[]'
            : canvas.dataset.chartValues ?? '[]');

        applySeries(chart, mode, labels, values, option?.dataset.total ?? '');
    };

    const refreshAndApply = async () => {
        const chart = resolveChart();
        if (!chart) {
            return;
        }

        const mode = select.value === 'day' ? 'day' : 'hour';
        applyFromDataset(chart, mode);

        const refreshUrl = select.dataset.salesRefreshUrl;
        if (!refreshUrl) {
            return;
        }

        salesAbortController?.abort();
        const abortController = new AbortController();
        salesAbortController = abortController;

        try {
            const response = await fetch(refreshUrl, {
                cache: 'no-store',
                headers: { Accept: 'application/json' },
                signal: abortController.signal,
            });

            if (!response.ok) {
                return;
            }

            const payload = await response.json();
            const sales = payload?.sales;
            if (!sales?.hour || !sales?.day) {
                return;
            }

            const canvas = chart.canvas;
            canvas.dataset.chartLabels = JSON.stringify(sales.hour.labels ?? []);
            canvas.dataset.chartValues = JSON.stringify(sales.hour.values ?? []);
            canvas.dataset.chartAltLabels = JSON.stringify(sales.day.labels ?? []);
            canvas.dataset.chartAltValues = JSON.stringify(sales.day.values ?? []);

            const hourTotal = formatCurrency(Number(sales.hour.total) || 0);
            const dayTotal = formatCurrency(Number(sales.day.total) || 0);

            Array.from(select.options).forEach((option) => {
                if (option.value === 'hour') {
                    option.dataset.total = hourTotal;
                } else if (option.value === 'day') {
                    option.dataset.total = dayTotal;
                }
            });

            if (select.value === mode) {
                const activeSeries = mode === 'day' ? sales.day : sales.hour;
                const activeTotal = mode === 'day' ? dayTotal : hourTotal;
                applySeries(chart, mode, activeSeries.labels, activeSeries.values, activeTotal);
            }
        } catch (error) {
            if (!(error instanceof DOMException && error.name === 'AbortError')) {
                console.error('Gagal memperbarui data grafik pendapatan.', error);
            }
        } finally {
            if (salesAbortController === abortController) {
                salesAbortController = null;
            }
        }
    };

    select.addEventListener('change', refreshAndApply);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            refreshAndApply();
        }
    });
    window.addEventListener('pagehide', () => {
        salesAbortController?.abort();
    }, { once: true });
});

