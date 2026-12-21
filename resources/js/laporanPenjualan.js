import { animate } from 'motion';
import { clearButtonLoading, positionPopover, setButtonLoading, showToast } from './interactions';

const reportPage = document.querySelector('[data-report-page]');
const periodNav = reportPage?.querySelector('[data-report-period]');
const dateRangePicker = reportPage?.querySelector('[data-date-range-picker]');
const exportButton = reportPage?.querySelector('[data-open-export]');
const dialog = document.querySelector('[data-export-dialog]');
const confirmButton = dialog?.querySelector('[data-confirm-export]');
const cancelButton = dialog?.querySelector('[data-cancel-export]');
const errorMessage = dialog?.querySelector('[data-export-error]');
const periodLabel = dialog?.querySelector('[data-export-period-label]');
const emptyExportNote = dialog?.querySelector('[data-export-empty-note]');
const historyError = reportPage?.querySelector('[data-history-error]');
const historyTableBody = reportPage?.querySelector('[data-report-history-table] tbody');
const historyFooter = reportPage?.querySelector('[data-report-history-footer]');
const historyCount = reportPage?.querySelector('[data-report-history-count]');
const historyPagination = reportPage?.querySelector('[data-report-history-pagination]');

if (reportPage && periodNav && dateRangePicker && exportButton && dialog && confirmButton && cancelButton && errorMessage && periodLabel && historyError && historyTableBody && historyFooter && historyCount && historyPagination) {
    const maxCustomRangeDays = 31;
    const wibOffsetMilliseconds = 7 * 60 * 60 * 1000;
    const pageSize = 6;
    const reportDataUrl = reportPage.dataset.reportDataUrl ?? '';
    const exportHistoryStorageKey = 'operator-sales-report:history:v1';
    const lastExportStorageKey = 'operator-sales-report:last-export:v1';
    const rangeTrigger = dateRangePicker.querySelector('[data-date-range-trigger]');
    const rangeTriggerLabel = dateRangePicker.querySelector('[data-date-range-label]');
    const rangePanel = dateRangePicker.querySelector('.date-range-picker__panel');
    const startDay = dateRangePicker.querySelector('[data-range-start-day]');
    const startMonth = dateRangePicker.querySelector('[data-range-start-month]');
    const startYear = dateRangePicker.querySelector('[data-range-start-year]');
    const endDay = dateRangePicker.querySelector('[data-range-end-day]');
    const endMonth = dateRangePicker.querySelector('[data-range-end-month]');
    const endYear = dateRangePicker.querySelector('[data-range-end-year]');
    const rangeError = dateRangePicker.querySelector('[data-range-error]');
    const dateControls = [startDay, startMonth, startYear, endDay, endMonth, endYear];
    const calendarDays = dateRangePicker.querySelector('[data-calendar-days]');
    const calendarMonth = dateRangePicker.querySelector('[data-calendar-month]');
    const calendarSelection = dateRangePicker.querySelector('[data-calendar-selection]');
    const calendarMonths = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    let calendarCursor = new Date(Date.UTC(Number(startYear.value), Number(startMonth.value) - 1, 1));
    let selectingEnd = false;
    let activePreset = 'today';
    let activePeriod = 'custom';
    let hasSelectedRange = false;
    const motionStyles = getComputedStyle(document.documentElement);
    const motionSeconds = (token, fallback) => (Number.parseFloat(motionStyles.getPropertyValue(token)) || fallback) / 1000;
    const dropdownDuration = motionSeconds('--motion-dropdown-duration', 200);
    const exitDuration = motionSeconds('--motion-exit-duration', 160);
    const reducedDuration = motionSeconds('--motion-reduced-duration', 120);
    const popoverScale = Number.parseFloat(motionStyles.getPropertyValue('--motion-popover-scale')) || 0.95;

    const reportRecords = {
        sales: [],
        restocks: [],
        alerts: [],
    };
    let exportHistory = [];
    let historyPage = 1;

    const getWibDateParts = (date = new Date()) => {
        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Jakarta',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).formatToParts(date);
        return Object.fromEntries(parts.map(({ type, value }) => [type, value]));
    };

    const getTodayKey = () => {
        const { year, month, day } = getWibDateParts();
        return `${year}-${month}-${day}`;
    };

    const getDateKey = (dayControl, monthControl, yearControl) =>
        `${yearControl.value}-${String(monthControl.value).padStart(2, '0')}-${String(dayControl.value).padStart(2, '0')}`;

    const formatDateKey = (key) => {
        const [year, month, day] = key.split('-');
        return `${day}/${month}/${year}`;
    };

    const isValidExportEntry = (entry) => {
        const validDateKey = (value) => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value);
        const validRecords = (value) =>
            Array.isArray(value) && value.every((record) => record && typeof record === 'object' && !Array.isArray(record));
        return Boolean(
            entry
            && entry.version === 1
            && typeof entry.id === 'string'
            && typeof entry.exportedAt === 'string'
            && typeof entry.period === 'string'
            && validDateKey(entry.startDateKey)
            && validDateKey(entry.endDateKey)
            && validRecords(entry.sales)
            && validRecords(entry.restocks)
            && validRecords(entry.alerts)
        );
    };

    const createExportId = () => `${Date.now()}-${Math.random().toString(36).slice(2, 9)}`;

    const readExportHistory = () => {
        const savedHistory = window.localStorage.getItem(exportHistoryStorageKey);
        if (savedHistory !== null) {
            const parsedHistory = JSON.parse(savedHistory);
            if (!Array.isArray(parsedHistory) || !parsedHistory.every(isValidExportEntry)) {
                throw new Error('Format riwayat ekspor di browser tidak valid.');
            }
            return parsedHistory;
        }

        const legacyExport = window.localStorage.getItem(lastExportStorageKey);
        if (!legacyExport) return [];

        const parsedExport = JSON.parse(legacyExport);
        const migratedExport = parsedExport && {
            ...parsedExport,
            id: parsedExport.id ?? createExportId(),
        };
        if (!isValidExportEntry(migratedExport)) {
            throw new Error('Format riwayat ekspor sebelumnya tidak valid.');
        }
        return [migratedExport];
    };

    const maxHistoryItems = 7;

    const getPeriodLabel = () => {
        if (activePreset === 'today') return 'Hari ini';
        if (activePreset === '7') return '7 hari';
        if (activePreset === '30') return '30 hari';
        return 'Rentang khusus';
    };

    const persistExport = (report) => {
        const entry = {
            version: 1,
            id: createExportId(),
            exportedAt: new Date().toISOString(),
            period: report.period,
            startDateKey: report.startDateKey,
            endDateKey: report.endDateKey,
            sales: report.sales,
            restocks: report.restocks,
            alerts: report.alerts,
        };
        const updatedHistory = [entry, ...exportHistory].slice(0, maxHistoryItems);
        window.localStorage.setItem(exportHistoryStorageKey, JSON.stringify(updatedHistory));
        return updatedHistory;
    };

    const dateKeyToUtcDay = (key) => {
        const [year, month, day] = key.split('-').map(Number);
        return Date.UTC(year, month - 1, day);
    };

    const dateKeyToWibInstant = (key, endOfDay = false) => {
        const [year, month, day] = key.split('-').map(Number);
        const hours = endOfDay ? 23 : 0;
        const minutes = endOfDay ? 59 : 0;
        const seconds = endOfDay ? 59 : 0;
        const milliseconds = endOfDay ? 999 : 0;
        return new Date(Date.UTC(year, month - 1, day, hours, minutes, seconds, milliseconds) - wibOffsetMilliseconds);
    };

    const getDaysInMonth = (year, month) => new Date(Date.UTC(year, month, 0)).getUTCDate();

    const normalizeDayOptions = (dayControl, yearControl, monthControl) => {
        const maxDay = getDaysInMonth(Number(yearControl.value), Number(monthControl.value));
        const selectedDay = Number(dayControl.value);
        dayControl.querySelectorAll('option').forEach((option) => {
            option.hidden = Number(option.value) > maxDay;
        });
        if (selectedDay > maxDay) dayControl.value = String(maxDay);
    };

    const validateCustomRange = () => {
        normalizeDayOptions(startDay, startYear, startMonth);
        normalizeDayOptions(endDay, endYear, endMonth);

        let startKey = getDateKey(startDay, startMonth, startYear);
        let endKey = getDateKey(endDay, endMonth, endYear);
        const todayKey = getTodayKey();
        let error = '';

        // Normalisasi agar start <= end
        if (endKey < startKey) {
            [startKey, endKey] = [endKey, startKey];
        }

        if (startKey > todayKey || endKey > todayKey) {
            error = `Rentang tanggal tidak boleh melewati hari ini (${formatDateKey(todayKey)}).`;
        } else {
            const rangeDays = (dateKeyToUtcDay(endKey) - dateKeyToUtcDay(startKey)) / 86400000 + 1;
            if (rangeDays > maxCustomRangeDays) {
                error = `Rentang tanggal maksimal ${maxCustomRangeDays} hari.`;
            }
        }

        return { valid: error === '', error, startKey, endKey };
    };

    const setRangeError = ({ valid, error }) => {
        rangeError.textContent = error;
        rangeError.hidden = valid;
        dateControls.forEach((control) => control.setAttribute('aria-invalid', String(!valid)));
        const canExport = hasSelectedRange && valid;
        exportButton.disabled = !canExport;
        confirmButton.disabled = !canExport;
    };

    const getPeriodRange = () => {
        const todayKey = getTodayKey();
        let startKey = todayKey;
        let endKey = todayKey;

        if (activePeriod === 'week') {
            const todayDate = new Date(dateKeyToUtcDay(todayKey));
            const daysSinceMonday = (todayDate.getUTCDay() + 6) % 7;
            const monday = new Date(todayDate.getTime() - daysSinceMonday * 86400000);
            const sunday = new Date(monday.getTime() + 6 * 86400000);
            startKey = monday.toISOString().slice(0, 10);
            endKey = sunday.toISOString().slice(0, 10);
        } else if (activePeriod === 'month') {
            const [year, month] = todayKey.split('-').map(Number);
            startKey = `${year}-${String(month).padStart(2, '0')}-01`;
            endKey = `${year}-${String(month).padStart(2, '0')}-${String(getDaysInMonth(year, month)).padStart(2, '0')}`;
        } else if (activePeriod === 'custom') {
            const range = validateCustomRange();
            return { ...range, startDate: dateKeyToWibInstant(range.startKey), endDate: dateKeyToWibInstant(range.endKey, true) };
        }

        return {
            startKey,
            endKey,
            startDate: dateKeyToWibInstant(startKey),
            endDate: dateKeyToWibInstant(endKey, true),
        };
    };

    const formatWibDateTime = (value) => {
        if (!value) return '—';
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return '—';
        return new Intl.DateTimeFormat('id-ID', {
            timeZone: 'Asia/Jakarta',
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        }).format(date);
    };

    const formatRupiah = (value) => `Rp ${new Intl.NumberFormat('id-ID').format(Number(value) || 0)}`;

    const getFilteredReport = () => {
        const range = getPeriodRange();
        const isInRange = (record) => {
            const timestamp = new Date(record.occurredAt).getTime();
            return Number.isFinite(timestamp) && timestamp >= range.startDate.getTime() && timestamp <= range.endDate.getTime();
        };

        return {
            period: activePeriod === 'custom' ? 'Custom' : ({ day: 'Hari', week: 'Minggu', month: 'Bulan' })[activePeriod],
            startDateKey: range.startKey,
            endDateKey: range.endKey,
            startDate: range.startDate,
            endDate: range.endDate,
            sales: reportRecords.sales.filter(isInRange),
            restocks: reportRecords.restocks.filter(isInRange),
            alerts: reportRecords.alerts.filter(isInRange),
        };
    };

    const setMetric = (name, value, detail) => {
        const metric = reportPage.querySelector(`[data-report-metric="${name}"]`);
        if (!metric) return;
        const valueEl = metric.querySelector('.stat-card__value');
        const detailEl = metric.querySelector('.stat-card__detail');
        if (valueEl) valueEl.textContent = value;
        if (detailEl) detailEl.textContent = detail;
    };

    const fetchReportData = async (startKey, endKey) => {
        if (!reportDataUrl) {
            return { sales: [], restocks: [], alerts: [], startKey, endKey };
        }
        const url = new URL(reportDataUrl, window.location.href);
        url.searchParams.set('start_date', startKey);
        url.searchParams.set('end_date', endKey);

        const response = await fetch(url.toString(), {
            cache: 'no-store',
            headers: { Accept: 'application/json' },
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(payload?.message || 'Gagal mengambil data laporan.');
        }

        return {
            startKey: payload.start_date ?? startKey,
            endKey: payload.end_date ?? endKey,
            sales: Array.isArray(payload.sales) ? payload.sales : [],
            restocks: Array.isArray(payload.restocks) ? payload.restocks : [],
            alerts: Array.isArray(payload.alerts) ? payload.alerts : [],
        };
    };

    const updatePreview = () => {
        const pageCount = Math.ceil(exportHistory.length / pageSize);
        historyPage = Math.max(1, Math.min(historyPage, pageCount || 1));
        const visibleEntries = exportHistory.slice((historyPage - 1) * pageSize, historyPage * pageSize);
        historyTableBody.replaceChildren();

        if (visibleEntries.length === 0) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 5;
            cell.className = 'report__empty';
            cell.textContent = 'Belum ada riwayat ekspor laporan.';
            row.append(cell);
            historyTableBody.append(row);
        } else {
            visibleEntries.forEach((entry) => {
                const row = document.createElement('tr');
                const totalRevenue = entry.sales.reduce((sum, sale) => sum + (Number(sale.total) || 0), 0);
                const values = [
                    formatWibDateTime(entry.exportedAt),
                    entry.period,
                    `${formatDateKey(entry.startDateKey)} – ${formatDateKey(entry.endDateKey)}`,
                    formatRupiah(totalRevenue),
                ];

                values.forEach((value) => {
                    const cell = document.createElement('td');
                    cell.textContent = value;
                    row.append(cell);
                });

                const actionCell = document.createElement('td');
                const downloadButton = document.createElement('button');
                downloadButton.type = 'button';
                downloadButton.className = 'report__history-download';
                downloadButton.dataset.historyDownload = entry.id;
                downloadButton.textContent = 'Unduh ulang';
                downloadButton.setAttribute(
                    'aria-label',
                    `Unduh ulang laporan ${formatDateKey(entry.startDateKey)} sampai ${formatDateKey(entry.endDateKey)}`,
                );
                actionCell.append(downloadButton);
                row.append(actionCell);
                historyTableBody.append(row);
            });
        }

        historyFooter.hidden = exportHistory.length <= pageSize;
        historyCount.textContent = `Menampilkan ${(historyPage - 1) * pageSize + 1}–${Math.min(historyPage * pageSize, exportHistory.length)} dari ${exportHistory.length} laporan`;
        historyPagination.replaceChildren();
        if (pageCount <= 1) return;

        const addPageButton = (label, page, { active = false, disabled = false, ariaLabel = '' } = {}) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = label;
            button.dataset.historyPage = String(page);
            button.disabled = disabled;
            if (active) button.setAttribute('aria-current', 'page');
            if (ariaLabel) button.setAttribute('aria-label', ariaLabel);
            historyPagination.append(button);
        };

        addPageButton('‹', historyPage - 1, { disabled: historyPage === 1, ariaLabel: 'Halaman sebelumnya' });
        for (let page = 1; page <= pageCount; page += 1) {
            addPageButton(String(page), page, { active: page === historyPage });
        }
        addPageButton('›', historyPage + 1, { disabled: historyPage === pageCount, ariaLabel: 'Halaman berikutnya' });
    };

    const updateReport = () => {
        const latestExport = exportHistory[0];
        const sales = latestExport?.sales ?? [];
        const restocks = latestExport?.restocks ?? [];
        const detail = latestExport ? 'Data Saat Ini' : 'Belum ada ekspor sebelumnya';
        const totalRevenue = sales.reduce((sum, record) => sum + (Number(record.total) || 0), 0);
        const totalQuantity = sales.reduce((sum, record) => sum + (Number(record.quantity) || 0), 0);
        setMetric('transactions', String(sales.length), detail);
        setMetric('revenue', formatRupiah(totalRevenue), detail);
        setMetric('quantity', new Intl.NumberFormat('id-ID').format(totalQuantity), detail);
        setMetric('restocks', String(restocks.length), detail);
    };

    const updateCustomRange = () => {
        const range = validateCustomRange();
        dateRangePicker.dataset.startDate = range.startKey;
        dateRangePicker.dataset.endDate = range.endKey;
        if (rangeTriggerLabel) {
            rangeTriggerLabel.textContent = hasSelectedRange
                ? `${formatDateKey(range.startKey)} – ${formatDateKey(range.endKey)}`
                : 'Pilih Tanggal Ekspor';
        }
        setRangeError(range);
        renderCalendar();
        if (range.valid && activePeriod === 'custom') updateReport();
    };

    const setCustomRange = (startKey, endKey) => {
        const [startY, startM, startD] = startKey.split('-').map(Number);
        const [endY, endM, endD] = endKey.split('-').map(Number);
        startDay.value = String(startD);
        startMonth.value = String(startM);
        startYear.value = String(startY);
        endDay.value = String(endD);
        endMonth.value = String(endM);
        endYear.value = String(endY);
        updateCustomRange();
    };

    function renderCalendar() {
        if (!calendarDays || !calendarMonth || !calendarSelection) return;
        const startKey = getDateKey(startDay, startMonth, startYear);
        const endKey = getDateKey(endDay, endMonth, endYear);
        const todayKey = getTodayKey();
        const year = calendarCursor.getUTCFullYear();
        const month = calendarCursor.getUTCMonth();
        const firstWeekday = (new Date(Date.UTC(year, month, 1)).getUTCDay() + 6) % 7;
        const daysInMonth = new Date(Date.UTC(year, month + 1, 0)).getUTCDate();
        const fragment = document.createDocumentFragment();
        calendarMonth.textContent = `${calendarMonths[month]} ${year}`;

        for (let rowIndex = 0; rowIndex < 6; rowIndex += 1) {
            const row = document.createElement('div');
            row.className = 'date-range-picker__day-row';
            row.setAttribute('role', 'row');
            for (let columnIndex = 0; columnIndex < 7; columnIndex += 1) {
                const cell = rowIndex * 7 + columnIndex;
                const day = cell - firstWeekday + 1;
                const date = new Date(Date.UTC(year, month, day));
                const key = date.toISOString().slice(0, 10);
                const inMonth = day > 0 && day <= daysInMonth;
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'date-range-picker__day';
                button.setAttribute('role', 'gridcell');
                button.dataset.calendarDate = key;
                button.textContent = String(date.getUTCDate());
                button.setAttribute('aria-label', new Intl.DateTimeFormat('id-ID', {
                    dateStyle: 'full',
                    timeZone: 'UTC',
                }).format(date));
                const overRangeLimit = selectingEnd
                    && key >= startKey
                    && (dateKeyToUtcDay(key) - dateKeyToUtcDay(startKey)) / 86400000 + 1 > maxCustomRangeDays;
                button.disabled = !inMonth || key > todayKey || overRangeLimit;
                button.classList.toggle('is-today', key === todayKey);
                button.classList.toggle('is-selected', key === startKey || key === endKey);
                button.classList.toggle('is-in-range', key > startKey && key < endKey);
                button.setAttribute('aria-selected', String(key === startKey || key === endKey));
                if (key === todayKey) button.setAttribute('aria-current', 'date');
                row.append(button);
            }
            fragment.append(row);
        }

        calendarDays.replaceChildren(fragment);
        calendarSelection.textContent = `Dari ${formatDateKey(startKey)} sampai ${formatDateKey(endKey)}`;
        const todayParts = todayKey.split('-').map(Number);
        const earliestMonth = new Date(Date.UTC(todayParts[0] - 2, todayParts[1] - 1, 1));
        const latestMonth = new Date(Date.UTC(todayParts[0], todayParts[1] - 1, 1));
        rangePanel.querySelector('[data-calendar-prev]').disabled = calendarCursor <= earliestMonth;
        rangePanel.querySelector('[data-calendar-next]').disabled = calendarCursor >= latestMonth;
        rangePanel.querySelectorAll('[data-range-preset]').forEach((button) => {
            button.setAttribute('aria-pressed', String(button.dataset.rangePreset === activePreset));
        });
    }

    const changeCalendarMonth = (amount) => {
        const today = getTodayKey().split('-').map(Number);
        const current = new Date(Date.UTC(calendarCursor.getUTCFullYear(), calendarCursor.getUTCMonth() + amount, 1));
        const earliest = new Date(Date.UTC(today[0] - 2, today[1] - 1, 1));
        const latest = new Date(Date.UTC(today[0], today[1] - 1, 1));
        if (current < earliest || current > latest) return;
        calendarCursor = current;
        renderCalendar();
    };

    const setCalendarPreset = (preset) => {
        activePreset = preset;
        if (preset === 'custom') {
            selectingEnd = false;
            renderCalendar();
            return;
        }
        hasSelectedRange = true;
        const todayKey = getTodayKey();
        const todayUtc = dateKeyToUtcDay(todayKey);
        const days = Number(preset);
        const startKey = Number.isFinite(days) && days > 0
            ? new Date(todayUtc - (days - 1) * 86400000).toISOString().slice(0, 10)
            : todayKey;
        calendarCursor = new Date(Date.UTC(Number(startKey.slice(0, 4)), Number(startKey.slice(5, 7)) - 1, 1));
        selectingEnd = false;
        setCustomRange(startKey, todayKey);
        rangePanel.querySelector(`[data-range-preset="${preset}"]`)?.focus();
    };

    const setActivePeriod = (period) => {
        activePeriod = period;
        periodNav.querySelectorAll('[data-period]').forEach((button) => {
            const active = button.dataset.period === activePeriod;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', String(active));
        });
        rangeTrigger.classList.toggle('is-active', activePeriod === 'custom');
        if (activePeriod === 'custom') {
            updateCustomRange();
        } else {
            exportButton.disabled = false;
            confirmButton.disabled = false;
            updateReport();
        }
    };

    const openRangePanel = () => {
        rangePanel.getAnimations().forEach((animation) => animation.cancel());
        delete rangePanel.dataset.closing;
        rangePanel.hidden = false;
        rangePanel.style.transformOrigin = 'top right';
        rangeTrigger.setAttribute('aria-expanded', 'true');
        calendarCursor = new Date(Date.UTC(Number(startYear.value), Number(startMonth.value) - 1, 1));
        renderCalendar();
        positionPopover(rangeTrigger, rangePanel);
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        animate(rangePanel, { opacity: [0, 1], scale: reduced ? [1, 1] : [popoverScale, 1] }, {
            duration: reduced ? reducedDuration : dropdownDuration,
            ease: 'easeOut',
        });
        calendarDays.querySelector(`[data-calendar-date="${getDateKey(startDay, startMonth, startYear)}"]`)?.focus();
    };

    const closeRangePanel = (restoreFocus = false) => {
        if (rangePanel.hidden || rangePanel.dataset.closing === 'true') return;
        rangePanel.getAnimations().forEach((animation) => animation.cancel());
        rangeTrigger.setAttribute('aria-expanded', 'false');
        rangePanel.dataset.closing = 'true';
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const animation = rangePanel.animate(
            [{ opacity: 1, transform: 'scale(1)' }, { opacity: 0, transform: reduced ? 'scale(1)' : `scale(${popoverScale})` }],
            { duration: (reduced ? reducedDuration : exitDuration) * 1000, easing: 'ease-in' },
        );
        animation.onfinish = () => {
            rangePanel.hidden = true;
            delete rangePanel.dataset.closing;
            rangePanel.style.opacity = '';
            rangePanel.style.transform = '';
            if (restoreFocus) rangeTrigger.focus();
        };
    };

    periodNav.addEventListener('click', (event) => {
        const button = event.target.closest('[data-period]');
        if (!button) return;
        closeRangePanel();
        setActivePeriod(button.dataset.period);
    });

    rangeTrigger.addEventListener('click', () => {
        setActivePeriod('custom');
        if (rangePanel.hidden || rangePanel.dataset.closing === 'true') openRangePanel();
        else closeRangePanel();
    });

    const reflowRange = () => {
        if (!rangePanel.hidden) positionPopover(rangeTrigger, rangePanel);
    };
    window.addEventListener('resize', reflowRange);
    window.addEventListener('scroll', reflowRange, true);

    rangePanel.querySelector('[data-calendar-prev]')?.addEventListener('click', () => changeCalendarMonth(-1));
    rangePanel.querySelector('[data-calendar-next]')?.addEventListener('click', () => changeCalendarMonth(1));
    rangePanel.querySelectorAll('[data-range-preset]').forEach((button) => {
        button.addEventListener('click', () => setCalendarPreset(button.dataset.rangePreset));
    });
    calendarDays?.addEventListener('click', (event) => {
        const button = event.target.closest('[data-calendar-date]');
        if (!button || button.disabled) return;
        const selectedKey = button.dataset.calendarDate;
        activePreset = 'custom';
        calendarCursor = new Date(Date.UTC(Number(selectedKey.slice(0, 4)), Number(selectedKey.slice(5, 7)) - 1, 1));
        if (!selectingEnd) {
            hasSelectedRange = true;
            selectingEnd = true;
            setCustomRange(selectedKey, selectedKey);
            calendarDays.querySelector(`[data-calendar-date="${selectedKey}"]`)?.focus();
        } else {
            hasSelectedRange = true;
            const startKey = getDateKey(startDay, startMonth, startYear);
            if (selectedKey < startKey) {
                setCustomRange(selectedKey, startKey);
            } else {
                setCustomRange(startKey, selectedKey);
            }
            selectingEnd = false;
        }
        if (!selectingEnd) {
            closeRangePanel(true);
        }
    });
    calendarDays?.addEventListener('keydown', (event) => {
        const offsets = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
        const offset = offsets[event.key];
        if (!offset) return;
        const current = event.target.closest('[data-calendar-date]');
        if (!current) return;
        event.preventDefault();
        const date = new Date(`${current.dataset.calendarDate}T00:00:00Z`);
        date.setUTCDate(date.getUTCDate() + offset);
        const nextKey = date.toISOString().slice(0, 10);
        if (nextKey > getTodayKey()) return;
        if (date.getUTCMonth() !== calendarCursor.getUTCMonth()) {
            calendarCursor = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), 1));
            renderCalendar();
        }
        calendarDays.querySelector(`[data-calendar-date="${nextKey}"]`)?.focus();
    });
    dateControls.forEach((control) => control.addEventListener('change', updateCustomRange));
    dateRangePicker.querySelector('[data-clear-period]')?.addEventListener('click', () => {
        const [year, month, day] = getTodayKey().split('-').map(Number);
        [startDay, endDay].forEach((control) => { control.value = String(day); });
        [startMonth, endMonth].forEach((control) => { control.value = String(month); });
        [startYear, endYear].forEach((control) => { control.value = String(year); });
        activePreset = 'today';
        hasSelectedRange = false;
        selectingEnd = false;
        calendarCursor = new Date(Date.UTC(year, month - 1, 1));
        updateCustomRange();
        closeRangePanel(true);
    });

    document.addEventListener('click', (event) => {
        if (!dateRangePicker.contains(event.target) && !rangePanel.contains(event.target)) {
            closeRangePanel();
        }
    });

    rangePanel.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !rangePanel.hidden) {
            closeRangePanel(true);
        }
    });

    historyPagination.addEventListener('click', (event) => {
        const button = event.target.closest('[data-history-page]');
        if (!button || button.disabled) return;
        historyPage = Number(button.dataset.historyPage);
        updatePreview();
    });

    historyTableBody.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-history-download]');
        if (!button) return;

        const entry = exportHistory.find((report) => report.id === button.dataset.historyDownload);
        if (!entry) {
            showToast('Riwayat laporan tidak ditemukan.', 'error');
            return;
        }
        if (!setButtonLoading(button, 'Menyiapkan...')) return;

        try {
            let entryToExport = entry;
            if ((entry.sales.length + entry.restocks.length + entry.alerts.length) === 0 && reportDataUrl) {
                try {
                    const fresh = await fetchReportData(entry.startDateKey, entry.endDateKey);
                    entryToExport = {
                        ...entry,
                        sales: fresh.sales,
                        restocks: fresh.restocks,
                        alerts: fresh.alerts,
                    };
                } catch {
                    // Fallback ke snapshot tersimpan.
                }
            }
            const { exportLaporanPenjualan } = await import('./utils/exportLaporanPenjualan');
            await exportLaporanPenjualan({
                ...entryToExport,
                startDate: dateKeyToWibInstant(entryToExport.startDateKey),
                endDate: dateKeyToWibInstant(entryToExport.endDateKey, true),
            });
            showToast('Laporan berhasil diunduh ulang.', 'success');
        } catch (error) {
            console.error('Gagal mengunduh ulang laporan dari riwayat.', error);
            showToast('Laporan gagal diunduh ulang.', 'error');
        } finally {
            clearButtonLoading(button, 'Unduh ulang');
        }
    });

    exportButton.addEventListener('click', () => {
        const report = getFilteredReport();
        errorMessage.hidden = true;
        errorMessage.textContent = '';
        periodLabel.textContent = `Periode: ${formatDateKey(report.startDateKey)} – ${formatDateKey(report.endDateKey)}`;
        emptyExportNote.hidden = report.sales.length + report.restocks.length + report.alerts.length > 0;
        dialog.showModal();
    });

    cancelButton.addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });

    confirmButton.addEventListener('click', async () => {
        const range = validateCustomRange();
        if (!range.valid) {
            errorMessage.textContent = range.error;
            errorMessage.hidden = false;
            return;
        }
        if (!setButtonLoading(confirmButton, 'Mengekspor...')) return;
        errorMessage.hidden = true;
        errorMessage.textContent = '';

        try {
            let report;
            try {
                const fetched = await fetchReportData(range.startKey, range.endKey);
                report = {
                    period: getPeriodLabel(),
                    startDateKey: fetched.startKey,
                    endDateKey: fetched.endKey,
                    startDate: dateKeyToWibInstant(fetched.startKey),
                    endDate: dateKeyToWibInstant(fetched.endKey, true),
                    sales: fetched.sales,
                    restocks: fetched.restocks,
                    alerts: fetched.alerts,
                };
                const { exportLaporanPenjualan } = await import('./utils/exportLaporanPenjualan');
                await exportLaporanPenjualan(report);
            } catch (error) {
                console.error('Gagal mengekspor laporan penjualan.', error);
                errorMessage.textContent = error?.message || 'Ekspor gagal. Silakan coba lagi.';
                errorMessage.hidden = false;
                showToast(error?.message || 'Ekspor laporan gagal.', 'error');
                return;
            }

            dialog.close();
            try {
                exportHistory = persistExport(report);
                historyPage = 1;
                historyError.hidden = true;
                historyError.textContent = '';
                updatePreview();
                updateReport();
                showToast('Laporan berhasil diunduh.', 'success');
            } catch (error) {
                console.error('Laporan sudah diunduh, tetapi riwayat ekspor tidak dapat disimpan.', error);
                historyError.textContent = 'File berhasil diunduh, tetapi riwayat ekspor tidak dapat disimpan di browser ini.';
                historyError.hidden = false;
                showToast('File diunduh, tetapi riwayat tidak diperbarui.', 'error');
            }
        } finally {
            clearButtonLoading(confirmButton, 'Export Excel');
        }
    });

    try {
        exportHistory = readExportHistory().slice(0, maxHistoryItems);
    } catch (error) {
        console.error('Riwayat ekspor sebelumnya tidak dapat dibaca.', error);
        historyError.textContent = 'Riwayat ekspor sebelumnya tidak dapat dibaca dari browser ini.';
        historyError.hidden = false;
    }

    updateCustomRange();
    updateReport();
    updatePreview();
}
