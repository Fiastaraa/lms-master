<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>LMS Master</title>
    <link rel="stylesheet" href="{{ asset('css/student.css') }}">
    <style>
        .home-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 8px;
        }
        .home-actions .btn-primary {
            width: auto;
        }
        .home-note {
            margin-top: 28px;
            max-width: 38rem;
            color: var(--brand-muted);
            font-size: 1rem;
        }
        .home-foot {
            margin-top: 48px;
            color: var(--brand-muted);
            font-size: 0.95rem;
        }
    </style>
</head>
<body>
<header class="student-header">
    <div class="student-header-accent"></div>
    <div class="student-header-inner">
        <span class="tenant-logo-slot">
            <span class="tenant-logo-badge" aria-hidden="true">LM</span>
            <span class="tenant-logo-name">LMS Master</span>
        </span>
        <a class="btn btn-outline" href="{{ url('/bimbel-ktn/login') }}">Masuk</a>
    </div>
</header>

<main class="student-main">
    <section class="welcome-banner">
        <h1>Ruang belajar Bimbel KTN</h1>
        <p>Siswa masuk dengan username dari admin bimbel. Guru, mentor, dan staf masuk dengan email.</p>
    </section>

    <div class="home-actions">
        <a class="btn btn-primary" href="{{ url('/bimbel-ktn/login') }}">Masuk Bimbel KTN</a>
        <a class="btn btn-outline" href="{{ url('/super/login') }}">Panel platform</a>
    </div>

    <p class="home-note">
        Bimbel lain punya alamat sendiri. Setelah nama lembaga, tambahkan <strong>/login</strong>.
        Contoh untuk Bimbel KTN: <a href="{{ url('/bimbel-ktn/login') }}">/bimbel-ktn/login</a>.
    </p>

    <p class="home-foot">LMS Master</p>
</main>
</body>
</html>
