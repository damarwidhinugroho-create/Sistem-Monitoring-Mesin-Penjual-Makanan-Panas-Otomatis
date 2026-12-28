import { paginateList } from './utils/paginateList';

const slotGrid = document.querySelector('.inventory__slot-grid');

if (slotGrid) {
    const cards = Array.from(slotGrid.querySelectorAll('[data-slot-card]'));
    const stockFilter = document.querySelector('[data-slot-status-filter]');
    const emptyMessage = slotGrid.querySelector('[data-slot-filter-empty]');
    const queryKeys = ['slot_status', 'shelf_stock', 'shelf_duration'];
    const updateFilterUrl = () => {
        const url = new URL(window.location.href);

        queryKeys.forEach((key) => {
            const value = key === 'slot_status'
                ? stockFilter?.value ?? 'all'
                : url.searchParams.get(key) ?? 'all';
            if (value === 'all') {
                url.searchParams.delete(key);
            } else {
                url.searchParams.set(key, value);
            }
        });

        window.history.replaceState({}, '', url);
    };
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

    const sortedCards = () => cards
        .filter((card) => !stockFilter || stockFilter.value === 'all' || card.dataset.slotStatus === stockFilter.value)
        .sort((left, right) => compareSlotCode(
            left.dataset.slotCode || left.dataset.openSlot,
            right.dataset.slotCode || right.dataset.openSlot,
        ));
    const initialCards = sortedCards();
    const slotPagination = paginateList({
        items: cards,
        initialItems: initialCards,
        controls: document.querySelector('[data-slot-controls]'),
        count: document.querySelector('[data-slot-count]'),
        pagination: document.querySelector('[data-slot-pagination]'),
        viewAllButton: document.querySelector('[data-slot-view-all]'),
        itemLabel: 'slot',
    });
    slotGrid.append(...initialCards);

    const applyStockFilter = () => {
        const filteredCards = sortedCards();

        slotGrid.append(...filteredCards);
        slotPagination?.setItems(filteredCards);
        if (emptyMessage) {
            emptyMessage.hidden = filteredCards.length !== 0 || cards.length === 0;
        }
        updateFilterUrl();
    };

    if (emptyMessage) {
        emptyMessage.hidden = initialCards.length !== 0 || cards.length === 0;
    }

    stockFilter?.addEventListener('change', applyStockFilter);
    updateFilterUrl();

    const syncRestockQuery = (action) => {
        const url = new URL(action, window.location.href);
        const currentUrl = new URL(window.location.href);

        queryKeys.forEach((key) => {
            const value = currentUrl.searchParams.get(key);
            if (value) {
                url.searchParams.set(key, value);
            } else {
                url.searchParams.delete(key);
            }
        });

        return url.toString();
    };

    document.querySelectorAll('[data-open-slot]').forEach((button) => {
        button.addEventListener('click', () => {
            const form = document.querySelector('[data-restock-confirm-form]');
            if (form && button.dataset.restockUrl) {
                form.dataset.restockUrl = syncRestockQuery(button.dataset.restockUrl);
            }
        });
    });

    const restockForm = document.querySelector('[data-restock-confirm-form]');
    restockForm?.addEventListener('submit', () => {
        if (restockForm.dataset.restockUrl) {
            restockForm.action = restockForm.dataset.restockUrl;
        }
    });

    const restockButton = document.querySelector('[data-open-restock-confirm]');
    restockButton?.addEventListener('click', () => {
        const form = document.querySelector('[data-restock-confirm-form]');
        if (form?.dataset.restockUrl) {
            form.action = form.dataset.restockUrl;
        }
    });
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
