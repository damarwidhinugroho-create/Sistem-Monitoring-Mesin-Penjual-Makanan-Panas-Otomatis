@php
    $today = now('Asia/Jakarta')->format('Y-m-d');
    [$todayYear, $todayMonth, $todayDay] = array_map('intval', explode('-', $today));
    $availableYears = range($todayYear - 2, $todayYear);
    $months = [
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];
@endphp

<div class="date-range-picker" data-date-range-picker data-start-date="{{ $today }}" data-end-date="{{ $today }}">
    <button
        class="period-picker__trigger report__custom-button"
        type="button"
        aria-expanded="false"
        aria-controls="report-date-range-panel"
        data-date-range-trigger
    >
        <span data-date-range-label>Pilih Tanggal Ekspor</span>
        <svg class="period-picker__chevron" viewBox="0 0 12 12" aria-hidden="true"><path d="m2.5 4.5 3.5 3 3.5-3" /></svg>
    </button>
    <div class="date-range-picker__panel" id="report-date-range-panel" role="group" aria-label="Pilih rentang tanggal" hidden>
        <div class="date-range-picker__calendar">
            <div class="date-range-picker__presets" role="group" aria-label="Periode cepat">
                <button type="button" data-range-preset="today">Hari ini</button>
                <button type="button" data-range-preset="7">7 hari</button>
                <button type="button" data-range-preset="30">30 hari</button>
                <button type="button" data-range-preset="custom" aria-pressed="true">Rentang khusus</button>
            </div>
            <div class="date-range-picker__navigation">
                <button type="button" data-calendar-prev aria-label="Bulan sebelumnya">‹</button>
                <h2 data-calendar-month aria-live="polite"></h2>
                <button type="button" data-calendar-next aria-label="Bulan berikutnya">›</button>
            </div>
            <div class="date-range-picker__grid" role="grid" aria-label="Kalender tanggal">
                <div class="date-range-picker__week" role="row">
                    @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $weekday)
                        <span role="columnheader">{{ $weekday }}</span>
                    @endforeach
                </div>
                <div class="date-range-picker__days" role="presentation" data-calendar-days></div>
            </div>
            <p class="date-range-picker__selection" data-calendar-selection aria-live="polite"></p>
        </div>
        <div class="visually-hidden" aria-hidden="true">
            <select data-calendar-value data-range-start-day tabindex="-1" aria-hidden="true">
                @foreach (range(1, 31) as $day)<option value="{{ $day }}" @selected($day === $todayDay)>{{ $day }}</option>@endforeach
            </select>
            <select data-calendar-value data-range-start-month tabindex="-1" aria-hidden="true">
                @foreach ($months as $index => $month)<option value="{{ $index + 1 }}" @selected($index + 1 === $todayMonth)>{{ $month }}</option>@endforeach
            </select>
            <select data-calendar-value data-range-start-year tabindex="-1" aria-hidden="true">
                @foreach ($availableYears as $year)<option value="{{ $year }}" @selected($year === $todayYear)>{{ $year }}</option>@endforeach
            </select>
            <select data-calendar-value data-range-end-day tabindex="-1" aria-hidden="true">
                @foreach (range(1, 31) as $day)<option value="{{ $day }}" @selected($day === $todayDay)>{{ $day }}</option>@endforeach
            </select>
            <select data-calendar-value data-range-end-month tabindex="-1" aria-hidden="true">
                @foreach ($months as $index => $month)<option value="{{ $index + 1 }}" @selected($index + 1 === $todayMonth)>{{ $month }}</option>@endforeach
            </select>
            <select data-calendar-value data-range-end-year tabindex="-1" aria-hidden="true">
                @foreach ($availableYears as $year)<option value="{{ $year }}" @selected($year === $todayYear)>{{ $year }}</option>@endforeach
            </select>
        </div>
        <p class="date-range-picker__error" role="alert" data-range-error hidden></p>
        <button type="button" data-clear-period>Hapus filter periode</button>
    </div>
</div>
