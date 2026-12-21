@extends('layouts.layout_login')

@section('title', 'Simulasi Order')
@section('main-class', 'guest-layout--simulation')

@section('content')
    @php
        $simulationUser = auth('operator')->user();
        $hasInventory = count($simulationInventory) > 0;
        $selectedSlotCode = (string) old('slot_code', '');
        $selectedSlot = collect($simulationInventory)->firstWhere('slot_code', $selectedSlotCode);
        $initialQty = max(1, (int) old('qty', 1));
        $initialStock = $selectedSlot ? (int) $selectedSlot['stock'] : null;
        $initialUnitPrice = $selectedSlot ? (int) $selectedSlot['price_value'] : null;
        $initialTotal = $initialUnitPrice !== null ? $initialUnitPrice * $initialQty : null;
        $initialOverStock = $initialStock !== null && $initialQty > $initialStock;
    @endphp

    <div class="sim-order" aria-labelledby="simulation-title">
        <header class="surface sim-order__header">
            <div class="sim-order__header-copy">
                <span class="sim-order__eyebrow">SAJI &middot; SIMULASI ORDER</span>
                <h1 class="sim-order__title" id="simulation-title">Simulasi Pembelian</h1>
                <p class="sim-order__subtitle">Buat order simulasi dari inventory lokal</p>
            </div>

            <div class="sim-order__header-actions">
                <form method="POST" action="{{ route('logout') }}" class="sim-order__logout-form">
                    @csrf
                    <x-tombol type="submit" variant="secondary" class="sim-order__logout">Logout</x-tombol>
                </form>
            </div>
        </header>

        <div class="sim-order__workspace">
            <section class="surface sim-order__card sim-order__card--form" aria-labelledby="simulation-form-title">
                <div class="sim-order__card-header">
                    <div>
                        <h2 class="sim-order__section-title" id="simulation-form-title">Form Order Simulasi</h2>
                        <p class="sim-order__section-desc">Pilih produk dan jumlah pembelian dari stok lokal yang tersedia.</p>
                    </div>
                    <span class="sim-order__payment-badge" aria-label="Metode pembayaran otomatis QRIS">
                        <span class="badge__dot" aria-hidden="true"></span>
                        QRIS (Otomatis)
                    </span>
                </div>

                @if (session('success'))
                    <div class="sim-order__alert sim-order__alert--success" role="status">
                        <span class="sim-order__alert-dot" aria-hidden="true"></span>
                        <span>{{ session('success') }}</span>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="sim-order__alert sim-order__alert--error" role="alert">
                        <span class="sim-order__alert-dot" aria-hidden="true"></span>
                        <div class="sim-order__alert-body">
                            <strong>Simulasi gagal.</strong>
                            @if ($errors->count() === 1)
                                <span>{{ $errors->first() }}</span>
                            @else
                                <ul class="sim-order__alert-list">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>
                @endif

                <form method="POST" action="{{ route('sales.simulate') }}" class="sim-order__form" data-simulation-form>
                    @csrf
                    <input type="hidden" name="machine_id" value="{{ \App\Http\Controllers\ApiController::MACHINE_ID }}">
                    <input type="hidden" name="payment_method" value="qris">

                    <div class="sim-order__fields">
                        <div class="form-field sim-order__field--product">
                            <label class="form-field__label" for="simulation-slot">Slot / Produk</label>
                            <select class="form-control" id="simulation-slot" name="slot_code" required
                                @if (! $hasInventory) disabled @endif>
                                <option value="">Pilih slot / produk</option>
                                @foreach ($simulationInventory as $slot)
                                    <option
                                        value="{{ $slot['slot_code'] }}"
                                        data-slot="{{ $slot['slot_code'] }}"
                                        data-product="{{ $slot['product'] }}"
                                        data-stock="{{ (int) $slot['stock'] }}"
                                        data-price="{{ (int) $slot['price_value'] }}"
                                        data-price-formatted="{{ $slot['price'] }}"
                                        @selected($selectedSlotCode === $slot['slot_code'])
                                    >
                                        {{ $slot['slot_code'] }} · {{ $slot['product'] }} · Stok {{ $slot['stock'] }} · {{ $slot['price'] }}
                                    </option>
                                @endforeach
                            </select>
                            @error('slot_code')
                                <span class="form-error sim-order__field-error">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="form-field sim-order__field--qty">
                            <label class="form-field__label" for="simulation-qty">Jumlah</label>
                            <input class="form-control sim-order__qty-input" id="simulation-qty" name="qty" type="number"
                                min="1" @if ($initialStock !== null && $initialStock > 0) max="{{ $initialStock }}" @endif
                                step="1" inputmode="numeric" value="{{ $initialQty }}" required
                                @if (! $hasInventory) disabled @endif>
                            @error('qty')
                                <span class="form-error sim-order__field-error">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>

                    @if (! $hasInventory)
                        <p class="sim-order__helper">Inventory lokal belum tersedia. Pastikan data produk sudah dimuat.</p>
                    @endif

                    <div class="sim-order__form-footer">
                        <div class="sim-order__payment-note">
                            <span class="sim-order__payment-label">Metode Pembayaran</span>
                            <span class="sim-order__payment-value">QRIS</span>
                        </div>

                        <x-tombol type="submit" variant="primary" class="sim-order__submit" :disabled="! $hasInventory">
                            Proses Simulasi
                        </x-tombol>
                    </div>
                </form>
            </section>

            <aside class="surface sim-order__card sim-order__card--summary" aria-labelledby="simulation-summary-title">
                <h2 class="sim-order__section-title" id="simulation-summary-title">Ringkasan Pembelian</h2>

                <dl class="sim-order__summary-list">
                    <div class="sim-order__summary-row">
                        <dt>Slot / Produk</dt>
                        <dd data-sim-summary-product>
                            {{ $selectedSlot ? $selectedSlot['slot_code'].' · '.$selectedSlot['product'] : 'Belum dipilih' }}
                        </dd>
                    </div>
                    <div class="sim-order__summary-row">
                        <dt>Stok tersisa</dt>
                        <dd data-sim-summary-stock @class(['is-warning' => $initialOverStock])>
                            {{ $initialStock !== null ? $initialStock.' pcs' : '—' }}
                        </dd>
                    </div>
                    <div class="sim-order__summary-row">
                        <dt>Harga satuan</dt>
                        <dd data-sim-summary-price>
                            {{ $selectedSlot ? $selectedSlot['price'] : '—' }}
                        </dd>
                    </div>
                    <div class="sim-order__summary-row">
                        <dt>Jumlah</dt>
                        <dd data-sim-summary-qty>{{ $initialQty }} pcs</dd>
                    </div>
                    <div class="sim-order__summary-row">
                        <dt>Metode bayar</dt>
                        <dd><span class="badge badge--safe sim-order__method-pill">QRIS</span></dd>
                    </div>
                </dl>

                <div class="sim-order__summary-total">
                    <span>Total bayar (QRIS)</span>
                    <strong data-sim-summary-total>
                        {{ $initialTotal !== null ? 'Rp '.number_format($initialTotal, 0, ',', '.') : 'Rp 0' }}
                    </strong>
                </div>

                <p class="sim-order__stock-warning" data-sim-stock-warning role="alert" @if (! $initialOverStock) hidden @endif>
                    @if ($initialOverStock)
                        Jumlah melebihi stok lokal yang tersedia ({{ $initialStock }} pcs).
                    @endif
                </p>
            </aside>
        </div>

        <section class="surface sim-order__card sim-order__card--history" aria-labelledby="simulation-history-title">
            <div class="sim-order__card-header">
                <div>
                    <h2 class="sim-order__section-title" id="simulation-history-title">Riwayat Order Simulasi Lokal</h2>
                    <p class="sim-order__section-desc">Daftar transaksi simulasi terbaru yang tersimpan di database lokal.</p>
                </div>
                <span class="badge badge--neutral sim-order__count-badge">{{ $simulationOrders->count() }} order terbaru</span>
            </div>

            <x-tabel-data class="sim-order__table" :headers="['WAKTU', 'KODE ORDER', 'SLOT / PRODUK', 'JUMLAH', 'METODE', 'TOTAL', 'STATUS']">
                @forelse ($simulationOrders as $order)
                    @php
                        $item = $order->items->first();
                        $payment = $order->payments->first();
                        $rawCreatedAt = $order->getRawOriginal('created_at');
                        $createdLabel = $rawCreatedAt
                            ? \Carbon\Carbon::parse($rawCreatedAt, (string) config('app.timezone', 'UTC'))
                                ->timezone('Asia/Jakarta')
                                ->format('d M Y, H:i')
                            : '—';
                        $methodLabel = strtoupper((string) ($payment?->payment_method ?? 'qris'));
                        $isCompleted = $order->status === 'completed';
                    @endphp
                    <tr>
                        <td>{{ $createdLabel }}</td>
                        <td>
                            <span class="sim-order__order-code" title="{{ $order->order_code }}">
                                {{ \Illuminate\Support\Str::limit($order->order_code, 18, '...') }}
                            </span>
                        </td>
                        <td>
                            @if ($item)
                                <span class="sim-order__slot-tag">{{ $item->slot_id }}</span>
                                {{ $item->product_name }}
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ $item ? $item->qty.' pcs' : '—' }}</td>
                        <td><span class="badge badge--neutral sim-order__method-pill">{{ $methodLabel }}</span></td>
                        <td class="data-table__right sim-order__amount">
                            Rp {{ number_format((float) $order->total_amount, 0, ',', '.') }}
                        </td>
                        <td>
                            <span class="badge {{ $isCompleted ? 'badge--safe' : 'badge--warning' }}">
                                {{ $isCompleted ? 'Selesai' : ucfirst((string) $order->status) }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td class="sales__table-empty" colspan="7">Belum ada order simulasi lokal.</td>
                    </tr>
                @endforelse
            </x-tabel-data>
        </section>
    </div>

    <script>
        (function () {
            const initSimulationSummary = () => {
                const slotSelect = document.getElementById('simulation-slot');
                const qtyInput = document.getElementById('simulation-qty');
                const productEl = document.querySelector('[data-sim-summary-product]');
                const stockEl = document.querySelector('[data-sim-summary-stock]');
                const priceEl = document.querySelector('[data-sim-summary-price]');
                const qtyEl = document.querySelector('[data-sim-summary-qty]');
                const totalEl = document.querySelector('[data-sim-summary-total]');
                const warningEl = document.querySelector('[data-sim-stock-warning]');

                if (!slotSelect || !qtyInput) return;

                if (slotSelect.disabled) {
                    const customTrigger = slotSelect.closest('.custom-select')?.querySelector('.custom-select__trigger');
                    if (customTrigger) customTrigger.disabled = true;
                }

                const formatRupiah = (value) => 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.max(0, Math.round(value)));

                const updateSummary = () => {
                    const option = slotSelect.selectedOptions[0];
                    const hasSelection = Boolean(option && option.value);
                    const rawQty = Number.parseInt(qtyInput.value, 10);
                    const qty = Number.isFinite(rawQty) && rawQty > 0 ? rawQty : 0;

                    if (qtyEl) {
                        qtyEl.textContent = qty + ' pcs';
                    }

                    if (!hasSelection) {
                        qtyInput.removeAttribute('max');
                        if (productEl) productEl.textContent = 'Belum dipilih';
                        if (stockEl) {
                            stockEl.textContent = '—';
                            stockEl.classList.remove('is-warning');
                        }
                        if (priceEl) priceEl.textContent = '—';
                        if (totalEl) totalEl.textContent = 'Rp 0';
                        if (warningEl) {
                            warningEl.hidden = true;
                            warningEl.textContent = '';
                        }
                        return;
                    }

                    const slotCode = option.dataset.slot || option.value;
                    const productName = option.dataset.product || '';
                    const stock = Number.parseInt(option.dataset.stock || '0', 10);
                    const price = Number.parseFloat(option.dataset.price || '0');
                    const priceFormatted = option.dataset.priceFormatted || formatRupiah(price);
                    const overStock = qty > stock;

                    if (stock > 0) {
                        qtyInput.max = String(stock);
                    } else {
                        qtyInput.removeAttribute('max');
                    }

                    if (productEl) productEl.textContent = slotCode + ' · ' + productName;
                    if (stockEl) {
                        stockEl.textContent = stock + ' pcs';
                        stockEl.classList.toggle('is-warning', overStock || stock === 0);
                    }
                    if (priceEl) priceEl.textContent = priceFormatted;
                    if (totalEl) totalEl.textContent = formatRupiah(price * qty);

                    if (warningEl) {
                        if (stock === 0) {
                            warningEl.hidden = false;
                            warningEl.textContent = 'Stok lokal untuk slot ini sedang habis (0 pcs).';
                        } else if (overStock) {
                            warningEl.hidden = false;
                            warningEl.textContent = 'Jumlah melebihi stok lokal yang tersedia (' + stock + ' pcs).';
                        } else {
                            warningEl.hidden = true;
                            warningEl.textContent = '';
                        }
                    }
                };

                slotSelect.addEventListener('change', updateSummary);
                qtyInput.addEventListener('input', updateSummary);
                qtyInput.addEventListener('change', updateSummary);
                updateSummary();
            };

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initSimulationSummary, { once: true });
            } else {
                initSimulationSummary();
            }
        })();
    </script>
@endsection

@push('styles')
    @vite('resources/css/monitoring_penjualan.css')
@endpush
