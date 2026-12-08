@php
    $brand = $tenant->primary_color ?? '#1D4ED8';
    if (! is_string($brand) || preg_match('/\A#[0-9A-Fa-f]{6}\z/', $brand) !== 1) {
        $brand = '#1D4ED8';
    }
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Masuk') — {{ $tenant->name }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: Figtree, ui-sans-serif, system-ui, sans-serif;
            font-size: 16px;
            line-height: 1.5;
            background: #f4f7fb;
            color: #0f172a;
        }
        main {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
        }
        .card {
            width: 100%;
            max-width: 420px;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 28px 24px;
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
        }
        .brand {
            height: 8px;
            border-radius: 999px;
            background: {{ $brand }};
            margin-bottom: 20px;
        }
        h1 { font-size: 1.5rem; line-height: 1.3; margin: 0 0 4px; }
        .muted { color: #475569; margin: 0 0 20px; }
        label { display: block; font-weight: 600; margin-bottom: 6px; }
        input[type="text"], input[type="password"], input[type="email"] {
            width: 100%;
            font: inherit;
            padding: 12px 14px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            background: #fff;
            color: #0f172a;
        }
        input:focus { outline: 3px solid {{ $brand }}33; border-color: {{ $brand }}; }
        .field { margin-bottom: 16px; }
        .check { display: flex; gap: 8px; align-items: center; margin-bottom: 16px; }
        button, .button {
            display: inline-flex;
            width: 100%;
            justify-content: center;
            font: inherit;
            font-weight: 700;
            color: #fff;
            background: {{ $brand }};
            border: 0;
            border-radius: 10px;
            padding: 12px 16px;
            cursor: pointer;
            text-decoration: none;
        }
        button:focus-visible, a:focus-visible { outline: 3px solid {{ $brand }}; outline-offset: 2px; }
        .alert, .status {
            border-radius: 10px;
            padding: 12px 14px;
            margin-bottom: 16px;
        }
        .alert { background: #fef2f2; color: #991b1b; }
        .status { background: #ecfdf5; color: #065f46; }
        .links { margin-top: 16px; display: flex; justify-content: space-between; gap: 12px; }
        .links a { color: {{ $brand }}; font-weight: 600; }
        .role { margin: 8px 0 20px; color: #334155; }
    </style>
</head>
<body>
<main>
    <div class="card">
        <div class="brand"></div>
        <h1>@yield('heading')</h1>
        <p class="muted">{{ $tenant->name }}</p>
        @yield('content')
    </div>
</main>
</body>
</html>
