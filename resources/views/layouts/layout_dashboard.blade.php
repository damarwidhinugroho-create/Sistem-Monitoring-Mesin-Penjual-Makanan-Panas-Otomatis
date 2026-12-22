<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard Operator')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/gaya-umum.css', 'resources/js/app.js', 'resources/js/pageNavigation.js'])
    @vite('resources/js/pageMotion.js')
    @stack('styles')
</head>
<body>
    <div class="operator-layout" data-page-enter-gate>
        <button class="sidebar-backdrop" type="button" data-sidebar-close aria-label="Tutup navigasi" tabindex="-1"></button>
        <x-sidebar :machine-status="$machineStatus" />
        <main class="operator-main">
            <header class="operator-header">
                <div class="operator-header__copy">
                    <button class="sidebar-toggle" type="button" data-sidebar-open aria-controls="operator-sidebar" aria-expanded="false" aria-label="Buka navigasi">
                        <span></span><span></span><span></span>
                    </button>
                    <div>
                        <p class="operator-header__breadcrumb">OPERASIONAL / @yield('breadcrumb', 'DASHBOARD')</p>
                        <h1 class="page-title">@yield('page-heading', 'Panel Operator')</h1>
                        @hasSection('page-subtitle')
                            <p class="page-subtitle">@yield('page-subtitle')</p>
                        @endif
                    </div>
                </div>
                <div class="operator-header__tools">
                    <span class="operator-header__live operator-header__live--{{ $machineStatus->value }}">
                        <i aria-hidden="true"></i> {{ $machineStatus->label() }}
                    </span>
                    <a class="operator-header__notification" href="{{ route('alerts') }}" aria-label="Lihat History Alert">
                        <x-ikon name="bell" />
                    </a>
                    <span class="operator-header__user">
                        <span class="operator-header__avatar">B</span>
                        <span>Budi</span>
                    </span>
                </div>
            </header>
            <section class="operator-content">
                @php
                    $initialCriticalAlerts = \App\Models\Alert::criticalBannerAlerts();
                @endphp
                <div
                    class="critical-alert-banner-stack"
                    data-critical-alert-stack
                    data-initial-critical-alerts='@json($initialCriticalAlerts)'
                    @if ($initialCriticalAlerts === []) hidden @endif
                >
                    @foreach ($initialCriticalAlerts as $criticalAlert)
                        <div class="critical-alert-banner" data-critical-alert-id="{{ $criticalAlert['id'] }}" role="alert">
                            <a class="critical-alert-banner__link" href="{{ $criticalAlert['url'] }}">
                                <span class="critical-alert-banner__dot" aria-hidden="true"></span>
                                <span class="critical-alert-banner__message">{{ $criticalAlert['message'] }}</span>
                            </a>
                            <button
                                type="button"
                                class="critical-alert-banner__dismiss"
                                data-critical-alert-dismiss="{{ $criticalAlert['id'] }}"
                                aria-label="Tutup peringatan"
                            >&times;</button>
                        </div>
                    @endforeach
                </div>
                <div class="page-loading" data-page-loading hidden aria-hidden="true">
                    <div class="page-loading__main" aria-hidden="true">
                        <header class="page-loading__heading">
                            <span class="skeleton skeleton--text page-loading__title"></span>
                            <span class="skeleton skeleton--text page-loading__toolbar"></span>
                        </header>
                        <section class="page-loading__stats">
                            <span class="skeleton skeleton--card page-loading__stat"></span>
                            <span class="skeleton skeleton--card page-loading__stat"></span>
                            <span class="skeleton skeleton--card page-loading__stat"></span>
                            <span class="skeleton skeleton--card page-loading__stat"></span>
                        </section>
                        <section class="page-loading__content">
                            <span class="skeleton skeleton--card page-loading__panel"></span>
                            <span class="skeleton skeleton--card page-loading__panel"></span>
                            <span class="skeleton skeleton--card page-loading__panel"></span>
                            <span class="skeleton skeleton--card page-loading__panel"></span>
                        </section>
                    </div>
                    <span class="visually-hidden" role="status" aria-live="polite">Memuat halaman berikutnya</span>
                </div>
                @yield('content')
            </section>
            <footer class="operator-footer">
                <span>SAJI · MONITORING SISTEM VENDING MACHINE MAKANAN PANAS</span>
                <span>Panel Operator</span>
            </footer>
        </main>
    </div>
</body>
</html>
