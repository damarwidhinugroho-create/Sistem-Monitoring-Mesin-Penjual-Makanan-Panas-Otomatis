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
            <label class="history-alert__date-filter">
                <span>Periode</span>
                <input
                    type="date"
                    max="{{ now('Asia/Jakarta')->toDateString() }}"
                    data-alert-date
                    aria-label="Filter tanggal alert"
                >
            </label>
            <div class="history-alert__filters" role="group" aria-label="Filter alert" data-alert-filter>
                <button class="history-alert__filter is-active" type="button" data-filter="all" aria-pressed="true">Semua</button>
                <button class="history-alert__filter" type="button" data-filter="Critical" aria-pressed="false">Critical</button>
                <button class="history-alert__filter" type="button" data-filter="Warning" aria-pressed="false">Warning</button>
            </div>
            <div class="history-alert__filters" role="group" aria-label="Filter status resolved" data-resolved-filter>
                <button class="history-alert__filter is-active" type="button" data-status-filter="all" aria-pressed="true">Semua status</button>
                <button class="history-alert__filter" type="button" data-status-filter="Resolved" aria-pressed="false">Resolved</button>
                <button class="history-alert__filter" type="button" data-status-filter="Unresolved" aria-pressed="false">Unresolved</button>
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
            <div class="history-alert__actions">
                <nav class="pagination history-alert__pagination" aria-label="Halaman riwayat alert" data-alert-pagination></nav>
            </div>
        </div>
    </section>
@endsection
@push('styles')
    @vite('resources/css/riwayat_alert.css')
@endpush
