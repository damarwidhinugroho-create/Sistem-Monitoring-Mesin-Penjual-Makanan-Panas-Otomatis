const root = document.querySelector('[data-alert-filter]');
const resolvedRoot = document.querySelector('[data-resolved-filter]');

if (root) {
    const alertRecords = window.operatorAlertRecords ?? [];
    const tableBody = document.querySelector('.history-alert__table tbody');
    const emptyRow = tableBody?.querySelector('[data-alert-empty]');
    const controls = document.querySelector('[data-alert-controls]');
    const count = document.querySelector('[data-alert-count]');
    const pagination = document.querySelector('[data-alert-pagination]');
    const dateInput = document.querySelector('[data-alert-date]');
    const pageSize = 6;
    let selectedType = 'all';
    let selectedStatus = 'all';
    let selectedDate = '';
    let currentPage = 1;

    const formatTime = (value) => new Intl.DateTimeFormat('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).format(new Date(value));

    const formatDateTime = (value) => {
        const date = new Date(value);
        const day = new Intl.DateTimeFormat('id-ID', { day: '2-digit' }).format(date);
        const month = new Intl.DateTimeFormat('id-ID', { month: 'short' }).format(date);

        return `${day} ${month} - ${formatTime(value)}`;
    };

    const dateKey = (value) => {
        const date = new Date(value);
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    };

    const visibleAlerts = () => alertRecords
        .filter((alert) => {
            const matchesType = selectedType === 'all' || alert.priority === selectedType;
            const matchesStatus = selectedStatus === 'all' || alert.status === selectedStatus;
            const matchesDate = !selectedDate || dateKey(alert.occurredAt) === selectedDate;

            return matchesType && matchesStatus && matchesDate;
        })
        .sort((left, right) => new Date(right.occurredAt) - new Date(left.occurredAt));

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
        controls.hidden = false;
        count.textContent = alerts.length === 0
            ? 'Tidak ada alert untuk filter yang dipilih'
            : `Menampilkan ${start + 1}–${end} dari ${alerts.length} alert`;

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
        if (!button) return;

        selectedType = button.dataset.filter;
        currentPage = 1;
        root.querySelectorAll('[data-filter]').forEach((filterButton) => {
            const active = filterButton === button;
            filterButton.classList.toggle('is-active', active);
            filterButton.setAttribute('aria-pressed', String(active));
        });
        render();
    });

    resolvedRoot?.addEventListener('click', (event) => {
        const button = event.target.closest('[data-status-filter]');
        if (!button) return;

        selectedStatus = button.dataset.statusFilter;
        currentPage = 1;
        resolvedRoot.querySelectorAll('[data-status-filter]').forEach((filterButton) => {
            const active = filterButton === button;
            filterButton.classList.toggle('is-active', active);
            filterButton.setAttribute('aria-pressed', String(active));
        });
        render();
    });

    dateInput?.addEventListener('change', () => {
        if (dateInput.value && dateInput.value > dateInput.max) {
            dateInput.value = dateInput.max;
        }
        selectedDate = dateInput.value;
        currentPage = 1;
        render();
    });

    pagination?.addEventListener('click', (event) => {
        const button = event.target.closest('[data-page]');
        if (!button || button.disabled) return;

        currentPage = Number(button.dataset.page);
        render();
    });

    render();
}
