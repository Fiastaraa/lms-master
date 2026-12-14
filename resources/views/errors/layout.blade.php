@php
    $routeTenant = request()->route('tenant');
    $tenant = $routeTenant instanceof \App\Models\Tenant ? $routeTenant : null;
    $homeUrl = $tenant
        ? (auth()->check() ? route('tenant.home', $tenant) : route('tenant.login', $tenant))
        : url('/');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code') — @yield('title')</title>
    <link rel="stylesheet" href="{{ asset('css/student.css') }}">
    @include('partials.brand-tokens', ['tenant' => $tenant])
</head>
<body>
<main class="auth-shell">
    <div class="error-card">
        <div class="brand-bar"></div>
        <span class="error-code">@yield('code')</span>
        <h1 class="error-title">@yield('title')</h1>
        <p class="error-message">@yield('message')</p>
        <a class="btn btn-primary" href="{{ $homeUrl }}">Kembali ke beranda</a>
    </div>
</main>
</body>
</html>
