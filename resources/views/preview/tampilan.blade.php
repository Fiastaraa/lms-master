<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pratinjau Tampilan LMS Master</title>
    <link rel="stylesheet" href="{{ asset('css/preview-gallery.css') }}">
    <link rel="stylesheet" href="{{ asset('css/student.css') }}">
    @if ($tenant)
        @include('partials.brand-tokens', ['tenant' => $tenant])
    @endif
</head>
<body class="preview-page">
<div class="preview-wrap">
    <header class="preview-hero">
        <h1>Pratinjau tampilan LMS</h1>
        <p>
            Halaman ini hanya muncul di lingkungan <strong>local</strong>.
            Klik tombol per peran untuk langsung masuk dengan data demo, atau lihat cuplikan statis di bawah.
        </p>
        @if (session('preview_error'))
            <div class="preview-alert">{{ session('preview_error') }}</div>
        @endif
    </header>

    <span class="preview-frame-label">Masuk cepat (kata sandi: password)</span>
    <div class="preview-actions" style="margin-bottom:24px;">
        <form method="POST" action="{{ route('preview.demo-login') }}" style="margin:0;">
            @csrf
            <input type="hidden" name="role" value="siswa">
            <button type="submit" class="preview-btn preview-btn--primary">Buka sebagai Siswa</button>
        </form>
        <form method="POST" action="{{ route('preview.demo-login') }}" style="margin:0;">
            @csrf
            <input type="hidden" name="role" value="guru">
            <button type="submit" class="preview-btn preview-btn--soft">Dashboard Guru</button>
        </form>
        <form method="POST" action="{{ route('preview.demo-login') }}" style="margin:0;">
            @csrf
            <input type="hidden" name="role" value="mentor">
            <button type="submit" class="preview-btn preview-btn--soft">Dashboard Mentor</button>
        </form>
        <form method="POST" action="{{ route('preview.demo-login') }}" style="margin:0;">
            @csrf
            <input type="hidden" name="role" value="admin">
            <button type="submit" class="preview-btn preview-btn--soft">Admin Tenant</button>
        </form>
        <form method="POST" action="{{ route('preview.demo-login') }}" style="margin:0;">
            @csrf
            <input type="hidden" name="role" value="super">
            <button type="submit" class="preview-btn preview-btn--ghost">Super Admin</button>
        </form>
    </div>

    <div class="preview-grid preview-grid--two">
        <section class="preview-panel">
            <h2>Dashboard Siswa</h2>
            <p>Ringkasan kursus, rata-rata progres, dan nilai kuis terakhir — lalu kartu kursus di bawahnya.</p>

            <div class="preview-student-shell">
                <header class="student-header">
                    <div class="student-header-accent"></div>
                    <div class="student-header-inner">
                        @if ($tenant)
                            @include('partials.tenant-logo', ['tenant' => $tenant])
                        @else
                            <span class="tenant-wordmark">Bimbel KTN</span>
                        @endif
                        <div class="student-user-bar">
                            <span class="role-pill">Siswa</span>
                        </div>
                    </div>
                </header>
                <main class="student-main">
                    <section class="welcome-banner">
                        <h1>Halo, Siswa Demo</h1>
                        <p>Selamat datang di Bimbel KTN. Pilih kursusmu di bawah ini untuk mulai belajar!</p>
                    </section>

                    <section aria-label="Cuplikan ringkasan">
                        <div class="student-summary-grid">
                            <div class="student-stat-card">
                                <span class="student-stat-icon" aria-hidden="true">📚</span>
                                <span class="student-stat-label">Kursus berjalan</span>
                                <strong class="student-stat-value">1</strong>
                            </div>
                            <div class="student-stat-card">
                                <span class="student-stat-icon" aria-hidden="true">📈</span>
                                <span class="student-stat-label">Rata-rata progres</span>
                                <strong class="student-stat-value">100%</strong>
                            </div>
                            <div class="student-stat-card">
                                <span class="student-stat-icon" aria-hidden="true">🏆</span>
                                <span class="student-stat-label">Nilai kuis terakhir</span>
                                <strong class="student-stat-value">100%</strong>
                                <span class="student-stat-meta">Kuis Bilangan · Lulus</span>
                            </div>
                        </div>

                        <div class="section-heading">
                            <h2>Kursus Saya</h2>
                            <span class="courses-count-pill">1 kursus</span>
                        </div>

                        <article class="course-card" style="max-width: 360px;">
                            <div class="course-cover-placeholder" aria-hidden="true">MA</div>
                            <div class="course-card-body">
                                <h3 class="course-card-title">Matematika Dasar</h3>
                                <p class="course-card-desc">Kursus contoh untuk pratinjau dashboard siswa.</p>
                                <div class="course-meta">
                                    <span class="course-meta-chip">1 modul</span>
                                    <span class="course-meta-chip">Guru: Guru Demo</span>
                                    <span class="course-meta-chip">Kuis terakhir: 100%</span>
                                </div>
                                <div class="progress-block">
                                    <div class="progress-header">
                                        <span>Progres belajar</span>
                                        <span>100%</span>
                                    </div>
                                    <div class="progress-track" role="progressbar" aria-valuenow="100" aria-valuemin="0" aria-valuemax="100">
                                        <div class="progress-fill" style="width: 100%;"></div>
                                    </div>
                                </div>
                                <span class="btn btn-primary" style="margin-top: 8px; width: 100%; display: inline-flex; justify-content: center;">Buka kursus</span>
                            </div>
                        </article>
                    </section>
                </main>
            </div>
        </section>

        <div style="display: flex; flex-direction: column; gap: 20px;">
            <section class="preview-panel">
                <h2>Branding tenant</h2>
                <p>Pratinjau warna & header halaman siswa (dari panel Pengaturan → Branding).</p>
                @include('filament.app.components.branding-preview', [
                    'tenantName' => $tenant?->name ?? 'Bimbel KTN',
                    'logoUrl' => $tenant?->logoUrl(),
                    'rawPrimary' => $tenant?->primary_color ?? '#1D4ED8',
                    'rawSecondary' => $tenant?->secondary_color ?? '#0EA5E9',
                ])
            </section>

            <section class="preview-panel">
                <h2>Dashboard Admin (Filament)</h2>
                <p>Widget ringkasan untuk Admin Tenant, Guru, Mentor, dan Super Admin.</p>
                <div class="preview-admin-stats">
                    <div class="preview-admin-stat">
                        <strong>12</strong>
                        <span>Pengguna per peran</span>
                    </div>
                    <div class="preview-admin-stat">
                        <strong>3</strong>
                        <span>Kursus (2 terbit)</span>
                    </div>
                    <div class="preview-admin-stat">
                        <strong>1.0 / 100 MB</strong>
                        <span>Pemakaian storage</span>
                    </div>
                    <div class="preview-admin-stat">
                        <strong>8</strong>
                        <span>Siswa aktif 7 hari</span>
                    </div>
                </div>
                <p style="margin-top: 14px; font-size: 0.85rem; color: #64748b;">
                    Guru melihat tabel <em>Progres Siswa per Kursus</em>; Mentor melihat <em>Progres & Nilai Siswa Binaan</em>.
                </p>
            </section>
        </div>
    </div>

    <section class="preview-panel" style="margin-top: 20px;">
        <h2>Setup data demo</h2>
        <p>Jika tombol masuk cepat mengeluh akun belum ada, jalankan perintah berikut lalu refresh halaman ini.</p>
        <pre class="preview-code">php artisan db:seed --class=UiPreviewSeeder
php artisan serve</pre>
        <p style="margin: 12px 0 0; font-size: 0.9rem;">
            Galeri: <a href="{{ url('/tampilan') }}">{{ url('/tampilan') }}</a>
            · Login siswa: <a href="{{ $tenant ? route('tenant.login', $tenant) : '#' }}">{{ $tenant ? route('tenant.login', $tenant) : '/bimbel-ktn/login' }}</a>
        </p>
    </section>
</div>
</body>
</html>