<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Login Operator')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/gaya-umum.css', 'resources/js/app.js', 'resources/js/pageMotion.js'])
    @stack('styles')
</head>
<body>
    <main class="guest-layout">
        <div class="page-loading guest-page-loading" data-page-loading aria-hidden="false">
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
    </main>
</body>
</html>
