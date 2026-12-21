<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Beranda') — {{ $tenant->name }}</title>
    <link rel="stylesheet" href="{{ asset('css/student.css') }}">
    @include('partials.brand-tokens', ['tenant' => $tenant])
    @livewireStyles
</head>
<body>
<header class="student-header">
    <div class="student-header-accent"></div>
    <div class="student-header-inner">
        <a href="{{ route('tenant.home', $tenant) }}" style="text-decoration: none;">
            @include('partials.tenant-logo', ['tenant' => $tenant])
        </a>
        <div class="student-user-bar">
            <span class="role-pill">{{ $roleLabel ?? 'Siswa' }}</span>
            <form method="POST" action="{{ route('tenant.logout', $tenant) }}" style="margin: 0;">
                @csrf
                <button type="submit" class="btn btn-outline">Keluar</button>
            </form>
        </div>
    </div>
</header>

<main class="student-main">
    @include('partials.grace-banner', ['message' => app(\App\Support\TenantAccess::class)->graceWarning($tenant)])
    @yield('content')
</main>

@livewireScripts
</body>
</html>
