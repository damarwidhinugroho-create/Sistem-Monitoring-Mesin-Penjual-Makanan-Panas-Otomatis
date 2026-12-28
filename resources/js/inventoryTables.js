import { paginateList } from './utils/paginateList';

document.querySelectorAll('[data-paginated-list]').forEach((list) => {
    if (list.classList.contains('sales__products') || list.classList.contains('sales__transactions')) {
        return;
    }
    const rows = Array.from(list.querySelectorAll('[data-pagination-row]'));
    const configuredPageSize = Number(list.dataset.pageSize);
    const listPagination = paginateList({
        items: rows,
        controls: list.querySelector('[data-pagination-controls]'),
        count: list.querySelector('[data-pagination-count]'),
        pagination: list.querySelector('[data-pagination-nav]'),
        viewAllButton: list.querySelector('[data-pagination-view-all]'),
        itemLabel: list.dataset.itemLabel ?? 'item',
        pageSize: Number.isInteger(configuredPageSize) && configuredPageSize > 0 ? configuredPageSize : 6,
    });

    const stockSort = list.querySelector('[data-shelf-stock-filter]');
    const durationSort = list.querySelector('[data-shelf-duration-sort]');

    if (!stockSort || !durationSort || !listPagination) {
        return;
    }

    const tableBody = list.querySelector('.inventory__life-table tbody');
    const emptyRow = list.querySelector('[data-shelf-filter-empty]');
    const updateFilterUrl = () => {
        const url = new URL(window.location.href);

        [
            ['shelf_stock', stockSort.value],
            ['shelf_duration', durationSort.value],
        ].forEach(([key, value]) => {
            if (value === 'all') {
                url.searchParams.delete(key);
            } else {
                url.searchParams.set(key, value);
            }
        });

        window.history.replaceState({}, '', url);
    };

    const applyFilters = () => {
        const filteredRows = [...rows];

        const stockDirection = stockSort.value === 'ascending' ? 1 : stockSort.value === 'descending' ? -1 : 0;
        const durationDirection = durationSort.value === 'newest' ? -1 : durationSort.value === 'oldest' ? 1 : 0;

        const compareSlotCode = (leftCode, rightCode) => {
            const left = String(leftCode ?? '').trim().toUpperCase();
            const right = String(rightCode ?? '').trim().toUpperCase();
            const leftParts = left.match(/^([A-Z]+)(\d+)$/);
            const rightParts = right.match(/^([A-Z]+)(\d+)$/);

            if (leftParts && rightParts) {
                const prefixOrder = leftParts[1].localeCompare(rightParts[1]);
                if (prefixOrder !== 0) {
                    return prefixOrder;
                }
                return (Number(leftParts[2]) - Number(rightParts[2]))
                    || left.localeCompare(right, undefined, { numeric: true });
            }

            return left.localeCompare(right, undefined, { numeric: true });
        };

        if (stockDirection || durationDirection) {
            filteredRows.sort((left, right) => {
                if (stockDirection) {
                    const stockDifference = (
                        Number(left.dataset.stockQuantity) - Number(right.dataset.stockQuantity)
                    ) * stockDirection;
                    if (stockDifference !== 0) return stockDifference;
                }

                if (durationDirection) {
                    const leftTimestamp = Number(left.dataset.durationTimestamp);
                    const rightTimestamp = Number(right.dataset.durationTimestamp);
                    const leftMissing = !Number.isFinite(leftTimestamp) || leftTimestamp <= 0;
                    const rightMissing = !Number.isFinite(rightTimestamp) || rightTimestamp <= 0;

                    if (leftMissing !== rightMissing) {
                        return leftMissing ? 1 : -1;
                    }

                    return (leftTimestamp - rightTimestamp) * durationDirection;
                }

                return 0;
            });
        } else {
            filteredRows.sort((left, right) => compareSlotCode(left.dataset.slotCode, right.dataset.slotCode));
        }

        tableBody?.append(...filteredRows);
        listPagination.setItems(filteredRows);
        if (emptyRow) {
            emptyRow.hidden = filteredRows.length !== 0 || rows.length === 0;
        }
    };

    stockSort.addEventListener('change', applyFilters);
    durationSort.addEventListener('change', applyFilters);
    stockSort.addEventListener('change', updateFilterUrl);
    durationSort.addEventListener('change', updateFilterUrl);
    updateFilterUrl();
});
