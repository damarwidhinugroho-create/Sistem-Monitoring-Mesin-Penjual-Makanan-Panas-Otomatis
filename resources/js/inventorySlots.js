import { paginateList } from './utils/paginateList';

const slotGrid = document.querySelector('.inventory__slot-grid');

if (slotGrid) {
    const cards = Array.from(slotGrid.querySelectorAll('[data-slot-card]'));
    paginateList({
        items: cards,
        controls: document.querySelector('[data-slot-controls]'),
        count: document.querySelector('[data-slot-count]'),
        pagination: document.querySelector('[data-slot-pagination]'),
        viewAllButton: document.querySelector('[data-slot-view-all]'),
        itemLabel: 'slot',
    });
}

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
