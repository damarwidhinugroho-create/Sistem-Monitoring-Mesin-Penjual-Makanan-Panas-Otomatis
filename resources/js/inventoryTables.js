import { paginateList } from './utils/paginateList';

export function filterRestockEntries(entries, date) {
    if (!date) {
        return entries;
    }

    return entries.filter((entry) => entry.dataset.restockDateValue?.startsWith(date));
}

document.querySelectorAll('[data-paginated-list]').forEach((list) => {
    const rows = Array.from(list.querySelectorAll('[data-pagination-row]'));
    const configuredPageSize = Number(list.dataset.pageSize);
    const pager = paginateList({
        items: rows,
        controls: list.querySelector('[data-pagination-controls]'),
        count: list.querySelector('[data-pagination-count]'),
        pagination: list.querySelector('[data-pagination-nav]'),
        viewAllButton: list.querySelector('[data-pagination-view-all]'),
        itemLabel: list.dataset.itemLabel ?? 'item',
        pageSize: Number.isInteger(configuredPageSize) && configuredPageSize > 0 ? configuredPageSize : 6,
    });

    const originalRows = [...rows];
    const durationMinutes = (element) => {
        const values = [element.dataset.remaining, element.dataset.duration]
            .filter((value) => value && value !== '—')
            .join(' ');
        const numbers = values.match(/\d+(?:[.,]\d+)?/g)?.map((value) => Number(value.replace(',', '.'))) ?? [];
        if (values.includes('hari') || values.includes('day')) {
            return (numbers[0] ?? 0) * 1440;
        }
        if (values.includes('jam') || values.includes('hour')) {
            return (numbers[0] ?? 0) * 60;
        }
        if (values.includes('menit') || values.includes('minute')) {
            return numbers[0] ?? 0;
        }
        return 0;
    };

    const stockSortSelect = list.closest('.inventory__life')?.querySelector('[data-inventory-sort="life-stock"]');
    const durationSortSelect = list.closest('.inventory__life')?.querySelector('[data-inventory-sort="life-duration"]');

    const applyLifeSort = (sortSelect) => {
        if (!sortSelect) return;

        const orderedRows = sortSelect.value === 'all'
            ? [...originalRows]
            : [...rows].sort((left, right) => {
                if (sortSelect.dataset.inventorySort === 'life-duration') {
                    if (sortSelect.value === 'low') {
                        return durationMinutes(left) - durationMinutes(right);
                    }
                    return durationMinutes(right) - durationMinutes(left);
                }

                if (sortSelect.value === 'low') {
                    return Number(left.dataset.stock) - Number(right.dataset.stock);
                }
                return Number(right.dataset.stock) - Number(left.dataset.stock);
            });

        rows.splice(0, rows.length, ...orderedRows);
        orderedRows.forEach((row) => row.parentElement?.append(row));
        pager?.render();
    };

    stockSortSelect?.addEventListener('change', () => applyLifeSort(stockSortSelect));
    durationSortSelect?.addEventListener('change', () => applyLifeSort(durationSortSelect));

    const dateInput = list.closest('.restock')?.querySelector('[data-restock-date]');
    if (dateInput) {
        dateInput.addEventListener('change', () => {
            if (dateInput.value && dateInput.value > dateInput.max) {
                dateInput.value = dateInput.max;
            }

            const filteredRows = filterRestockEntries(originalRows, dateInput.value);
            pager?.setItems(filteredRows);
            const emptyRow = list.querySelector('[data-restock-empty]');
            if (emptyRow) {
                emptyRow.hidden = filteredRows.length > 0;
                if (filteredRows.length === 0) {
                    emptyRow.closest('tbody')?.append(emptyRow);
                }
            }
        });
    }
});
