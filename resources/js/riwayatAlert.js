const root = document.querySelector('[data-alert-filters]');

if (root) {
    const alertRecords = window.operatorAlertRecords ?? [];
    const tableBody = document.querySelector('.history-alert__table tbody');
    const emptyRow = tableBody?.querySelector('[data-alert-empty]');
    const controls = document.querySelector('[data-alert-controls]');
    const count = document.querySelector('[data-alert-count]');
    const pagination = document.querySelector('[data-alert-pagination]');
    const pageSize = 6;
    let selectedPriority = 'all';
    let selectedStatus = 'all';
    let currentPage = 1;
    let selectedDate = '';

    const formatTime = (value) => new Intl.DateTimeFormat('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
        timeZone: 'Asia/Jakarta',
    }).format(new Date(value));

    const formatDateTime = (value) => {
        const date = new Date(value);
        const day = new Intl.DateTimeFormat('id-ID', { day: '2-digit', timeZone: 'Asia/Jakarta' }).format(date);
        const month = new Intl.DateTimeFormat('id-ID', { month: 'short', timeZone: 'Asia/Jakarta' }).format(date);

        return `${day} ${month} - ${formatTime(value)}`;
    };

    const localDateKey = (value) => {
        const parts = new Intl.DateTimeFormat('en-CA', {
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            timeZone: 'Asia/Jakarta',
        }).formatToParts(new Date(value));
        const map = Object.fromEntries(parts.map(({ type, value: part }) => [type, part]));

        return `${map.year}-${map.month}-${map.day}`;
    };

    const latestAlerts = [...alertRecords]
        .sort((left, right) => {
            const leftRank = left.status === 'Unresolved' ? 0 : 1;
            const rightRank = right.status === 'Unresolved' ? 0 : 1;
            if (leftRank !== rightRank) {
                return leftRank - rightRank;
            }
            return new Date(right.occurredAt) - new Date(left.occurredAt);
        })
        .slice(0, 50);

    const visibleAlerts = () => latestAlerts
        .filter((alert) => {
            const matchesPriority = selectedPriority === 'all' || alert.priority === selectedPriority;
            const matchesStatus = selectedStatus === 'all' || alert.status === selectedStatus;

            return matchesPriority
                && matchesStatus
                && (!selectedDate || localDateKey(alert.occurredAt) === selectedDate);
        });

    const makeCell = (className, text) => {
        const cell = document.createElement('td');
        cell.className = className;
        cell.textContent = text;
        return cell;
    };

    const createAlertRow = (alert) => {
        const row = document.createElement('tr');
        row.dataset.renderedAlert = '';

        const alertCell = document.createElement('td');
        const alertContent = document.createElement('div');
        alertContent.className = 'history-alert__alert-cell';

        [
            { className: 'history-alert__alert-type', text: `(${alert.type})` },
            { className: 'history-alert__alert-source', text: alert.source },
            { className: 'history-alert__alert-message', text: alert.message },
        ].forEach(({ className, text }) => {
            const line = document.createElement('span');
            line.className = className;
            line.textContent = text;
            alertContent.append(line);
        });
        alertCell.append(alertContent);
        row.append(alertCell);

        const timeCell = document.createElement('td');
        const timeContent = document.createElement('div');
        timeContent.className = 'history-alert__time-cell';
        const occurredAt = document.createElement('span');
        occurredAt.textContent = formatDateTime(alert.occurredAt);
        const resolvedAt = document.createElement('span');
        resolvedAt.textContent = `Selesai -${alert.resolvedAt ? ` ${formatTime(alert.resolvedAt)}` : ''}`;
        timeContent.append(occurredAt, resolvedAt);
        timeCell.append(timeContent);
        row.append(timeCell);

        const priorityCell = document.createElement('td');
        const badge = document.createElement('span');
        badge.className = `badge badge--${alert.priority.toLowerCase()}`;
        const dot = document.createElement('span');
        dot.className = 'badge__dot';
        dot.setAttribute('aria-hidden', 'true');
        const priority = document.createElement('span');
        priority.textContent = alert.priority;
        badge.append(dot, priority);
        priorityCell.append(badge);
        row.append(priorityCell);

        const statusClass = alert.status === 'Resolved' ? 'resolved' : 'unresolved';
        row.append(makeCell(`history-alert__status--${statusClass}`, alert.status));
        return row;
    };

    const renderPagination = (pageCount) => {
        pagination.replaceChildren();
        pagination.hidden = pageCount <= 1;

        if (pageCount <= 1) {
            return;
        }

        const addButton = (label, page, { current = false, disabled = false, ariaLabel = '' } = {}) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = label;
            button.dataset.page = String(page);
            button.disabled = disabled;

            if (current) {
                button.classList.add('is-current');
                button.setAttribute('aria-current', 'page');
            }
            if (ariaLabel) {
                button.setAttribute('aria-label', ariaLabel);
            }

            pagination.append(button);
        };

        addButton('<', currentPage - 1, { disabled: currentPage === 1, ariaLabel: 'Halaman sebelumnya' });
        const visiblePages = pageCount <= 4
            ? Array.from({ length: pageCount }, (_, index) => index + 1)
            : [...new Set([1, 2, 3, ...(currentPage > 3 && currentPage < pageCount ? [currentPage] : []), pageCount])];

        visiblePages.forEach((page, index) => {
            if (index > 0 && page - visiblePages[index - 1] > 1) {
                const ellipsis = document.createElement('span');
                ellipsis.textContent = '...';
                ellipsis.setAttribute('aria-hidden', 'true');
                pagination.append(ellipsis);
            }
            addButton(String(page), page, { current: currentPage === page });
        });
        addButton('>', currentPage + 1, { disabled: currentPage === pageCount, ariaLabel: 'Halaman berikutnya' });
    };

    const render = () => {
        if (!tableBody || !emptyRow || !controls || !count || !pagination) {
            return;
        }

        const alerts = visibleAlerts();
        const pageCount = Math.ceil(alerts.length / pageSize);
        currentPage = Math.min(currentPage, Math.max(pageCount, 1));
        const start = (currentPage - 1) * pageSize;
        const end = Math.min(start + pageSize, alerts.length);
        const pageAlerts = alerts.slice(start, end);
        tableBody.replaceChildren();
        controls.hidden = alerts.length <= pageSize;
        count.textContent = `Menampilkan ${alerts.length === 0 ? 0 : start + 1}–${end} dari ${alerts.length} alert`;

        if (pageAlerts.length === 0) {
            emptyRow.hidden = false;
            tableBody.append(emptyRow);
        } else {
            emptyRow.hidden = true;
            pageAlerts.forEach((alert) => tableBody.append(createAlertRow(alert)));
        }
        renderPagination(pageCount);
    };

    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-filter]');

        if (!button) {
            return;
        }

        const filterGroup = button.closest('[data-alert-filter-group]');
        if (!filterGroup) return;

        const groupName = filterGroup.dataset.alertFilterGroup;
        const currentValue = groupName === 'priority' ? selectedPriority : selectedStatus;
        const nextValue = button.dataset.filter === currentValue ? 'all' : button.dataset.filter;

        if (groupName === 'priority') {
            selectedPriority = nextValue;
        } else {
            selectedStatus = nextValue;
        }

        currentPage = 1;
        filterGroup.querySelectorAll('[data-filter]').forEach((filterButton) => {
            const isAll = groupName === 'priority' && nextValue === 'all' && filterButton.dataset.filter === 'all';
            const active = isAll || (nextValue !== 'all' && filterButton.dataset.filter === nextValue);
            filterButton.classList.toggle('is-active', active);
            filterButton.setAttribute('aria-pressed', String(active));
        });
        render();
    });

    pagination?.addEventListener('click', (event) => {
        const button = event.target.closest('[data-page]');

        if (!button || button.disabled) {
            return;
        }

        currentPage = Number(button.dataset.page);
        render();
    });

    const datePicker = document.querySelector('[data-alert-date-picker]');
    if (datePicker) {
        const trigger = datePicker.querySelector('[data-alert-date-trigger]');
        const panel = datePicker.querySelector('.history-alert__calendar');
        const label = datePicker.querySelector('[data-alert-date-label]');
        const days = datePicker.querySelector('[data-alert-calendar-days]');
        const monthLabel = datePicker.querySelector('[data-alert-calendar-month]');
        const previousButton = datePicker.querySelector('[data-alert-calendar-prev]');
        const nextButton = datePicker.querySelector('[data-alert-calendar-next]');
        const todayKey = datePicker.dataset.today;
        const [todayYear, todayMonth, todayDay] = todayKey.split('-').map(Number);
        const today = new Date(todayYear, todayMonth - 1, todayDay);
        let visibleMonth = new Date(today.getFullYear(), today.getMonth(), 1);

        const closeCalendar = () => {
            panel.hidden = true;
            trigger.setAttribute('aria-expanded', 'false');
        };

        const renderCalendar = () => {
            const year = visibleMonth.getFullYear();
            const month = visibleMonth.getMonth();
            const firstWeekday = new Date(year, month, 1).getDay();
            const daysInMonth = new Date(year, month + 1, 0).getDate();
            const currentMonth = new Date(today.getFullYear(), today.getMonth(), 1);
            monthLabel.textContent = new Intl.DateTimeFormat('id-ID', {
                month: 'long',
                year: 'numeric',
            }).format(visibleMonth);
            previousButton.disabled = year === 1970 && month === 0;
            nextButton.disabled = visibleMonth >= currentMonth;
            days.replaceChildren();

            for (let index = 0; index < firstWeekday; index += 1) {
                const spacer = document.createElement('span');
                spacer.setAttribute('aria-hidden', 'true');
                days.append(spacer);
            }

            for (let day = 1; day <= daysInMonth; day += 1) {
                const date = new Date(year, month, day);
                const dateKey = `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = String(day);
                button.dataset.alertDate = dateKey;
                button.disabled = date > today;
                button.setAttribute('aria-label', new Intl.DateTimeFormat('id-ID', {
                    dateStyle: 'full',
                }).format(date));
                button.setAttribute('aria-pressed', String(dateKey === selectedDate));
                if (dateKey === todayKey) button.setAttribute('aria-current', 'date');
                if (dateKey === selectedDate) button.classList.add('is-selected');
                days.append(button);
            }
        };

        trigger.addEventListener('click', () => {
            const opening = panel.hidden;
            if (opening) renderCalendar();
            panel.hidden = !opening;
            trigger.setAttribute('aria-expanded', String(opening));
        });

        previousButton.addEventListener('click', () => {
            visibleMonth = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth() - 1, 1);
            renderCalendar();
        });

        nextButton.addEventListener('click', () => {
            const currentMonth = new Date(today.getFullYear(), today.getMonth(), 1);
            if (visibleMonth < currentMonth) {
                visibleMonth = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth() + 1, 1);
                renderCalendar();
            }
        });

        days.addEventListener('click', (event) => {
            const button = event.target.closest('[data-alert-date]');
            if (!button || button.disabled) return;

            selectedDate = button.dataset.alertDate;
            datePicker.dataset.selectedDate = selectedDate;
            label.textContent = new Intl.DateTimeFormat('id-ID', {
                dateStyle: 'medium',
            }).format(new Date(`${selectedDate}T00:00:00`));
            currentPage = 1;
            closeCalendar();
            render();
        });

        datePicker.querySelector('[data-alert-calendar-clear]')?.addEventListener('click', () => {
            selectedDate = '';
            datePicker.dataset.selectedDate = '';
            label.textContent = 'Filter Tanggal';
            currentPage = 1;
            closeCalendar();
            render();
            trigger.focus();
        });

        document.addEventListener('click', (event) => {
            if (!datePicker.contains(event.target)) closeCalendar();
        });

        document.addEventListener('scroll', closeCalendar, true);

        datePicker.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !panel.hidden) {
                closeCalendar();
                trigger.focus();
            }
        });
    }

    render();
}
