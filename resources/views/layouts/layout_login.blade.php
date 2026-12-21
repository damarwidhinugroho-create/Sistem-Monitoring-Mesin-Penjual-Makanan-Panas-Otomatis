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
    <main class="guest-layout @yield('main-class')">
        @yield('content')
    </main>
    <div class="login-transition" data-login-transition hidden aria-hidden="true" role="status">
        <span class="login-transition__spinner" aria-hidden="true"></span>
        <strong class="login-transition__brand">SAJI!</strong>
        <span>Menyiapkan Dashboard...</span>
    </div>
</body>
</html>
