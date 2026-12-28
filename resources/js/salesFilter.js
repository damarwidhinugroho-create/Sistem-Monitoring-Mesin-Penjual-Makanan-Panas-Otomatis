import Chart from 'chart.js/auto';
import { paginateList } from './utils/paginateList';

const root = document.querySelector('[data-sales-period-filter]');

if (root) {
    const periodData = window.operatorSalesPeriods ?? {};
    const productSection = document.querySelector('.sales__products');
    const productTableBody = document.querySelector('.sales__product-table tbody');
    const wasteSortSelect = productSection?.querySelector('[data-sales-waste-sort]');
    const productPageSize = Math.max(1, Number(productSection?.dataset.pageSize) || 5);
    const productPagination = productSection
        ? paginateList({
            items: Array.from(productSection.querySelectorAll('[data-pagination-row]')),
            controls: productSection.querySelector('[data-pagination-controls]'),
            count: productSection.querySelector('[data-pagination-count]'),
            pagination: productSection.querySelector('[data-pagination-nav]'),
            itemLabel: productSection.dataset.itemLabel ?? 'produk',
            pageSize: productPageSize,
        })
        : null;

    const sortProductRows = (rows) => {
        const mode = wasteSortSelect?.value ?? 'newest';
        const sorted = [...rows];

        sorted.sort((left, right) => {
            const leftWaste = Number(left.dataset.wasteRate) || 0;
            const rightWaste = Number(right.dataset.wasteRate) || 0;
            const leftTime = Number(left.dataset.latestTimestamp) || 0;
            const rightTime = Number(right.dataset.latestTimestamp) || 0;

            if (mode === 'waste_desc') {
                return (rightWaste - leftWaste) || (rightTime - leftTime);
            }
            if (mode === 'waste_asc') {
                return (leftWaste - rightWaste) || (rightTime - leftTime);
            }
            return rightTime - leftTime;
        });

        return sorted;
    };

    if (wasteSortSelect && productTableBody && productPagination) {
        wasteSortSelect.addEventListener('change', () => {
            const rows = Array.from(productTableBody.querySelectorAll('[data-pagination-row]'));
            if (rows.length === 0) {
                return;
            }
            const sortedRows = sortProductRows(rows);
            productTableBody.append(...sortedRows);
            productPagination.setItems(sortedRows);
        });
    }

    const transactionSection = document.querySelector('.sales__transactions');
    const transactionTableBody = document.querySelector('.sales__transaction-table tbody');
    const transactionPageSize = Math.max(1, Number(transactionSection?.dataset.pageSize) || 6);
    const transactionPagination = transactionSection
        ? paginateList({
            items: Array.from(transactionSection.querySelectorAll('[data-pagination-row]')),
            controls: transactionSection.querySelector('[data-pagination-controls]'),
            count: transactionSection.querySelector('[data-pagination-count]'),
            pagination: transactionSection.querySelector('[data-pagination-nav]'),
            viewAllButton: transactionSection.querySelector('[data-pagination-view-all]'),
            itemLabel: transactionSection.dataset.itemLabel ?? 'transaksi',
            pageSize: transactionPageSize,
        })
        : null;
    const chartCanvas = document.querySelector('[data-sales-chart]');
    const chartEmpty = document.querySelector('[data-sales-chart-empty]');

    const setMetric = (key, value, detail) => {
        const card = document.querySelector(`[data-sales-metric="${key}"]`);
        const valueElement = card?.querySelector('.stat-card__value');
        let detailContainer = card?.querySelector('.stat-card__detail');

        if (valueElement) {
            valueElement.textContent = value;
        }

        if (detail === null) {
            if (detailContainer) {
                detailContainer.hidden = true;
            }
            return;
        }

        if (!detailContainer && card) {
            detailContainer = document.createElement('small');
            detailContainer.className = 'stat-card__detail';
            card.append(detailContainer);
        }

        if (detailContainer) {
            detailContainer.hidden = false;
            detailContainer.replaceChildren();
            const detailElement = document.createElement('span');
            detailElement.textContent = detail;
            detailContainer.append(detailElement);
        }
    };

    const makeRow = (values, rightAligned = false, isSimulation = false) => {
        const row = document.createElement('tr');

        values.forEach((value, index) => {
            const cell = document.createElement('td');
            cell.textContent = value;

            if (rightAligned && index === values.length - 1) {
                cell.classList.add('data-table__right');
            }

            if (isSimulation && index === 1) {
                const badge = document.createElement('span');
                badge.className = 'badge badge--warning sales__simulation-badge';
                badge.textContent = 'Simulasi';
                cell.append(badge);
            }

            row.append(cell);
        });

        return row;
    };

    const renderEmpty = (tableBody, columnCount, message) => {
        if (!tableBody) {
            return;
        }

        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.className = 'sales__table-empty';
        cell.colSpan = columnCount;
        cell.textContent = message;
        row.append(cell);
        tableBody.replaceChildren(row);
    };

    const renderPeriod = (period) => {
        const data = periodData[period];

        if (!data) {
            return;
        }

        const metrics = data.metrics ?? {};
        const transactionCount = metrics.transaction_count;
        const totalRevenue = metrics.total_revenue;
        const wastePercentage = metrics.waste_percentage;

        setMetric(
            'transaction_count',
            transactionCount === null ? '0' : new Intl.NumberFormat('id-ID').format(transactionCount),
            transactionCount === null ? 'Data tidak ada/belum tersedia.' : null,
        );
        setMetric(
            'total_revenue',
            totalRevenue === null ? 'Rp0' : `Rp${new Intl.NumberFormat('id-ID').format(totalRevenue)}`,
            totalRevenue === null ? 'Data tidak ada/belum tersedia.' : null,
        );
        setMetric(
            'waste_percentage',
            wastePercentage === null ? '0%' : `${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 }).format(wastePercentage)}%`,
            wastePercentage === null ? 'Data tidak ada/belum tersedia.' : 'Berdasarkan data qty terbuang.',
        );

        const chartData = data.chart ?? { labels: [], values: [] };
        const hasChartData = chartData.values.length > 0;

        if (chartCanvas) {
            chartCanvas.hidden = !hasChartData;
        }
        if (chartEmpty) {
            chartEmpty.hidden = hasChartData;
        }

        if (hasChartData && chartCanvas) {
            const chart = window.operatorCharts?.get(chartCanvas) ?? Chart.getChart(chartCanvas);

            if (chart) {
                const safeLabels = Array.isArray(chartData.labels) ? [...chartData.labels] : [];
                const safeValues = Array.isArray(chartData.values)
                    ? chartData.values.map((value) => Number(value) || 0)
                    : [];
                const maxValue = safeValues.reduce((maximum, value) => Math.max(maximum, value), 0);

                chartCanvas.dataset.chartLabels = JSON.stringify(safeLabels);
                chartCanvas.dataset.chartValues = JSON.stringify(safeValues);

                try {
                    chart.stop();
                    chart.setActiveElements?.([]);
                    chart.tooltip?.setActiveElements?.([], { x: 0, y: 0 });
                    chart.data.labels = safeLabels;
                    chart.data.datasets[0].data = safeValues;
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
                        chart.options.scales.y.suggestedMax = maxValue > 0 ? undefined : 1;
                        if (chart.options.scales.y.ticks) {
                            chart.options.scales.y.ticks.stepSize = maxValue <= 1 ? 1 : undefined;
                        }
                    }
                    chart.update('none');
                } catch (error) {
                    console.error('Gagal memperbarui grafik penjualan.', error);
                }
            }
        }

        const products = data.product_performance ?? [];

        if (productTableBody) {
            productTableBody.replaceChildren();

            if (products.length === 0) {
                renderEmpty(productTableBody, 5, 'Data tidak ada/belum tersedia.');
                productPagination?.setItems([]);
            } else {
                const productRows = products.map((product) => {
                    const row = makeRow([
                        product.product ?? '-',
                        product.sold ?? '-',
                        product.total_products ?? '-',
                        product.wasted ?? '-',
                        product.waste_rate ?? '-',
                    ]);
                    row.dataset.paginationRow = '';
                    row.dataset.wasteRate = String(product.waste_rate_value ?? 0);
                    row.dataset.latestTimestamp = String(product.latest_timestamp ?? 0);
                    return row;
                });
                const sortedRows = sortProductRows(productRows);
                productTableBody.append(...sortedRows);
                productPagination?.setItems(sortedRows);
            }
        }

        const transactions = data.transactions ?? [];

        if (transactionTableBody) {
            transactionTableBody.replaceChildren();

            if (transactions.length === 0) {
                renderEmpty(transactionTableBody, 4, 'Data tidak ada/belum tersedia.');
                transactionPagination?.setItems([]);
            } else {
                const transactionRows = transactions.map((transaction) => {
                    const row = makeRow([
                        transaction.time ?? '-',
                        transaction.product ?? '-',
                        transaction.unit_price ?? '-',
                        transaction.amount ?? '-',
                    ], true, transaction.is_simulated === true);
                    row.dataset.paginationRow = '';
                    transactionTableBody.append(row);
                    return row;
                });
                transactionPagination?.setItems(transactionRows);
            }
        }

        root.querySelectorAll('[data-sales-period]').forEach((button) => {
            const active = button.dataset.salesPeriod === period;
            button.classList.toggle('chart-card__control--active', active);

            if (active) {
                button.setAttribute('aria-current', 'page');
            } else {
                button.removeAttribute('aria-current');
            }
        });

        const url = new URL(window.location.href);
        url.searchParams.set('period', period);
        window.history.replaceState({}, '', url);
    };

    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-sales-period]');

        if (!button) {
            return;
        }

        event.preventDefault();
        if (button.getAttribute('aria-current') === 'page') {
            return;
        }
        renderPeriod(button.dataset.salesPeriod);
    });
}
