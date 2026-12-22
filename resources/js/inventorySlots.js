import { paginateList } from './utils/paginateList';

const slotGrid = document.querySelector('.inventory__slot-grid');

if (slotGrid) {
    const cards = Array.from(slotGrid.querySelectorAll('[data-slot-card]'));
    const slotPagination = paginateList({
        items: cards,
        controls: document.querySelector('[data-slot-controls]'),
        count: document.querySelector('[data-slot-count]'),
        pagination: document.querySelector('[data-slot-pagination]'),
        viewAllButton: document.querySelector('[data-slot-view-all]'),
        itemLabel: 'slot',
    });
    const stockSort = document.querySelector('[data-slot-stock-sort]');
    const emptyMessage = slotGrid.querySelector('[data-slot-filter-empty]');

    if (stockSort && slotPagination) {
        const applyStockSort = () => {
            const sortedCards = [...cards];
            const direction = stockSort.value === 'ascending' ? 1 : stockSort.value === 'descending' ? -1 : 0;

            if (direction) {
                sortedCards.sort((left, right) => (
                    (Number(left.dataset.slotStockQuantity) - Number(right.dataset.slotStockQuantity)) * direction
                ));
            }

            slotGrid.append(...sortedCards);
            slotPagination.setItems(sortedCards);
            if (emptyMessage) {
                emptyMessage.hidden = sortedCards.length !== 0 || cards.length === 0;
            }
        };

        stockSort.addEventListener('change', applyStockSort);
    }
}

const slotDialog = document.querySelector('[data-slot-dialog]');

if (slotDialog) {
    const slotForm = slotDialog.querySelector('[data-slot-form]');
    const slotTitle = slotDialog.querySelector('[data-slot-dialog-title]');
    const slotId = slotDialog.querySelector('[data-slot-id]');
    const slotProduct = slotDialog.querySelector('[data-slot-product]');
    const slotPrice = slotDialog.querySelector('[data-slot-price]');
    const restockButton = slotDialog.querySelector('[data-open-restock-confirm]');
    const restockConfirmDialog = document.querySelector('[data-restock-confirm-dialog]');
    const restockConfirmForm = restockConfirmDialog?.querySelector('[data-restock-confirm-form]');
    const restockSubmitButton = restockConfirmDialog?.querySelector('[data-restock-submit]');
    const restockCancelButtons = restockConfirmDialog
        ? Array.from(restockConfirmDialog.querySelectorAll('[data-close-restock-confirm]'))
        : [];
    const defaultSubmitLabel = restockSubmitButton?.textContent.trim() || 'Restok';
    let restockUrl = '';
    let restockSubmitting = false;

    const setRestockBusy = (busy) => {
        restockSubmitting = busy;
        if (restockSubmitButton) {
            restockSubmitButton.disabled = busy;
            restockSubmitButton.setAttribute('aria-busy', String(busy));
            restockSubmitButton.textContent = busy ? 'Memproses...' : defaultSubmitLabel;
        }
        restockCancelButtons.forEach((button) => {
            button.disabled = busy;
        });
        if (restockButton) {
            restockButton.disabled = busy;
        }
        if (restockConfirmForm) {
            restockConfirmForm.setAttribute('aria-busy', String(busy));
        }
    };

    document.querySelectorAll('[data-open-slot]').forEach((button) => {
        button.addEventListener('click', () => {
            if (!slotForm || !slotTitle || !slotId || !slotProduct || !slotPrice) {
                return;
            }

            slotTitle.textContent = 'Edit Stok';
            slotId.textContent = button.dataset.openSlot;
            slotProduct.textContent = button.dataset.slotProduct;
            slotPrice.textContent = button.dataset.slotPrice;
            restockUrl = button.dataset.restockUrl ?? '';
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

    restockButton?.addEventListener('click', () => {
        if (restockSubmitting || !restockConfirmDialog || !restockConfirmForm || !restockUrl) {
            return;
        }

        setRestockBusy(false);
        restockConfirmForm.action = restockUrl;
        restockConfirmDialog.showModal();
    });

    restockConfirmForm?.addEventListener('submit', (event) => {
        if (restockSubmitting) {
            event.preventDefault();
            return;
        }

        if (!restockUrl || restockConfirmForm.action === '#' || !restockConfirmForm.getAttribute('action')) {
            event.preventDefault();
            setRestockBusy(false);
            return;
        }

        setRestockBusy(true);
    });

    restockCancelButtons.forEach((button) => {
        button.addEventListener('click', () => {
            if (!restockSubmitting) {
                restockConfirmDialog?.close();
            }
        });
    });

    restockConfirmDialog?.addEventListener('cancel', (event) => {
        if (restockSubmitting) {
            event.preventDefault();
        }
    });

    restockConfirmDialog?.addEventListener('click', (event) => {
        if (event.target === restockConfirmDialog && !restockSubmitting) {
            restockConfirmDialog.close();
        }
    });

    window.addEventListener('pageshow', () => {
        setRestockBusy(false);
    });
}
