@extends('layouts.layout_dashboard')

@section('title', 'Monitoring Penjualan')
@section('breadcrumb', 'PENJUALAN')
@section('page-heading', 'Monitoring Penjualan')
@section('page-subtitle', 'Ringkasan transaksi dan performa produk.')

@section('content')
    <div class="sales__heading">
        <nav class="sales__periods" aria-label="Periode penjualan">
            @foreach (\App\Enums\SalesPeriod::cases() as $period)
                <a class="chart-card__control {{ $sales['period'] === $period ? 'chart-card__control--active' : '' }}" href="{{ route('sales', ['period' => $period->value]) }}">{{ $period->label() }}</a>
            @endforeach
        </nav>
    </div>

    <section class="stat-grid sales__metrics" aria-label="Statistik penjualan">
        <x-kartu-ringkasan label="Jumlah transaksi" value="—" detail="Data order belum tersedia dari API." icon-name="receipt" />
        <x-kartu-ringkasan label="Total omzet" value="—" detail="Data order belum tersedia dari API." icon-name="money" />
        <x-kartu-ringkasan
            label="Persentase makanan terbuang"
            value="—"
            detail="Data belum tersedia dari API."
            icon-name="food"
        />
    </section>

    <section class="sales__chart" aria-label="Grafik penjualan">
        <h2 class="section-heading">Tren Omzet Penjualan</h2>
        <p class="sales__empty-state" role="status">Data order belum tersedia dari API.</p>
    </section>

    <section class="surface sales__products" data-paginated-list data-item-label="produk">
        <h2 class="section-heading sales__table-heading">Performa Produk</h2>
        <x-tabel-data :headers="['PRODUK', 'TERJUAL', 'TERBUANG', 'TERBUANG(%)']">
            @forelse ($sales['product_performance'] as $product)
                <tr data-pagination-row>
                    <td>{{ $product['product'] }}</td>
                    <td>{{ $product['sold'] }}</td>
                    <td>{{ $product['wasted'] }}</td>
                    <td>{{ $product['waste_rate'] }}</td>
                </tr>
            @empty
                <tr><td class="sales__table-empty" colspan="4">Data performa produk belum tersedia dari API.</td></tr>
            @endforelse
        </x-tabel-data>
        <div class="sales__list-footer" data-pagination-controls hidden>
            <p class="sales__list-count" data-pagination-count aria-live="polite"></p>
            <div class="sales__list-actions">
                <x-tombol variant="ghost" data-pagination-view-all>Lihat semua</x-tombol>
                <nav class="pagination sales__list-pagination" aria-label="Halaman performa produk" data-pagination-nav></nav>
            </div>
        </div>
    </section>

    <section class="surface sales__transactions" data-paginated-list data-item-label="transaksi">
        <h2 class="section-heading sales__table-heading">Riwayat Transaksi</h2>
        <x-tabel-data :headers="[]">
            @forelse ($sales['transactions'] as $transaction)
                <tr data-pagination-row>
                    <td>{{ $transaction['time'] }}</td>
                    <td>{{ $transaction['product'] }}</td>
                    <td class="data-table__right">{{ $transaction['amount'] }}</td>
                </tr>
            @empty
                <tr><td class="sales__table-empty" colspan="3">Data order belum tersedia dari API.</td></tr>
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
