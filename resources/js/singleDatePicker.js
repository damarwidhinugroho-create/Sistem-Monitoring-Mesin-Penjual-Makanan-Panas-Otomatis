const monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

const getTodayKey = () => {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(new Date());
    const values = Object.fromEntries(parts.map(({ type, value }) => [type, value]));
    return `${values.year}-${values.month}-${values.day}`;
};

const formatDateKey = (key) => {
    const [year, month, day] = key.split('-');
    return `${day}/${month}/${year}`;
};

document.querySelectorAll('[data-single-date-picker]').forEach((picker) => {
    const input = picker.querySelector('input[type="date"]');
    const trigger = picker.querySelector('[data-single-date-trigger]');
    const panel = picker.querySelector('[data-single-date-panel]');
    const monthLabel = picker.querySelector('[data-single-date-month]');
    const daysGrid = picker.querySelector('[data-single-date-days]');
    const valueLabel = picker.querySelector('[data-single-date-value]');
    const prevButton = picker.querySelector('[data-single-date-prev]');
    const nextButton = picker.querySelector('[data-single-date-next]');
    const clearButton = picker.querySelector('[data-single-date-clear]');
    if (!input || !trigger || !panel || !daysGrid) return;

    const todayKey = getTodayKey();
    input.max = todayKey;
    let cursor = new Date(`${todayKey}T12:00:00`);

    const close = (restoreFocus = false) => {
        panel.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        if (restoreFocus) trigger.focus();
    };

    const positionPanel = () => {
        panel.style.left = '';
        panel.style.right = '';
        const pickerRect = picker.getBoundingClientRect();
        const estimatedWidth = Math.min(320, window.innerWidth - 28);
        if (pickerRect.right - estimatedWidth < 14) {
            panel.style.right = 'auto';
            panel.style.left = '0';
        }
    };

    const render = () => {
        const year = cursor.getFullYear();
        const month = cursor.getMonth();
        monthLabel.textContent = `${monthNames[month]} ${year}`;

        const firstDay = new Date(year, month, 1);
        const mondayOffset = (firstDay.getDay() + 6) % 7;
        const totalDays = new Date(year, month + 1, 0).getDate();
        daysGrid.replaceChildren();

        for (let index = 0; index < mondayOffset; index += 1) {
            const blank = document.createElement('span');
            blank.className = 'single-date-picker__blank';
            daysGrid.append(blank);
        }

        for (let day = 1; day <= totalDays; day += 1) {
            const key = `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'single-date-picker__day';
            button.textContent = String(day);
            button.dataset.date = key;
            button.disabled = key > todayKey;

            if (key === todayKey) button.classList.add('is-today');
            if (key === input.value) button.classList.add('is-selected');

            button.addEventListener('click', () => {
                input.value = key;
                valueLabel.textContent = formatDateKey(key);
                input.dispatchEvent(new Event('change', { bubbles: true }));
                close();
                trigger.focus();
            });
            daysGrid.append(button);
        }

        const today = new Date(`${todayKey}T12:00:00`);
        prevButton.disabled = false;
        nextButton.disabled = cursor.getFullYear() === today.getFullYear()
            && cursor.getMonth() === today.getMonth();
    };

    trigger.addEventListener('click', () => {
        if (!panel.hidden) {
            close();
            return;
        }
        cursor = input.value
            ? new Date(`${input.value}T12:00:00`)
            : new Date(`${todayKey}T12:00:00`);
        render();
        panel.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        positionPanel();
    });

    prevButton.addEventListener('click', () => {
        cursor = new Date(cursor.getFullYear(), cursor.getMonth() - 1, 1);
        render();
    });

    nextButton.addEventListener('click', () => {
        const today = new Date(`${todayKey}T12:00:00`);
        const next = new Date(cursor.getFullYear(), cursor.getMonth() + 1, 1);
        if (next <= new Date(today.getFullYear(), today.getMonth(), 1)) {
            cursor = next;
            render();
        }
    });

    clearButton.addEventListener('click', () => {
        input.value = '';
        valueLabel.textContent = 'Semua tanggal';
        input.dispatchEvent(new Event('change', { bubbles: true }));
        close(true);
    });

    document.addEventListener('click', (event) => {
        if (!picker.contains(event.target)) close();
    });

    window.addEventListener('scroll', () => {
        if (!panel.hidden) close();
    }, true);
    window.addEventListener('resize', () => {
        if (!panel.hidden) positionPanel();
    });

    picker.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.hidden) close(true);
    });

    render();
});
