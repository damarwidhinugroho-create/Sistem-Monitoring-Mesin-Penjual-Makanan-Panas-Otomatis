@extends('layouts.layout_dashboard')

@section('title', 'Monitoring Penjualan')
@section('breadcrumb', 'PENJUALAN')
@section('page-heading', 'Monitoring Penjualan')
@section('page-subtitle', 'Ringkasan transaksi dan performa produk.')

@section('content')
    <div class="sales__heading">
        <nav class="sales__periods" aria-label="Periode penjualan" data-sales-period-filter>
            @foreach ([\App\Enums\SalesPeriod::Hari, \App\Enums\SalesPeriod::Minggu] as $period)
                <a
                    class="chart-card__control {{ $sales['period'] === $period ? 'chart-card__control--active' : '' }}"
                    href="{{ route('sales', ['period' => $period->value]) }}"
                    data-sales-period="{{ $period->value }}"
                    @if ($sales['period'] === $period) aria-current="page" @endif
                >{{ $period->label() }}</a>
            @endforeach
        </nav>
    </div>

    <section class="stat-grid sales__metrics" aria-label="Statistik penjualan">
        <x-kartu-ringkasan
            label="Jumlah transaksi"
            data-sales-metric="transaction_count"
            value="{{ data_get($sales, 'metrics.transaction_count') !== null ? number_format(data_get($sales, 'metrics.transaction_count'), 0, ',', '.') : '0' }}"
            detail="{{ data_get($sales, 'metrics.transaction_count') !== null ? null : 'Data tidak ada/belum tersedia.' }}"
            icon-name="receipt"
        />
        <x-kartu-ringkasan
            label="Total omzet"
            data-sales-metric="total_revenue"
            value="{{ data_get($sales, 'metrics.total_revenue') !== null ? 'Rp'.number_format(data_get($sales, 'metrics.total_revenue'), 0, ',', '.') : 'Rp0' }}"
            detail="{{ data_get($sales, 'metrics.total_revenue') !== null ? null : 'Data tidak ada/belum tersedia.' }}"
            icon-name="money"
        />
        <x-kartu-ringkasan
            label="Persentase makanan terbuang"
            data-sales-metric="waste_percentage"
            value="{{ data_get($sales, 'metrics.waste_percentage') !== null ? number_format(data_get($sales, 'metrics.waste_percentage'), 1, ',', '.').'%' : '0%' }}"
            detail="{{ data_get($sales, 'metrics.waste_percentage') !== null ? 'Berdasarkan data qty terbuang.' : 'Data tidak ada/belum tersedia.' }}"
            icon-name="food"
        />
    </section>

    <section class="sales__chart" aria-label="Grafik penjualan">
        <h2 class="section-heading">Tren Omzet Penjualan</h2>
        @if (data_get($sales, 'chart.values') !== [])
            <canvas
                id="sales-revenue-chart"
                class="chart-card__canvas sales__chart-canvas"
                data-sales-chart
                data-chart-type="bar"
                data-chart-labels='@json(data_get($sales, 'chart.labels', []))'
                data-chart-values='@json(data_get($sales, 'chart.values', []))'
                data-chart-value-format="currency"
                aria-label="Grafik omzet penjualan"
            ></canvas>
            <p class="sales__empty-state" role="status" data-sales-chart-empty hidden>Data tidak ada/belum tersedia.</p>
        @else
            <canvas
                id="sales-revenue-chart"
                class="chart-card__canvas sales__chart-canvas"
                data-sales-chart
                data-chart-type="bar"
                data-chart-labels="[]"
                data-chart-values="[]"
                data-chart-value-format="currency"
                aria-label="Grafik omzet penjualan"
                hidden
            ></canvas>
            <p class="sales__empty-state" role="status" data-sales-chart-empty>Data tidak ada/belum tersedia.</p>
        @endif
    </section>

    <section class="surface sales__products" data-paginated-list data-item-label="produk" data-page-size="5">
        <h2 class="section-heading sales__table-heading">Performa Produk</h2>
        <div class="data-table-wrap">
            <table class="data-table sales__product-table">
                <thead>
                    <tr>
                        <th scope="col">PRODUK</th>
                        <th scope="col">TERJUAL</th>
                        <th scope="col">TOTAL PRODUK</th>
                        <th scope="col">TERBUANG</th>
                        <th scope="col">
                            <div class="sales__column-filter">
                                <span>TERBUANG(%)</span>
                                <select aria-label="Urutkan persentase terbuang" data-sales-waste-sort>
                                    <option value="newest">Semua</option>
                                    <option value="waste_desc">Tertinggi</option>
                                    <option value="waste_asc">Terendah</option>
                                </select>
                            </div>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sales['product_performance'] as $product)
                        <tr
                            data-pagination-row
                            data-waste-rate="{{ data_get($product, 'waste_rate_value', 0) }}"
                            data-latest-timestamp="{{ data_get($product, 'latest_timestamp', 0) }}"
                        >
                            <td>{{ data_get($product, 'product', '-') }}</td>
                            <td>{{ data_get($product, 'sold', '-') }}</td>
                            <td>{{ data_get($product, 'total_products', '-') }}</td>
                            <td>{{ data_get($product, 'wasted', '-') }}</td>
                            <td>{{ data_get($product, 'waste_rate', '-') }}</td>
                        </tr>
                    @empty
                        <tr><td class="sales__table-empty" colspan="5">Data tidak ada/belum tersedia.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="sales__list-footer" data-pagination-controls hidden>
            <p class="sales__list-count" data-pagination-count aria-live="polite"></p>
            <div class="sales__list-actions">
                <nav class="pagination sales__list-pagination" aria-label="Halaman performa produk" data-pagination-nav></nav>
            </div>
        </div>
    </section>

    <section class="surface sales__transactions" data-paginated-list data-item-label="transaksi">
        <h2 class="section-heading sales__table-heading">Riwayat Transaksi</h2>
        <x-tabel-data class="sales__transaction-table" :headers="['TANGGAL', 'NAMA PRODUK', 'HARGA SATUAN', 'TOTAL']">
            @forelse ($sales['transactions'] as $transaction)
                <tr data-pagination-row>
                    <td>{{ data_get($transaction, 'time', '-') }}</td>
                    <td>
                        {{ data_get($transaction, 'product', '-') }}
                        @if (data_get($transaction, 'is_simulated', false))
                            <span class="badge badge--warning sales__simulation-badge">Simulasi</span>
                        @endif
                    </td>
                    <td>{{ data_get($transaction, 'unit_price', '-') }}</td>
                    <td class="data-table__right">{{ data_get($transaction, 'amount', '-') }}</td>
                </tr>
            @empty
                <tr><td class="sales__table-empty" colspan="4">Data tidak ada/belum tersedia.</td></tr>
            @endforelse
        </x-tabel-data>
        <div class="sales__list-footer" data-pagination-controls hidden>
            <p class="sales__list-count" data-pagination-count aria-live="polite"></p>
            <div class="sales__list-actions">
                <x-tombol variant="ghost" data-pagination-view-all>Lihat semua</x-tombol>
                <nav class="pagination sales__list-pagination" aria-label="Halaman riwayat transaksi" data-pagination-nav></nav>
            </div>
        </div>
    </section>
@endsection

@push('styles')
    @vite('resources/css/monitoring_penjualan.css')
@endpush

<script>
    window.operatorSalesPeriods = @json($salesPeriods);
</script>
