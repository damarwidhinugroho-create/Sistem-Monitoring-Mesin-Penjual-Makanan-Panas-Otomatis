<aside class="sidebar" id="operator-sidebar" aria-label="Navigasi utama">
    <div class="sidebar__panel">
        <div class="sidebar__brand">
            <span class="sidebar__logo" aria-hidden="true"><img src="{{ asset('images/branding/logo.png') }}" alt=""></span>
            <span class="sidebar__brand-copy"><strong>Saji</strong></span>
            <button class="sidebar__drawer-close" type="button" data-sidebar-close aria-label="Tutup navigasi">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <path d="m6 6 12 12M18 6 6 18" />
                </svg>
            </button>
        </div>
        <section class="sidebar__account" aria-label="Akun operator">
            <img class="sidebar__avatar" src="{{ asset('images/sidebar/operator-avatar.svg') }}" alt="">
            <span class="sidebar__identity"><strong>Admin Operasional</strong></span>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="sidebar__logout" type="submit" aria-label="Logout"><x-ikon name="logout" /></button>
            </form>
        </section>
        <nav class="sidebar__navigation" aria-label="Workspace">
            <a class="sidebar__item {{ request()->routeIs('dashboard') ? 'sidebar__item--active' : '' }}" href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>
                <x-ikon name="dashboard" :size="20" /><span>Dashboard</span>
            </a>
            <a class="sidebar__item {{ request()->routeIs('inventory') ? 'sidebar__item--active' : '' }}" href="{{ route('inventory') }}" @if(request()->routeIs('inventory')) aria-current="page" @endif>
                <x-ikon name="box" :size="20" /><span>Stok</span>
            </a>
            <a class="sidebar__item {{ request()->routeIs('sales') ? 'sidebar__item--active' : '' }}" href="{{ route('sales') }}" @if(request()->routeIs('sales')) aria-current="page" @endif>
                <x-ikon name="cart" :size="20" /><span>Penjualan</span>
            </a>
            <a class="sidebar__item {{ request()->routeIs('machine') ? 'sidebar__item--active' : '' }}" href="{{ route('machine') }}" @if(request()->routeIs('machine')) aria-current="page" @endif>
                <x-ikon name="machine" :size="20" /><span>Mesin</span>
            </a>
            @php
                $sidebarAlertCounts = \App\Models\Alert::sidebarCounts();
                $criticalCount = $sidebarAlertCounts['critical'] ?? 0;
                $warningCount = $sidebarAlertCounts['warning'] ?? 0;
            @endphp
            <a class="sidebar__item {{ request()->routeIs('alerts') ? 'sidebar__item--active' : '' }}" href="{{ route('alerts') }}" @if(request()->routeIs('alerts')) aria-current="page" @endif>
                <x-ikon name="bell" :size="20" /><span>Alerts</span>
                @if ($criticalCount > 0 || $warningCount > 0)
                    <span class="sidebar__badges">
                        @if ($criticalCount > 0)
                            <span class="sidebar__badge sidebar__badge--critical" aria-label="{{ $criticalCount }} alert critical belum diselesaikan">{{ $criticalCount }}</span>
                        @endif
                        @if ($warningCount > 0)
                            <span class="sidebar__badge sidebar__badge--warning" aria-label="{{ $warningCount }} alert warning belum diselesaikan">{{ $warningCount }}</span>
                        @endif
                    </span>
                @endif
            </a>
            <a class="sidebar__item {{ request()->routeIs('reports') ? 'sidebar__item--active' : '' }}" href="{{ route('reports') }}" @if(request()->routeIs('reports')) aria-current="page" @endif>
                <x-ikon name="report" :size="20" /><span>Laporan</span>
            </a>
        </nav>
        <button class="sidebar__item sidebar__notification-toggle" type="button" data-alert-notification-enable
            data-feed-url="{{ route('alerts.notifications') }}"
            data-alerts-url="{{ route('alerts') }}"
            title="Aktifkan notifikasi alert untuk semua halaman"
            aria-live="polite">
            <x-ikon name="bell" :size="20" /><span data-alert-notification-label>Izinkan notifikasi</span>
        </button>
    </div>
</aside>
