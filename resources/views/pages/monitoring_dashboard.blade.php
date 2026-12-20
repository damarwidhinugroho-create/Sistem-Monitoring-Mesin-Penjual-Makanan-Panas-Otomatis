@extends('layouts.layout_dashboard')

@section('title', 'Dashboard')
@section('breadcrumb', 'DASHBOARD')
@section('page-heading', 'Dashboard OVERVIEW')
@section('page-subtitle', 'SJI-001 · Grand Indonesia / Pantau sajian, jaga kualitas.')

@section('content')
    @php
        $slotSummary = $dashboard['slot_summary'];
        $renderedAt = $dashboard['rendered_at']->locale('id');
        $slotStatusLabels = [
            'aman' => 'Aman',
            'rendah' => 'Rendah',
            'habis' => 'Habis',
        ];
    @endphp

    <div
        class="dashboard__content"
        data-temperature-refresh-url="{{ route('dashboard.temperature') }}"
        data-temperature-refresh-interval="5000"
    >
        <div class="dashboard__toolbar">
            <div class="dashboard__meta" aria-label="Waktu saat ini">
                <time datetime="{{ $renderedAt->toIso8601String() }}" data-dashboard-clock>
                    Waktu saat ini {{ $renderedAt->translatedFormat('l, d F Y · H.i') }} WIB
                </time>
            </div>
        </div>

        <x-alert
            class="dashboard__temperature-alert"
            message="Sensor suhu tidak mengirim data selama 3 menit. Nilai suhu akan disembunyikan sampai data terbaru diterima. Segera periksa sensor suhu."
            data-temperature-alert
            role="alert"
            :hidden="!$dashboard['sales']['temperature']['is_stale']"
        />

        <section
            class="dashboard__overview dashboard__overview--{{ $slotSummary['overview_status'] }}"
            aria-label="Ringkasan dashboard"
        >
            <div class="stat-grid dashboard__summary" aria-label="Statistik ringkasan">
                <x-kartu-ringkasan
                    label="Pendapatan hari ini"
                    :value="$dashboard['sales']['today']['revenue'] !== null
                        ? 'Rp'.number_format($dashboard['sales']['today']['revenue'], 0, ',', '.')
                        : 'Rp0'"
                    icon-name="money"
                    class="dashboard__summary-card"
                />
                <x-kartu-ringkasan
                    label="Pesanan hari ini"
                    :value="$dashboard['sales']['today']['orders'] !== null
                        ? number_format($dashboard['sales']['today']['orders'], 0, ',', '.')
                        : '0'"
                    :detail="$dashboard['sales']['today']['average_order'] !== null
                        ? 'Rata-rata Rp'.number_format($dashboard['sales']['today']['average_order'], 0, ',', '.')
                        : 'Data tidak ada/belum tersedia.'"
                    icon-name="receipt"
                    class="dashboard__summary-card"
                />
                <x-kartu-ringkasan
                    label="Stok tersedia"
                    :value="$slotSummary['total'] > 0 ? $slotSummary['filled'].' / '.$slotSummary['total'] : '—'"
                    :detail="$slotSummary['percent'] !== null
                        ? $slotSummary['percent'].'% terisi · '.$slotSummary['empty'].' slot kosong'
                        : 'Data slot tidak tersedia dari API.'"
                    icon-name="box"
                    class="dashboard__summary-card"
                />
                <x-kartu-ringkasan
                    label="Suhu mesin"
                    :value="$dashboard['sales']['temperature']['value'] !== null
                        ? number_format($dashboard['sales']['temperature']['value'], 1, ',', '.').' °C'
                        : '—'"
                    :detail="$dashboard['sales']['temperature']['status']"
                    :meta="$dashboard['sales']['temperature']['device_id']
                        ? $dashboard['sales']['temperature']['device_id']
                            .($dashboard['sales']['temperature']['recorded_at']
                                ? ' · '.$dashboard['sales']['temperature']['recorded_at']
                                : '')
                        : $dashboard['sales']['temperature']['recorded_at']"
                    icon-name="thermometer"
                    class="dashboard__summary-card"
                    data-temperature-reading
                    data-temperature-device-id="{{ $dashboard['sales']['temperature']['device_id'] }}"
                    data-temperature-is-stale="{{ $dashboard['sales']['temperature']['is_stale'] ? 'true' : 'false' }}"
                    data-temperature-last-reading="{{ $dashboard['sales']['temperature']['recorded_at'] }}"
                />
            </div>
        </section>

        <section class="dashboard__split-grid dashboard__split-grid--charts" aria-label="Grafik pendapatan dan riwayat suhu mesin">
            <x-panel
                title="Grafik pendapatan"
                description="Pendapatan transaksi selesai per jam atau per hari kerja."
                class="dashboard__panel dashboard__panel--sales"
            >
                <x-slot:actions>
                    <label class="dashboard__filter">
                        <span class="visually-hidden">Periode grafik pendapatan</span>
                        <select
                            aria-label="Periode grafik pendapatan"
                            data-dashboard-chart-period
                            data-chart-target="dashboard-sales-hour-chart"
                        >
                            <option
                                value="hour"
                                data-total="Rp{{ number_format($dashboard['sales']['hour']['total_revenue'], 0, ',', '.') }}"
                                data-summary-label="Total 5 jam terakhir"
                            >Per Jam</option>
                            <option
                                value="day"
                                data-total="Rp{{ number_format(array_sum($dashboard['sales']['chart']['day']['values']), 0, ',', '.') }}"
                                data-summary-label="Total Senin sampai Jumat"
                            >Per Hari</option>
                        </select>
                    </label>
                </x-slot:actions>
                <div class="dashboard__sales-summary" aria-label="Ringkasan pendapatan grafik">
                    <div>
                        <span data-dashboard-sales-label>Total 5 jam terakhir</span>
                        <strong data-dashboard-sales-total>Rp{{ number_format($dashboard['sales']['hour']['total_revenue'], 0, ',', '.') }}</strong>
                    </div>
                </div>
                <div class="chart-card__plot dashboard__sales-chart">
                    <canvas
                        id="dashboard-sales-hour-chart"
                        class="chart-card__canvas"
                        data-chart-type="bar"
                        data-chart-labels='@json($dashboard['sales']['chart']['hour']['labels'])'
                        data-chart-values='@json($dashboard['sales']['chart']['hour']['values'])'
                        data-chart-alt-labels='@json($dashboard['sales']['chart']['day']['labels'])'
                        data-chart-alt-values='@json($dashboard['sales']['chart']['day']['values'])'
                        data-chart-value-format="currency"
                        aria-label="Grafik pendapatan lima jam terakhir"
                        role="img"
                    ></canvas>
                </div>
            </x-panel>

            <x-panel
                title="Suhu perangkat IoT · 24 jam terakhir"
                description="Rata-rata pembacaan aktual dari perangkat per jam."
                class="dashboard__panel dashboard__panel--temperature"
            >
                <div class="chart-card__plot dashboard__temperature-chart">
                    <canvas
                        id="dashboard-temperature-chart"
                        class="chart-card__canvas"
                        data-chart-type="line"
                        data-chart-labels='@json($dashboard['sales']['temperature']['chart']['labels'])'
                        data-chart-values='@json($dashboard['sales']['temperature']['chart']['values'])'
                        data-chart-value-format="temperature"
                        aria-label="Grafik rata-rata suhu perangkat IoT per jam selama 24 jam terakhir, dalam derajat Celsius"
                        role="img"
                    ></canvas>
                </div>
                @if ($dashboard['sales']['temperature']['recorded_at'] === null)
                    <p data-temperature-empty role="status">Belum ada pembacaan suhu dari perangkat IoT.</p>
                @endif
            </x-panel>
        </section>

        <section class="dashboard__split-grid" aria-label="Stok dan ketersediaan slot">
            <x-panel
                title="Stok & kedaluwarsa"
                :description="$slotSummary['total'] > 0
                    ? number_format($slotSummary['total_stock'], 0, ',', '.').' porsi tersedia · '.$slotSummary['product_count'].' menu'
                    : 'Data stok belum tersedia dari API.'"
                class="dashboard__panel dashboard__panel--expiry"
            >
                <x-slot:actions>
                    <a class="button button--secondary dashboard__action-link" href="{{ route('inventory') }}">
                        Kelola stok
                    </a>
                </x-slot:actions>

                <x-tabel-data :headers="['MENU / SLOT', 'STOK / KAPASITAS', 'KEDALUWARSA', 'STATUS STOK']">
                    @forelse ($dashboard['inventory_preview'] as $inventoryRow)
                        <tr>
                            <td>
                                <span class="dashboard__inventory-product">
                                    <strong>{{ $inventoryRow['product'] }}</strong>
                                    <span>Slot {{ $inventoryRow['code'] }}</span>
                                </span>
                            </td>
                            <td>
                                {{ number_format($inventoryRow['stock'], 0, ',', '.') }}
                                /
                                {{ $inventoryRow['capacity'] > 0
                                    ? number_format($inventoryRow['capacity'], 0, ',', '.')
                                    : '—' }}
                                porsi
                            </td>
                            <td><span class="dashboard__expiry-unavailable">Belum tersedia</span></td>
                            <td>
                                <x-lencana-status
                                    :label="$inventoryRow['status']->label()"
                                    :status="$inventoryRow['status']->value"
                                />
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="dashboard__table-empty" colspan="4">
                                Data inventory belum tersedia dari API.
                            </td>
                        </tr>
                    @endforelse
                </x-tabel-data>
                @if ($dashboard['inventory_count'] > count($dashboard['inventory_preview']))
                    <p class="dashboard__inventory-note">
                        Menampilkan {{ count($dashboard['inventory_preview']) }} dari {{ $dashboard['inventory_count'] }} slot,
                        diurutkan dari stok terendah.
                    </p>
                @endif
            </x-panel>

            <x-panel title="Ketersediaan slot" class="dashboard__panel dashboard__panel--slots">
                <x-slot:actions>
                    <strong class="dashboard__slot-total" aria-label="Jumlah slot terisi dari total slot">
                        {{ $slotSummary['total'] > 0 ? $slotSummary['filled'].'/'.$slotSummary['total'] : '—' }}
                    </strong>
                </x-slot:actions>

                <p class="dashboard__slot-description">Data ini berdasarkan stok dari API.</p>
                @if (count($dashboard['slots']) > 0)
                    <div class="dashboard__slot-grid" role="list" aria-label="Ketersediaan slot mesin">
                        @foreach ($dashboard['slots'] as $slot)
                            @php
                                $slotCode = $slot['code'] ?? 'Kode tidak tersedia';
                                $slotStatusLabel = $slotStatusLabels[$slot['status']];
                                $slotProduct = $slot['product'] ?? 'Nama menu tidak tersedia';
                            @endphp
                            <div
                                class="dashboard__slot dashboard__slot--{{ $slot['status'] }}"
                                role="listitem"
                                title="Slot {{ $slotCode }} · {{ $slotProduct }} · {{ $slot['stock'] }} porsi · {{ $slotStatusLabel }}"
                                aria-label="Slot {{ $slotCode }}, {{ $slotProduct }}, {{ $slot['stock'] }} porsi, {{ $slotStatusLabel }}"
                            >
                                <span>{{ $slot['code'] ?? '—' }}</span>
                                <span class="visually-hidden">{{ $slotStatusLabel }}</span>
                            </div>
                        @endforeach
                    </div>

                    <ul class="dashboard__slot-legend" aria-label="Legenda status slot">
                        <li>
                            <span class="dashboard__legend-marker dashboard__legend-marker--aman" aria-hidden="true"></span>
                            Aman <strong>{{ $slotSummary['status_counts']['aman'] }}</strong>
                        </li>
                        <li>
                            <span class="dashboard__legend-marker dashboard__legend-marker--rendah" aria-hidden="true"></span>
                            Rendah <strong>{{ $slotSummary['status_counts']['rendah'] }}</strong>
                        </li>
                        <li>
                            <span class="dashboard__legend-marker dashboard__legend-marker--habis" aria-hidden="true"></span>
                            Habis <strong>{{ $slotSummary['status_counts']['habis'] }}</strong>
                        </li>
                    </ul>
                @else
                    <div class="dashboard__empty-state" role="status">
                        <x-ikon name="box" size="24" />
                        <p>Data slot belum tersedia dari API.</p>
                    </div>
                @endif
            </x-panel>
        </section>
    </div>
@endsection

@push('styles')
    @vite('resources/css/monitoring_dashboard.css')
@endpush
