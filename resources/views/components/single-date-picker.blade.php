@props([
    'label' => 'Periode',
])

@php
    $today = now('Asia/Jakarta')->toDateString();
@endphp

<div class="single-date-picker" data-single-date-picker>
    <span class="single-date-picker__label">{{ $label }}</span>
    <input
        type="date"
        max="{{ $today }}"
        class="single-date-picker__native"
        {{ $attributes }}
        hidden
        aria-hidden="true"
        tabindex="-1"
    >
    <button
        type="button"
        class="single-date-picker__trigger"
        data-single-date-trigger
        aria-haspopup="dialog"
        aria-expanded="false"
    >
        <span data-single-date-value>Semua tanggal</span>
        <svg viewBox="0 0 16 16" aria-hidden="true">
            <rect x="2" y="3.5" width="12" height="10.5" rx="1"/>
            <path d="M5 2v3M11 2v3M2 6.5h12"/>
        </svg>
    </button>
    <div class="single-date-picker__panel" role="dialog" aria-label="Pilih tanggal" data-single-date-panel hidden>
        <div class="single-date-picker__navigation">
            <button type="button" data-single-date-prev aria-label="Bulan sebelumnya">‹</button>
            <strong data-single-date-month aria-live="polite"></strong>
            <button type="button" data-single-date-next aria-label="Bulan berikutnya">›</button>
        </div>
        <div class="single-date-picker__week" aria-hidden="true">
            <span>Sen</span><span>Sel</span><span>Rab</span><span>Kam</span><span>Jum</span><span>Sab</span><span>Min</span>
        </div>
        <div class="single-date-picker__days" data-single-date-days></div>
        <button type="button" class="single-date-picker__clear" data-single-date-clear>Hapus filter periode</button>
    </div>
</div>
