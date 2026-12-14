<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Masuk') — {{ $tenant->name }}</title>
    <link rel="stylesheet" href="{{ asset('css/student.css') }}">
    @include('partials.brand-tokens', ['tenant' => $tenant])
</head>
<body>
<main class="auth-shell">
    <div class="auth-card">
        <div class="brand-bar"></div>
        <div class="auth-header">
            @include('partials.tenant-logo', ['tenant' => $tenant])
        </div>
        <h1 class="auth-title">@yield('heading')</h1>
        <p class="auth-subtitle">@yield('subheading', $tenant->name)</p>
        @yield('content')
    </div>
</main>
</body>
</html>
