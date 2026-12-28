export function paginateList({
    items,
    initialItems = items,
    controls,
    count,
    pagination,
    viewAllButton,
    itemLabel,
    pageSize = 6,
}) {
    const hasControls = Boolean(controls && count && pagination);
    let visibleItems = initialItems;
    let currentPage = 1;
    let showAll = false;

    const render = () => {
        items.forEach((item) => {
            item.hidden = true;
        });
        visibleItems.forEach((item) => {
            item.hidden = true;
        });

        if (!hasControls) {
            visibleItems.forEach((item) => {
                item.hidden = false;
            });
            return;
        }

        const pageCount = Math.ceil(visibleItems.length / pageSize);
        controls.hidden = pageCount <= 1;
        currentPage = pageCount > 0 ? Math.min(currentPage, pageCount) : 1;
        const start = showAll ? 0 : (currentPage - 1) * pageSize;
        const end = showAll ? visibleItems.length : Math.min(start + pageSize, visibleItems.length);

        visibleItems.slice(start, end).forEach((item) => {
            item.hidden = false;
        });

        count.textContent = showAll
            ? `Menampilkan semua ${visibleItems.length} ${itemLabel}`
            : `Menampilkan ${visibleItems.length === 0 ? 0 : start + 1}–${end} dari ${visibleItems.length} ${itemLabel}`;
        if (viewAllButton) {
            viewAllButton.textContent = showAll ? 'Tampilkan per halaman' : 'Lihat semua';
        }
        pagination.hidden = showAll || pageCount <= 1;
        pagination.replaceChildren();

        if (showAll || pageCount <= 1) {
            return;
        }

        const addPageButton = (label, page, { active = false, disabled = false, ariaLabel = '' } = {}) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = label;
            button.dataset.page = String(page);
            button.disabled = disabled;

            if (active) {
                button.classList.add('is-current');
                button.setAttribute('aria-current', 'page');
            }
            if (ariaLabel) {
                button.setAttribute('aria-label', ariaLabel);
            }

            pagination.append(button);
        };

        addPageButton('<', currentPage - 1, {
            disabled: currentPage === 1,
            ariaLabel: 'Halaman sebelumnya',
        });
        for (let page = 1; page <= pageCount; page += 1) {
            addPageButton(String(page), page, { active: page === currentPage });
        }
        addPageButton('>', currentPage + 1, {
            disabled: currentPage === pageCount,
            ariaLabel: 'Halaman berikutnya',
        });
    };

    if (hasControls) {
        controls.hidden = true;
        pagination.addEventListener('click', (event) => {
            const button = event.target instanceof Element
                ? event.target.closest('[data-page]')
                : null;

            if (!button || button.disabled) {
                return;
            }

            currentPage = Number(button.dataset.page);
            render();
        });

        if (viewAllButton) {
            viewAllButton.addEventListener('click', () => {
                showAll = !showAll;
                currentPage = 1;
                render();
            });
        }
    }

    render();

    return {
        setItems(nextItems) {
            visibleItems = nextItems;
            currentPage = 1;
            showAll = false;
            render();
        },
    };
}
