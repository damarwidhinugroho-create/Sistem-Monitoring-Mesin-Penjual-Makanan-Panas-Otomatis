@extends('layouts.layout_dashboard')

@section('title', 'History Alert')
@section('breadcrumb', 'ALERTS')
@section('page-heading', 'History Alert')
@section('page-subtitle', 'Riwayat peringatan dan kondisi mesin.')

@section('content')
    <script>
        window.operatorAlertRecords = @js($alerts);
    </script>

    <div class="history-alert__heading">
        <div class="history-alert__toolbar">
            <div class="history-alert__date-picker" data-alert-date-picker data-today="{{ now()->toDateString() }}">
                <button
                    class="history-alert__period-button"
                    type="button"
                    data-alert-date-trigger
                    aria-expanded="false"
                    aria-controls="alert-calendar-panel"
                >
                    <svg viewBox="0 0 16 16" aria-hidden="true"><rect x="2" y="3.5" width="12" height="10.5" rx="1" /><path d="M5 2v3m6-3v3M2 6.5h12" /></svg>
                    <span data-alert-date-label>Filter Tanggal</span>
                </button>
                <div class="history-alert__calendar" id="alert-calendar-panel" role="dialog" aria-label="Pilih tanggal alert" hidden>
                    <div class="history-alert__calendar-heading">
                        <button type="button" data-alert-calendar-prev aria-label="Bulan sebelumnya">&lsaquo;</button>
                        <h2 data-alert-calendar-month></h2>
                        <button type="button" data-alert-calendar-next aria-label="Bulan berikutnya">&rsaquo;</button>
                    </div>
                    <div class="history-alert__calendar-grid history-alert__calendar-weekdays" aria-hidden="true">
                        <span>Min</span><span>Sen</span><span>Sel</span><span>Rab</span><span>Kam</span><span>Jum</span><span>Sab</span>
                    </div>
                    <div class="history-alert__calendar-grid" data-alert-calendar-days></div>
                    <button class="history-alert__calendar-clear" type="button" data-alert-calendar-clear>Hapus filter tanggal</button>
                </div>
            </div>
            <div class="history-alert__filters" data-alert-filters>
                <div class="history-alert__filter-group" role="group" aria-label="Filter prioritas" data-alert-filter-group="priority">
                    <button class="history-alert__filter is-active" type="button" data-filter="all" aria-pressed="true">Semua</button>
                    <button class="history-alert__filter" type="button" data-filter="Critical" aria-pressed="false">Critical</button>
                    <button class="history-alert__filter" type="button" data-filter="Warning" aria-pressed="false">Warning</button>
                </div>
                <div class="history-alert__filter-group" role="group" aria-label="Filter status" data-alert-filter-group="status">
                    <button class="history-alert__filter" type="button" data-filter="Unresolved" aria-pressed="false">Unresolved</button>
                    <button class="history-alert__filter" type="button" data-filter="Resolved" aria-pressed="false">Resolved</button>
                </div>
            </div>
        </div>
    </div>

    <section class="surface history-alert__surface" aria-label="Riwayat alert">
        <x-tabel-data class="history-alert__table" :headers="['ALERT', 'WAKTU', 'PRIORITAS', 'STATUS']">
            <tr data-alert-empty hidden>
                <td class="history-alert__empty" colspan="4">Tidak ada alert untuk filter yang dipilih.</td>
            </tr>
        </x-tabel-data>
        <div class="history-alert__footer" data-alert-controls hidden>
            <p class="history-alert__count" data-alert-count aria-live="polite"></p>
            <nav class="pagination history-alert__pagination" aria-label="Halaman riwayat alert" data-alert-pagination></nav>
        </div>
    </section>
@endsection
@push('styles')
    @vite('resources/css/riwayat_alert.css')
@endpush
