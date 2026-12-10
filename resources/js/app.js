import './bootstrap';
import Chart from 'chart.js/auto';
import './periodPicker';
import './customSelect';
import './pageNavigation';
import './dashboardSkeleton';
import './riwayatAlert';
import './salesFilter';
import './laporanPenjualan';
import './inventorySlots';
import './inventoryTables';
import './interactions';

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
                    duration: 650,
                    easing: 'easeOutQuart',
                },
            plugins: {
                legend: { display: false },
                tooltip: {
                    enabled: true,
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
                            label: (context) => formatCurrency(context.parsed.y),
                        }
                        : canvas.dataset.chartValueFormat === 'temperature'
                            ? {
                                label: (context) => `${Number(context.parsed.y).toLocaleString('id-ID', {
                                    minimumFractionDigits: 1,
                                    maximumFractionDigits: 1,
                                })} °C`,
                            }
                        : undefined,
                    animation: reduceMotion ? false : { duration: 180 },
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
    if ('ResizeObserver' in window) {
        const observer = new ResizeObserver(() => chart.resize());
        observer.observe(canvas.closest('.chart-card__plot') ?? canvas.parentElement);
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

        try {
            const response = await fetch(temperatureRefresh.dataset.temperatureRefreshUrl, {
                cache: 'no-store',
                headers: { Accept: 'application/json' },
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
            console.error('Gagal memperbarui data suhu perangkat IoT.', error);
        } finally {
            refreshInProgress = false;
        }
    };

    if (Number.isFinite(refreshInterval) && refreshInterval > 0) {
        window.setInterval(refreshTemperature, refreshInterval);
    }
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
    select.addEventListener('change', () => {
        const chart = charts.get(select.dataset.chartTarget);
        const selectedOption = select.selectedOptions[0];
        const panel = select.closest('.dashboard__panel');

        if (!chart || !selectedOption || !panel) {
            return;
        }

        const canvas = chart.canvas;
        const useWeeklyData = select.value === 'week';
        const labels = JSON.parse(useWeeklyData
            ? canvas.dataset.chartAltLabels ?? '[]'
            : canvas.dataset.chartLabels ?? '[]');
        const values = JSON.parse(useWeeklyData
            ? canvas.dataset.chartAltValues ?? '[]'
            : canvas.dataset.chartValues ?? '[]');

        chart.data.labels = labels;
        chart.data.datasets[0].data = values;
        chart.data.datasets[0].backgroundColor = getBarBackground(
            values,
            canvas.dataset.chartHighlightLatest === 'true',
        );
        chart.update(reduceMotion ? 'none' : undefined);

        panel.querySelector('[data-dashboard-sales-total]').textContent = selectedOption.dataset.total;
        panel.querySelector('[data-dashboard-sales-change]').textContent = selectedOption.dataset.change;
        panel.querySelector('[data-dashboard-sales-comparison]').textContent = selectedOption.dataset.comparison;
        canvas.setAttribute(
            'aria-label',
            useWeeklyData ? 'Grafik penjualan simulasi 7 hari terakhir' : 'Grafik penjualan simulasi per jam',
        );
    });
});

document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.passwordToggle);
        if (!input) {
            return;
        }
        const visible = input.type === 'text';
        input.type = visible ? 'password' : 'text';
        button.classList.add('is-changing');
        window.setTimeout(() => {
            button.textContent = visible ? 'LIHAT' : 'HIDE';
            button.classList.remove('is-changing');
        }, window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 90);
        button.setAttribute('aria-label', visible ? 'Lihat password' : 'Sembunyikan password');
        button.setAttribute('aria-pressed', String(!visible));
        input.focus();
    });
});

const slotDialog = document.querySelector('[data-slot-dialog]');

if (slotDialog) {
    const slotForm = slotDialog.querySelector('[data-slot-form]');
    const slotTitle = slotDialog.querySelector('[data-slot-dialog-title]');
    const slotId = slotDialog.querySelector('[data-slot-id]');
    const slotProduct = slotDialog.querySelector('[data-slot-product]');
    const slotPrice = slotDialog.querySelector('[data-slot-price]');
    const stockInput = slotDialog.querySelector('[name="stock"]');

    document.querySelectorAll('[data-open-slot]').forEach((button) => {
        button.addEventListener('click', () => {
            if (!slotForm || !slotTitle || !slotId || !slotProduct || !slotPrice || !stockInput) {
                return;
            }

            slotForm.action = button.dataset.updateUrl;
            slotTitle.textContent = 'Edit Stok';
            slotId.textContent = button.dataset.openSlot;
            slotProduct.textContent = button.dataset.slotProduct;
            slotPrice.textContent = button.dataset.slotPrice;
            stockInput.value = button.dataset.slotStock;
            stockInput.max = button.dataset.slotCapacity;
            slotDialog.showModal();
        });
    });

    slotDialog.querySelectorAll('[data-close-slot]').forEach((button) => {
        button.addEventListener('click', () => slotDialog.close());
    });

    slotDialog.addEventListener('click', (event) => {
        if (event.target === slotDialog) {
            slotDialog.close();
        }
    });
}
