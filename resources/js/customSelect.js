let selectId = 0;
const rootStyles = getComputedStyle(document.documentElement);
const durationInSeconds = (token, fallback) => (Number.parseFloat(rootStyles.getPropertyValue(token)) || fallback) / 1000;
const dropdownDuration = durationInSeconds('--motion-dropdown-duration', 200);
const exitDuration = durationInSeconds('--motion-exit-duration', 160);
const reducedDuration = durationInSeconds('--motion-reduced-duration', 120);
const popoverScale = Number.parseFloat(rootStyles.getPropertyValue('--motion-popover-scale')) || 0.95;

const closeSelect = (wrapper, restoreFocus = false, immediate = false) => {
    const trigger = wrapper.querySelector('.custom-select__trigger');
    const listbox = wrapper.querySelector('[role="listbox"]');
    if (!trigger || !listbox || listbox.hidden) return;
    trigger.setAttribute('aria-expanded', 'false');
    trigger.removeAttribute('aria-activedescendant');
    if (restoreFocus) trigger.focus();
    if (immediate) {
        listbox.getAnimations().forEach((animation) => animation.cancel());
        listbox.hidden = true;
        delete wrapper.dataset.closing;
        return;
    }

    wrapper.dataset.closing = 'true';
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const animation = listbox.animate(
        [{ opacity: 1, transform: 'scale(1)' }, { opacity: 0, transform: reduced ? 'scale(1)' : `scale(${popoverScale})` }],
        { duration: (reduced ? reducedDuration : exitDuration) * 1000, easing: 'ease-in' },
    );
    animation.onfinish = () => {
        if (wrapper.dataset.closing === 'true') listbox.hidden = true;
        delete wrapper.dataset.closing;
    };
};

document.querySelectorAll('select:not([data-calendar-value])').forEach((select) => {
    if (select.closest('.custom-select')) return;
    selectId += 1;
    const wrapper = document.createElement('span');
    wrapper.className = 'custom-select';
    const trigger = document.createElement('button');
    const listbox = document.createElement('div');
    const label = select.getAttribute('aria-label') || select.closest('label')?.textContent.trim();
    const id = `custom-select-${selectId}`;
    const options = Array.from(select.options);
    let activeIndex = Math.max(0, select.selectedIndex);

    trigger.type = 'button';
    trigger.className = 'custom-select__trigger';
    trigger.setAttribute('role', 'combobox');
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', 'false');
    trigger.setAttribute('aria-controls', `${id}-listbox`);
    if (label) trigger.setAttribute('aria-label', label);
    trigger.innerHTML = '<span class="custom-select__value"></span><svg viewBox="0 0 12 12" aria-hidden="true"><path d="m2.5 4.5 3.5 3 3.5-3" /></svg>';

    listbox.id = `${id}-listbox`;
    listbox.className = 'custom-select__options';
    listbox.setAttribute('role', 'listbox');
    listbox.setAttribute('aria-label', label || 'Pilihan');
    listbox.hidden = true;

    const optionNodes = options.map((option, index) => {
        const node = document.createElement('div');
        node.id = `${id}-option-${index}`;
        node.className = 'custom-select__option';
        node.setAttribute('role', 'option');
        node.dataset.optionIndex = String(index);
        node.setAttribute('aria-disabled', String(option.disabled));
        node.textContent = option.textContent;
        node.style.setProperty('--option-index', String(Math.min(index, 3)));
        listbox.append(node);
        return node;
    });

    const renderValue = () => {
        trigger.querySelector('.custom-select__value').textContent = select.selectedOptions[0]?.textContent ?? '';
        optionNodes.forEach((node, index) => {
            const selected = index === select.selectedIndex;
            node.setAttribute('aria-selected', String(selected));
            node.classList.toggle('is-selected', selected);
        });
    };

    const setActiveOption = (index, scrollIntoView = true) => {
        activeIndex = Math.max(0, Math.min(index, optionNodes.length - 1));
        trigger.setAttribute('aria-activedescendant', optionNodes[activeIndex].id);
        if (scrollIntoView) optionNodes[activeIndex].scrollIntoView?.({ block: 'nearest' });
    };

    const open = (index = select.selectedIndex) => {
        listbox.getAnimations().forEach((animation) => animation.cancel());
        delete wrapper.dataset.closing;
        listbox.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        setActiveOption(Math.max(0, index), false);
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        listbox.animate(
            [{ opacity: 0, transform: reduced ? 'scale(1)' : `scale(${popoverScale})` }, { opacity: 1, transform: 'scale(1)' }],
            { duration: (reduced ? reducedDuration : dropdownDuration) * 1000, easing: 'cubic-bezier(0, 0, .2, 1)' },
        );
    };

    const choose = (index) => {
        if (options[index]?.disabled) return;
        select.selectedIndex = index;
        renderValue();
        closeSelect(wrapper, false, true);
        select.dispatchEvent(new Event('change', { bubbles: true }));
    };

    select.parentNode.insertBefore(wrapper, select);
    wrapper.append(select, trigger, listbox);
    select.classList.add('custom-select__native');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    renderValue();

    trigger.addEventListener('click', () => {
        if (listbox.hidden || wrapper.dataset.closing === 'true') open();
        else closeSelect(wrapper);
    });

    trigger.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !listbox.hidden) {
            event.preventDefault();
            closeSelect(wrapper, true);
            return;
        }

        if (event.key === 'Tab' && !listbox.hidden) {
            closeSelect(wrapper);
            return;
        }

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const nextIndex = listbox.hidden
                ? select.selectedIndex + (event.key === 'ArrowDown' ? 1 : -1)
                : activeIndex + (event.key === 'ArrowDown' ? 1 : -1);
            if (listbox.hidden || wrapper.dataset.closing === 'true') open(nextIndex);
            else setActiveOption(nextIndex);
            return;
        }

        if (!listbox.hidden && event.key === 'Home') {
            event.preventDefault();
            setActiveOption(0);
        } else if (!listbox.hidden && event.key === 'End') {
            event.preventDefault();
            setActiveOption(optionNodes.length - 1);
        } else if (!listbox.hidden && ['Enter', ' '].includes(event.key)) {
            event.preventDefault();
            choose(activeIndex);
        }
    });

    listbox.addEventListener('click', (event) => {
        const option = event.target.closest('[data-option-index]');
        if (option) choose(Number(option.dataset.optionIndex));
    });

    select.addEventListener('change', () => {
        renderValue();
        closeSelect(wrapper, false, true);
        select.blur();
        trigger.focus();
    });
});

document.addEventListener('click', (event) => {
    document.querySelectorAll('.custom-select').forEach((wrapper) => {
        if (!wrapper.contains(event.target)) closeSelect(wrapper);
    });
});

document.addEventListener('scroll', (event) => {
    document.querySelectorAll('.custom-select').forEach((wrapper) => {
        if (event.target instanceof Node && wrapper.contains(event.target)) {
            return;
        }
        const listbox = wrapper.querySelector('[role="listbox"]');
        if (listbox && !listbox.hidden) closeSelect(wrapper, false, true);
    });
}, true);
