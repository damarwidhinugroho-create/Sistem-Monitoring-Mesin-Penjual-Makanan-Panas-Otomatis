@extends('layouts.layout_dashboard')

@section('title', 'Dashboard')
@section('breadcrumb', 'DASHBOARD')
@section('page-heading', 'Dashboard OVERVIEW')
@section('page-subtitle', $machineHeaderSubtitle ?? '')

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
                description="Pendapatan transaksi per jam atau per hari"
                class="dashboard__panel dashboard__panel--sales"
            >
                <x-slot:actions>
                    <label class="dashboard__filter">
                        <span class="visually-hidden">Periode grafik pendapatan</span>
                        <select
                            aria-label="Periode grafik pendapatan"
                            data-dashboard-chart-period
                            data-chart-target="dashboard-sales-hour-chart"
                            data-sales-refresh-url="{{ route('dashboard.temperature', ['include' => 'sales']) }}"
                        >
                            <option
                                value="hour"
                                data-total="Rp{{ number_format($dashboard['sales']['hour']['total_revenue'], 0, ',', '.') }}"
                                data-summary-label="Total 5 jam terakhir"
                            >Per Jam</option>
                            <option
                                value="day"
                                data-total="Rp{{ number_format(array_sum($dashboard['sales']['chart']['day']['values']), 0, ',', '.') }}"
                                data-summary-label="Total hari ini – 5 hari terakhir"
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
                    <label class="dashboard__filter">
                        <span class="visually-hidden">Filter status stok</span>
                        <select aria-label="Filter status stok" data-dashboard-stock-filter>
                            <option value="all">Semua</option>
                            <option value="aman">Aman</option>
                            <option value="rendah">Rendah</option>
                            <option value="habis">Habis</option>
                        </select>
                    </label>
                    <a class="button button--secondary dashboard__action-link" href="{{ route('inventory') }}">
                        Kelola stok
                    </a>
                </x-slot:actions>

                <x-tabel-data :headers="['MENU / SLOT', 'STOK / KAPASITAS', 'KEDALUWARSA', 'STATUS STOK']">
                    @forelse ($dashboard['inventory_preview'] as $index => $inventoryRow)
                        <tr
                            data-dashboard-stock-row
                            data-stock-status="{{ $inventoryRow['status']->value }}"
                            @if ($index >= 4) hidden @endif
                        >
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
                            <td>
                                @if (! empty($inventoryRow['expiry']))
                                    <span class="dashboard__expiry-cell">
                                        <span class="dashboard__expiry-remaining">{{ $inventoryRow['expiry']['remaining'] }}</span>
                                        <x-lencana-status
                                            :label="$inventoryRow['expiry']['status']['label']"
                                            :status="$inventoryRow['expiry']['status']['value']"
                                        />
                                    </span>
                                @else
                                    <span class="dashboard__expiry-unavailable">Belum tersedia</span>
                                @endif
                            </td>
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
                    <tr data-dashboard-stock-empty hidden>
                        <td class="dashboard__table-empty" colspan="4">
                            Tidak ada slot yang sesuai dengan filter.
                        </td>
                    </tr>
                </x-tabel-data>
                @if ($dashboard['inventory_count'] > 0)
                    @php
                        $initialTotalPages = max(1, (int) ceil($dashboard['inventory_count'] / 4));
                    @endphp
                    <footer class="dashboard__list-footer dashboard__stock-pagination" data-dashboard-stock-pagination>
                        <p class="dashboard__list-count" data-dashboard-stock-note aria-live="polite">
                            Menampilkan 1–{{ min(4, $dashboard['inventory_count']) }} dari {{ $dashboard['inventory_count'] }} slot
                        </p>
                        <div class="dashboard__list-actions">
                            <span class="dashboard__page-info" data-dashboard-stock-page-info>
                                Halaman 1 dari {{ $initialTotalPages }}
                            </span>
                            <nav class="dashboard__page-nav" aria-label="Navigasi halaman stok dan kedaluwarsa">
                                <button
                                    type="button"
                                    class="button button--secondary dashboard__page-button"
                                    data-dashboard-stock-prev
                                    disabled
                                >Prev</button>
                                <button
                                    type="button"
                                    class="button button--secondary dashboard__page-button"
                                    data-dashboard-stock-next
                                    @if ($initialTotalPages <= 1) disabled @endif
                                >Next</button>
                            </nav>
                        </div>
                    </footer>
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

    <script>
        (function () {
            const initDashboardStockFilter = () => {
                const filter = document.querySelector('[data-dashboard-stock-filter]');
                const rows = Array.from(document.querySelectorAll('[data-dashboard-stock-row]'));
                const emptyRow = document.querySelector('[data-dashboard-stock-empty]');
                const paginationFooter = document.querySelector('[data-dashboard-stock-pagination]');
                const note = document.querySelector('[data-dashboard-stock-note]');
                const pageInfo = document.querySelector('[data-dashboard-stock-page-info]');
                const prevButton = document.querySelector('[data-dashboard-stock-prev]');
                const nextButton = document.querySelector('[data-dashboard-stock-next]');

                if (!filter || rows.length === 0) {
                    return;
                }

                const pageSize = 4;
                let currentPage = 1;

                const renderPage = () => {
                    const selected = filter.value || 'all';
                    const matchingRows = rows.filter(
                        (row) => selected === 'all' || row.dataset.stockStatus === selected,
                    );
                    const totalItems = matchingRows.length;
                    const totalPages = Math.max(1, Math.ceil(totalItems / pageSize));

                    if (currentPage > totalPages) {
                        currentPage = totalPages;
                    }

                    const startIndex = (currentPage - 1) * pageSize;
                    const endIndex = Math.min(startIndex + pageSize, totalItems);
                    const visibleSet = new Set(matchingRows.slice(startIndex, endIndex));

                    rows.forEach((row) => {
                        row.hidden = !visibleSet.has(row);
                    });

                    if (emptyRow) {
                        emptyRow.hidden = totalItems > 0;
                    }

                    if (paginationFooter) {
                        paginationFooter.hidden = totalItems === 0;
                    }

                    if (note) {
                        if (totalItems === 0) {
                            note.textContent = 'Tidak ada slot yang cocok.';
                        } else {
                            const statusSuffix = selected === 'all'
                                ? ''
                                : ' (' + (filter.selectedOptions[0]?.textContent || selected) + ')';
                            note.textContent = 'Menampilkan ' + (startIndex + 1) + '–' + endIndex + ' dari ' + totalItems + ' slot' + statusSuffix;
                        }
                    }

                    if (pageInfo) {
                        pageInfo.textContent = 'Halaman ' + currentPage + ' dari ' + totalPages;
                    }

                    if (prevButton) {
                        prevButton.disabled = currentPage <= 1;
                    }

                    if (nextButton) {
                        nextButton.disabled = currentPage >= totalPages;
                    }
                };

                filter.addEventListener('change', () => {
                    currentPage = 1;
                    renderPage();
                });

                prevButton?.addEventListener('click', () => {
                    if (currentPage > 1) {
                        currentPage -= 1;
                        renderPage();
                    }
                });

                nextButton?.addEventListener('click', () => {
                    const selected = filter.value || 'all';
                    const matchingCount = rows.filter(
                        (row) => selected === 'all' || row.dataset.stockStatus === selected,
                    ).length;
                    const totalPages = Math.max(1, Math.ceil(matchingCount / pageSize));

                    if (currentPage < totalPages) {
                        currentPage += 1;
                        renderPage();
                    }
                });

                renderPage();
            };

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initDashboardStockFilter, { once: true });
            } else {
                initDashboardStockFilter();
            }
        })();
    </script>
@endsection

@push('styles')
    @vite('resources/css/monitoring_dashboard.css')
@endpush
