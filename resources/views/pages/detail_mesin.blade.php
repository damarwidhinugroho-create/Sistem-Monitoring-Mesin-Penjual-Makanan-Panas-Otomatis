@extends('layouts.layout_dashboard')

@section('title', 'Detail Mesin')
@section('breadcrumb', 'MESIN')
@section('page-heading', 'Detail Mesin')
@section('page-subtitle', 'Informasi perangkat, koneksi, dan spesifikasi mesin.')

@section('content')
    <section class="surface machine__hero">
        <x-ikon name="machine" :size="24" />
        <div>
            <x-lencana-status :label="$machine['status']->label()" :status="$machine['status']->value" />
            <div class="machine__hero-title">
                {{ ($machine['details']['machine_code'] ?? '—') !== '—'
                    ? $machine['details']['machine_code'].' - '.$machine['details']['name']
                    : $machine['details']['name'] }}
            </div>
        </div>
        <div class="machine__updated">Terakhir diperbarui<br>{{ $machine['details']['updated_at'] }}</div>
    </section>

    <section class="machine__grid">
        <x-panel class="machine__card" title="Informasi Mesin">
            <div class="machine__line"><span>ID Mesin</span><strong>{{ $machine['details']['machine_id'] }}</strong></div>
            <div class="machine__line"><span>Lokasi</span><strong>{{ $machine['details']['location'] }}</strong></div>
            <div class="machine__line"><span>Status</span><x-lencana-status :label="$machine['status']->label()" :status="$machine['status']->value" /></div>
        </x-panel>
        <x-panel class="machine__card" title="Koneksi">
            <div class="machine__line">
                <span>Sensor IoT</span>
                <x-lencana-status :label="$machine['details']['sensor_status']->label()" :status="$machine['details']['sensor_status']->value" />
            </div>
            <div class="machine__line">
                <span>Suhu Terakhir</span>
                <strong>
                    {{ $machine['details']['temperature'] !== null
                        ? number_format($machine['details']['temperature'], 1, ',', '.').' °C'
                        : 'Belum ada data sensor' }}
                </strong>
            </div>
            <div class="machine__line"><span>Pembacaan Terakhir</span><strong>{{ $machine['details']['temperature_updated_at'] }}</strong></div>
        </x-panel>
        <x-panel class="machine__card" title="Spesifikasi">
            <div class="machine__line"><span>Jumlah Slot</span><strong>{{ $machine['details']['slots'] }}</strong></div>
            <div class="machine__line"><span>Pembayaran</span><strong>{{ $machine['details']['payment'] }}</strong></div>
            <div class="machine__line"><span>Tipe Mesin</span><strong>{{ $machine['details']['machine_type'] }}</strong></div>
        </x-panel>
        {{-- <article class="surface machine__card">
            <h2>Maintenance</h2>
            <div class="machine__line"><span>Pengecekan Terakhir</span><strong>{{ $machine['details']['maintenance_date'] }}</strong></div>
            <div class="machine__line"><span>Oleh</span><strong>{{ $machine['details']['technician'] }}</strong></div>
            <div class="machine__line"><span>Pengecekan Berikutnya</span><strong>{{ $machine['details']['next_maintenance'] }}</strong></div>
        </article> --}}
    </section>
@endsection

@push('styles')
    @vite('resources/css/detail_mesin.css')
@endpush
