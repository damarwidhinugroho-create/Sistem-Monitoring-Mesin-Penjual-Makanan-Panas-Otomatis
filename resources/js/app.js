import './bootstrap';
import './interactions';
import './alertNotifications.js';
import './sessionTimeout.js';

if (document.querySelector('[data-dashboard-stage]')) {
    import('./dashboardSkeleton.js');
}

const hasSalesPeriodFilter = Boolean(document.querySelector('[data-sales-period-filter]'));
const hasCharts = Boolean(document.querySelector('canvas[data-chart-type]'));

if (hasCharts) {
    import('./charts.js').then(() => {
        if (hasSalesPeriodFilter) {
            import('./salesFilter.js');
        }
    });
} else if (hasSalesPeriodFilter) {
    import('./salesFilter.js');
}

if (document.querySelector('[data-alert-filter]')) {
    import('./periodPicker.js');
    import('./riwayatAlert.js');
}

if (document.querySelector('[data-single-date-picker]')) {
    import('./singleDatePicker.js');
}

if (document.querySelector('[data-report-page]')) {
    import('./periodPicker.js');
    import('./laporanPenjualan.js');
}

if (document.querySelector('[data-paginated-list]')) {
    import('./inventoryTables.js');
}

if (document.querySelector('[data-slot-grid-wrapper]')) {
    import('./inventorySlots.js');
}

if (document.querySelector('select:not([data-calendar-value])')) {
    import('./customSelect.js');
}

document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.passwordToggle);
        if (!input) {
            return;
        }
        const visible = input.type === 'text';
        input.type = visible ? 'password' : 'text';
        button.classList.add('is-changing');
        window.setTimeout(() => {
            button.textContent = visible ? 'LIHAT' : 'HIDE';
            button.classList.remove('is-changing');
        }, window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 90);
        button.setAttribute('aria-label', visible ? 'Lihat password' : 'Sembunyikan password');
        button.setAttribute('aria-pressed', String(!visible));
        input.focus();
    });
});
