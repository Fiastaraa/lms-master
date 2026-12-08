# PRD — LMS Master (Multi-Tenant LMS ala Moodle, versi MVP)

| | |
|---|---|
| **Versi** | 0.2 (keputusan produk lengkap; siap dieksekusi) |
| **Penulis / Owner** | Fiastara Arthanev (solo developer) |
| **Tanggal** | 7 Desember 2026 |
| **Tenant pertama** | Bimbel KTN (FreePass) |
| **Hosting produksi** | Shared cPanel PHP.ID (my.php.id), paket Premium/Unlimited |
| **Domain produksi (rencana)** | arthanev.lms.id |
| **Domain akun existing** | fiastaraa.co-id.id (SSL aktif) |
| **Target MVP live** | 3 Januari 2027 |

---

## 1. Latar belakang

Bimbel KTN butuh platform belajar online sendiri (kursus, materi, kuis, progres siswa). Daripada memakai Moodle (berat, banyak fitur yang tidak dipakai, perawatan server rumit), kita bangun **LMS Master**: LMS ringan berbasis Laravel yang **multi-tenant**, jadi bisa dipakai Bimbel KTN sebagai klien pertama dan **dijual berlangganan** ke bimbel/lembaga lain.

Kenyataannya, LMS selengkap Moodle tidak mungkin selesai dalam sebulan. Dokumen ini mengunci scope ke **MVP**: fitur inti yang cukup untuk operasional belajar-mengajar harian, plus fondasi multi-tenant dan penagihan supaya produknya bisa dijual.

## 2. Tujuan & non-tujuan

### Tujuan (MVP, sampai 3 Jan 2027)
1. Platform multi-tenant: super admin bisa membuat dan mengelola tenant (lembaga) dengan data yang terisolasi.
2. Bimbel KTN ter-onboard sebagai tenant pertama (FreePass) dan dipakai guru + siswa nyata.
3. Alur belajar lengkap: kursus → modul → materi (video YouTube, PDF, teks) → kuis pilihan ganda auto-grading → progres.
4. Peran lengkap dengan hak akses jelas (6 peran).
5. Model bisnis siap jalan: paket langganan **sepenuhnya dikelola Super Admin** (bulanan, tahunan dengan diskon %, add-on kelas online, kuota siswa, kuota storage), tagihan **invoice manual sebagai jalur utama**, Midtrans Snap dibangun dan diuji di sandbox.
6. Halaman siswa memakai branding per tenant (logo + warna).

### Non-tujuan (ditunda ke Phase 2)
Forum, SCORM, sertifikat, gamifikasi, pembelajaran adaptif, pembayaran berulang otomatis (auto-debit), aplikasi mobile, dan **integrasi** Zoom/Google Classroom. Detail di bagian 11.

### Metrik sukses
- Bimbel KTN aktif: minimal 1 kursus, 20 siswa, 1 kuis dikerjakan sebelum 3 Jan 2027.
- 0 kebocoran data antar tenant (diverifikasi test otomatis).
- Super admin bisa membuat tenant baru + admin tenant dalam < 5 menit.
- Halaman belajar siswa terbuka < 2 detik pada koneksi 4G biasa.

## 3. Persona & peran

| Peran | Siapa | Tugas utama |
|---|---|---|
| **Super Admin** | Fiastara Arthanev, pemilik platform | Membuat/mengelola tenant, paket langganan, tagihan. Tidak mengelola isi kursus tenant. |
| **Admin Tenant** | Admin-IT lembaga (mis. Bimbel KTN) | Mengelola semua user di tenant-nya (kurikulum, guru, mentor, siswa), kursus, enrollment, melihat tagihan, mengatur branding. |
| **Kurikulum** | Tim kurikulum lembaga | Menyusun struktur kursus dan modul, menugaskan guru ke kursus, mereview lalu mem-publish kursus. *(definisi kita, lihat asumsi A2)* |
| **Guru / Pengajar** | Pengajar | Membuat materi (video YouTube dari akun YouTube guru sendiri, PDF, teks) dan kuis di kursus yang ditugaskan; melihat progres siswa kursusnya. |
| **Mentor** | Pendamping siswa | Memantau progres dan nilai siswa binaan yang ditugaskan. Tidak membuat konten. *(definisi kita, lihat asumsi A1)* |
| **Siswa** | Peserta belajar | Belajar, mengerjakan kuis, melihat progres dan nilai sendiri. Login pakai **username** yang diberikan admin saat pendaftaran (email tidak wajib). |

### Matriks hak akses

C = create, R = read, U = update, D = delete. "-" = tidak ada akses. "own" = hanya data miliknya sendiri.

| Sumber daya | Super Admin | Admin Tenant | Kurikulum | Guru | Mentor | Siswa |
|---|---|---|---|---|---|---|
| Tenant & branding | CRUD | R, U (branding) | - | - | - | - |
| Paket / plan | CRUD | R | - | - | - | - |
| Langganan, invoice, pembayaran | CRUD | R + bayar | - | - | - | - |
| User Admin Tenant | CRUD | R | - | - | - | - |
| User staf (kurikulum, guru, mentor) | - | CRUD | R | R | - | - |
| User siswa | - | CRUD | R | R (siswa kursusnya) | R (binaan) | R, U (profil own) |
| Kursus | - | CRUD | CRUD | R (yang ditugaskan) | R (kursus binaan) | R (yang diikuti, published) |
| Modul | - | CRUD | CRUD | R | R | R |
| Materi (video/PDF/teks) | - | CRUD | R | CRUD (kursus ditugaskan) | R | R (yang diikuti) |
| Kuis & soal | - | CRUD | R | CRUD (kursus ditugaskan) | R | Kerjakan (own attempt) |
| Enrollment siswa ke kursus | - | CRUD | R | R | R (binaan) | R (own) |
| Penugasan mentor-siswa | - | CRUD | - | - | R (own) | - |
| Progres belajar | agregat saja | R semua | R semua | R (kursusnya) | R (binaan) | R (own) |
| Hasil kuis (attempt) | - | R semua | R semua | R (kursusnya) | R (binaan) | R (own) |
| Dashboard | platform | tenant | tenant | kursusnya | binaan | own |

Catatan: Super Admin **tidak** melihat isi kursus/siswa tenant secara default (privasi). Fitur impersonate untuk support masuk Phase 2.

## 4. Fitur MVP & acceptance criteria

### F1. Manajemen tenant (Super Admin)
- Buat/edit/nonaktifkan tenant: nama, slug, logo, warna merek (primary/secondary), status, paket, tanggal mulai/berakhir, flag **FreePass**.
- Saat tenant dibuat, otomatis membuat 1 akun Admin Tenant (kirim email undangan/set password).
- **AC:**
  - Tenant baru + admin tenant bisa dibuat < 5 menit lewat panel Super Admin.
  - Tenant nonaktif: semua user tenant itu tidak bisa login dan melihat pesan jelas.
  - Tenant FreePass tidak pernah ditagih, tidak punya tanggal kedaluwarsa yang memblokir akses, dan dilewati scheduler invoice.
  - Slug unik dan dipakai di URL (`/{slug}/...`, lihat keputusan teknis di bagian 7).

### F2. User & role
- **Siswa** login dengan **username** yang ditetapkan Admin Tenant saat pendaftaran + password. Email **tidak wajib** (banyak siswa anak-anak belum punya email).
- **Staf** (Admin Tenant, Kurikulum, Guru, Mentor) dan Super Admin login dengan **email** + password. Form login menerima username *atau* email.
- Reset password via email hanya untuk akun yang punya email. Siswa tanpa email: Admin Tenant mereset password-nya.
- 6 role via `spatie/laravel-permission`, permission mengikuti matriks bagian 3.
- Admin Tenant CRUD user staf dan siswa; impor siswa via CSV (username wajib, email opsional).
- **AC:**
  - User hanya bisa login ke tenant-nya sendiri.
  - Siswa tanpa email bisa login dengan username dan tidak diblokir karena email kosong.
  - Username unik per tenant; email (jika diisi) unik per tenant.
  - Akses ke resource di luar hak ditolak (403) dan dibuktikan test otomatis per role.
  - Impor CSV 100 siswa selesai < 30 detik, baris error dilaporkan per baris.

### F3. Struktur kursus
- Hierarki **Kursus → Modul → Materi**. Kursus: judul, deskripsi, cover, status (draft/published), guru yang ditugaskan. **Jumlah kursus per tenant tidak dibatasi** di MVP.
- Modul urut (drag and drop reorder). Materi bertipe: **YouTube** (tempel URL unlisted, di-embed `youtube-nocookie`), **PDF** (upload, disimpan privat), **Teks** (rich text).
- **AC:**
  - Kurikulum bisa membuat kursus dengan 3 modul dan 5 materi tanpa bantuan developer.
  - URL YouTube tidak valid ditolak dengan pesan jelas; ID video diekstrak otomatis.
  - PDF hanya bisa diunduh/dilihat oleh siswa yang ter-enroll (signed/auth URL).
  - Ukuran PDF maksimal **20 MB/file** (nilai default, **dapat dikonfigurasi** Super Admin). Upload ditolak dengan pesan jelas jika melebihi.
  - Upload ditolak jika kuota storage tenant (dari plan, default **5 GB**) akan terlampaui.
  - Kursus berstatus draft tidak terlihat oleh siswa.

### F4. Enrollment siswa
- Admin Tenant mendaftarkan siswa ke kursus (satuan atau bulk), melepas enrollment.
- Penugasan mentor ke siswa binaan.
- **AC:**
  - Siswa hanya melihat kursus yang ia ikuti.
  - Tidak bisa menambah siswa aktif melebihi kuota paket (dari `plans.student_limit`, default 500): muncul pesan jelas, tidak ada data setengah jadi.

### F5. Kuis pilihan ganda auto-grading
- Kuis menempel pada modul. Soal PG dengan 2-5 opsi, 1 jawaban benar, bobot sama. Pengaturan: nilai lulus, batas percobaan, durasi opsional.
- Siswa mengerjakan di halaman belajar, nilai dihitung otomatis, riwayat attempt disimpan.
- **AC:**
  - Nilai = jumlah benar / total soal x 100, dihitung di server (kunci jawaban tidak pernah dikirim ke browser).
  - Batas percobaan ditegakkan; submit ganda (double click/refresh) tidak membuat attempt ganda.
  - Guru melihat daftar attempt siswa per kuis.

### F6. Progres belajar
- Siswa menandai materi selesai (teks/video/PDF); kuis lulus dihitung selesai.
- Persentase progres per kursus = materi/kuis selesai / total.
- **AC:**
  - Progres tampil sebagai progress bar di daftar kursus siswa dan di dashboard guru/mentor.
  - Menambah materi baru ke kursus menghitung ulang persentase dengan benar.

### F7. Halaman belajar siswa (Blade + Livewire)
- UI ramah anak: besar, warna cerah, navigasi sederhana, responsif HP.
- **Branding per tenant di MVP:** logo tenant + warna primary/secondary diterapkan di halaman siswa (CSS variables), termasuk halaman login siswa.
- Daftar "Kursus Saya", halaman kursus dengan sidebar modul, penampil materi, tombol "Tandai selesai", halaman kuis dan hasil.
- **AC:** bisa dipakai penuh di layar 360px; lulus pengecekan dasar keterbacaan (font >= 16px, kontras cukup). Logo dan warna tenant terlihat di layout siswa.

### F8. Dashboard sederhana
- Super Admin: jumlah tenant aktif, total siswa, tenant jatuh tempo.
- Admin Tenant: jumlah user per role, kursus, penggunaan kuota siswa (x/limit plan), pemakaian storage, siswa aktif.
- Guru/Mentor: tabel progres siswa (kursus/binaan), nilai kuis terakhir.
- Siswa: kursus berjalan, progres, nilai terakhir.
- **AC:** angka dashboard cocok dengan data (diverifikasi test), hanya menampilkan data tenant/peran terkait.

### F9. Penagihan tenant (invoice manual + Midtrans sandbox)
Lihat bagian 8. Jalur utama MVP adalah **invoice + tandai lunas manual**. Midtrans dibangun dan diuji di sandbox; pembayaran production menunggu akun merchant terverifikasi.

### F10. Paket / plan (CRUD Super Admin)
- Super Admin mengelola plan sebagai **data**, bukan konstanta di PRD: nama, interval (bulanan/tahunan), harga IDR, persentase diskon tahunan, kuota siswa, kuota storage, flag + harga add-on kelas online (Zoom/Google Classroom, hanya flag di MVP), flag FreePass, status aktif.
- Nilai harga boleh diubah kapan saja; invoice yang sudah terbit tidak diubah otomatis.
- **AC:** Super Admin bisa menambah, mengubah, menonaktifkan plan tanpa deploy kode baru. Plan nonaktif tidak bisa dipilih untuk tenant baru, tetapi tenant existing tetap memakai plannya sampai diganti.

## 5. Model data (garis besar)

Semua tabel konten membawa `tenant_id` (FK ke `tenants`, indexed) dan memakai trait `BelongsToTenant` (global scope + auto-fill).

| Tabel | Kolom utama | `tenant_id` |
|---|---|---|
| `tenants` | id, name, slug (unique), logo_path, primary_color, secondary_color, status, plan_id, is_freepass (bool), subscription_ends_at, grace_ends_at, online_class_addon (bool), timestamps | - (ini tenant) |
| `plans` | id, name, interval (monthly/yearly), price_idr, yearly_discount_percent, student_limit (default 500), storage_quota_mb (default 5120), max_upload_mb (default 20), has_online_class_addon (bool), addon_price_idr, is_freepass (bool), is_active | tidak |
| `users` | id, tenant_id (NULL untuk super admin), name, username (nullable; wajib untuk siswa; unik per tenant), email (nullable; wajib untuk staf/super admin; unik per tenant jika diisi), password, is_active, last_login_at | ya (nullable) |
| `roles`, `permissions`, pivot (spatie) | model_has_roles dengan team/tenant scope | ya (teams) |
| `mentor_student` | id, tenant_id, mentor_id, student_id | ya |
| `courses` | id, tenant_id, title, slug, description, cover_path, status, created_by | ya |
| `course_teacher` | course_id, user_id, tenant_id | ya |
| `modules` | id, tenant_id, course_id, title, position | ya |
| `materials` | id, tenant_id, module_id, type (youtube/pdf/text), title, youtube_video_id, file_path, file_size, body, position | ya |
| `enrollments` | id, tenant_id, course_id, student_id, enrolled_at, status | ya |
| `quizzes` | id, tenant_id, module_id, title, pass_score, max_attempts, duration_minutes | ya |
| `questions` | id, tenant_id, quiz_id, body, position | ya |
| `options` | id, tenant_id, question_id, body, is_correct | ya |
| `quiz_attempts` | id, tenant_id, quiz_id, student_id, score, passed, started_at, submitted_at | ya |
| `attempt_answers` | id, tenant_id, attempt_id, question_id, option_id, is_correct | ya |
| `material_completions` | id, tenant_id, material_id, student_id, completed_at | ya |
| `invoices` | id, tenant_id, number (unique), plan_id, period_start, period_end, amount_idr, addon_amount_idr, status (draft/unpaid/paid/expired/void), due_at, paid_at | ya |
| `payments` | id, tenant_id, invoice_id, midtrans_order_id, snap_token, payment_type, transaction_status, raw_payload (json), paid_at, manual_note | ya |

Indeks penting: komposit `(tenant_id, ...)` pada tabel besar, unik `(tenant_id, username)` dan unik `(tenant_id, email)` (email yang terisi), unik `(course_id, student_id)` pada enrollments, unik `(material_id, student_id)` pada completions.

**FreePass:** `tenants.is_freepass = true` adalah sumber kebenaran (boleh juga di-seed dari plan `is_freepass`). Tenant ini: tidak dibuatkan invoice, `subscription_ends_at` / `grace_ends_at` diabaikan, akses tidak pernah diblokir karena langganan.

## 6. Multi-tenancy & kuota

- **Pendekatan:** satu database MySQL, kolom `tenant_id` di setiap tabel milik tenant. `stancl/tenancy` (database per tenant) sengaja **ditunda** karena lebih rumit; dipertimbangkan lagi bila ada klien besar yang butuh isolasi fisik.
- **Identifikasi tenant (MVP): path-based** `https://arthanev.lms.id/{slug}/...`. Alasan: lihat bagian 7 (hosting). Subdomain otomatis per tenant **bukan** MVP.
- **Filament:** panel Super Admin (tanpa tenant) dan panel Admin/Staf Tenant memakai fitur tenancy bawaan Filament (`->tenant(Tenant::class)`), sehingga query resource otomatis ter-scope.
- **Isolasi berlapis:** (1) global scope Eloquent via trait, (2) policy per model memeriksa `tenant_id`, (3) validasi `exists` / `unique` di form selalu scoped tenant, (4) test otomatis untuk skenario "user tenant A mengakses data tenant B" di setiap resource.
- **Kuota siswa:** `plans.student_limit` (default 500, diubah Super Admin per plan). Dihitung dari jumlah user berperan siswa **aktif** per tenant. Ditegakkan di satu service (`StudentQuota`) yang dipanggil oleh form Filament, impor CSV, dan API internal. Melebihi kuota → ditolak, tampil pesan jelas. Siswa nonaktif tidak dihitung. Dashboard menampilkan pemakaian (x/limit) dan peringatan di 90%.
- **Kuota storage:** `plans.storage_quota_mb` (default 5120 = 5 GB). Dihitung dari ukuran file materi (PDF) + cover/logo yang tersimpan. Ditegakkan saat upload. **Jumlah kursus tidak dibatasi.**

## 7. Keputusan teknis & hosting

- **Stack:** Laravel (versi stabil terbaru), Filament (panel admin), MySQL 8, Blade + Livewire untuk UI siswa, Pest untuk test, Laravel Pint, GitHub Actions untuk CI.
- **Routing tenant:** path-based `/{tenant:slug}/...` untuk MVP. Satu sertifikat SSL di `arthanev.lms.id` cukup untuk semua tenant. Subdomain per tenant masuk Phase 2 (butuh setup cPanel per subdomain; wildcard DNS/SSL biasanya tidak tersedia di shared hosting).
- **Queue & scheduler:** driver `database`. **Tidak memakai Supervisor / `queue:work` yang jalan terus-menerus** (dilarang TOS PHP.ID). Cron cPanel memanggil `php artisan schedule:run` (idealnya setiap menit; jika host membatasi interval, sesuaikan). Di dalam scheduler: `queue:work --stop-when-empty --max-time=50` plus cek langganan harian dan email pengingat.
- **Penyimpanan file:** disk privat (`local` di shared hosting), dilayani lewat route ber-auth. Jangan taruh file siswa di `public/`.
- **Deploy:** git + SSH/Terminal cPanel jika SSH aktif; fallback unggah zip (termasuk `vendor/` hasil `composer install --no-dev` di lokal) lewat File Manager. Document root domain diarahkan ke folder `public/` aplikasi.
- **PHP:** produksi wajib PHP 8.2+ (pilih lewat MultiPHP / Select PHP Version di cPanel). Path binary CLI harus dicek (cron sering memakai PHP lain dari situs).

### Temuan riset hosting PHP.ID (7 Des 2026)

Sumber: [php.id](https://www.php.id/), [paket hosting murah / Unlimited](https://www.php.id/hosting-murah), [TOS PHP.ID](https://www.php.id/tos.html), dokumentasi umum cPanel Composer, praktik Laravel di shared hosting. Dashboard akun [my.php.id/dashboard.html](https://my.php.id/dashboard.html) tidak bisa diinspeksi dari sini (error 500 / butuh login), jadi item bertanda "verifikasi di akun" wajib dicek Fiastara Arthanev di cPanel sebelum mengandalkannya.

| Kebutuhan | Temuan | Catatan |
|---|---|---|
| **SSH** | Situs resmi mencantumkan **SSH Terminal** sebagai fitur. cPanel biasanya punya Terminal di browser. | **Verifikasi di akun.** Jika SSH/Terminal tidak aktif, deploy pakai zip + File Manager. |
| **Composer** | Tidak disebutkan eksplisit di halaman marketing. Composer di cPanel umumnya butuh SSH ([docs cPanel](https://docs.cpanel.net/knowledge-base/web-services/how-to-set-up-php-composer/)). | Verifikasi `composer -V` di Terminal. Fallback: `composer install --no-dev` di lokal, unggah `vendor/`. |
| **PHP 8.2+** | Spesifikasi resmi: **PHP 5.x–8.x** + PHP Selector / MultiPHP. | **Verifikasi versi yang benar-benar terpasang** di akun (8.2 / 8.3 / 8.4). Set versi domain + pakai path binary yang sama di cron. |
| **Cron jobs** | Fitur standar cPanel (Cron Jobs). Tidak dilarang TOS. | Verifikasi interval minimum (1 menit vs 5/15 menit). Pakai path PHP lengkap. |
| **Queue worker panjang / Supervisor** | **Tidak boleh.** TOS pasal 4: dilarang "proses yang bekerja terus menerus". | Wajib pola cron + `queue:work --stop-when-empty`. |
| **Subdomain per tenant** | Paket Unlimited mem promosikan *Unlimited Subdomain*. | Tetap **tidak dipakai otomatis di MVP**: pembuatan subdomain biasanya manual di cPanel, wildcard SSL jarang ada di shared. Path-based lebih andal. |
| **Backup provider** | TOS: provider **tidak** menyediakan backup otomatis; tanggung jawab pengguna. | Wajib backup DB + file sendiri (harian, terenkripsi, uji restore). |
| **TOS ujian online** | TOS pasal 4 juga melarang "penggunaan layanan secara berlebihan seperti CBT dan Ujian Online". | LMS + kuis bisa dianggap berdekatan. Risiko suspend. Mitigasi: beritahu support bahwa ini LMS (bukan CBT massal), pantau resource, **siapkan pindah ke VPS kecil** begitu ada tenant berbayar atau trafik kuis naik. |

**Rekomendasi VPS:** shared cPanel cukup untuk MVP + Bimbel KTN (skala kecil). Pindah ke VPS kecil (1–2 vCPU, 2–4 GB RAM) ketika: (1) ada tenant berbayar kedua, (2) kena batas LVE CloudLinux, (3) support menolak pola kuis, atau (4) butuh Supervisor, Redis, dan subdomain/custom domain otomatis.

## 8. Penagihan (invoice manual sebagai jalur utama)

**Model:** langganan per tenant, **Bulanan** dan **Tahunan**. Semua angka (harga, diskon % tahunan, add-on, kuota siswa, kuota storage) adalah **data plan** yang di-CRUD Super Admin, bukan konstanta PRD. Seed boleh memakai angka placeholder.

**Add-on kelas online (Zoom/Google Classroom):** biaya tambahan berlangganan. Di MVP hanya **dimodelkan sebagai flag + harga**: `plans.has_online_class_addon`, `plans.addon_price_idr`, dan flag di tenant; masuk ke total invoice. **Integrasi teknisnya belum ada di MVP** (Phase 2).

**FreePass (Bimbel KTN dan tenant sejenis):** tidak ditagih, tidak ada invoice, tidak kedaluwarsa, tidak masuk scheduler penagihan.

**Jalur utama MVP — invoice manual:**
1. Super Admin (atau scheduler H-7 sebelum akhir periode berbayar) membuat **invoice** untuk periode berikutnya (nomor unik, mis. `INV-2027-0001`). Tenant FreePass dilewati.
2. PDF invoice dapat diunduh dan dikirim via email.
3. Super Admin menandai invoice "lunas" manual (transfer bank) dengan catatan, lalu `subscription_ends_at` diperpanjang sesuai interval.

**Jalur Midtrans (dibangun, diuji sandbox, production opsional):**
- Akun merchant Midtrans **belum ada**. Pendaftaran + verifikasi bisnis dimulai di **Minggu 1** (proses verifikasi sering memakan waktu berhari-hari sampai berminggu-minggu).
- Kode Snap + webhook tetap dikerjakan di Minggu 4 dan diuji di **sandbox**. Kunci production hanya dipasang setelah akun terverifikasi. Jika verifikasi belum selesai saat go-live, invoice manual tetap dipakai.

**Siklus langganan (bukan FreePass):**
- `subscription_ends_at` = akhir periode yang sudah dibayar.
- Setelah itu masuk **masa pemberitahuan / tenggang 3 bulan** (`grace_ends_at` = `subscription_ends_at` + 3 bulan). Selama tenggang: akses **tetap penuh**, banner peringatan, email pengingat ke Admin Tenant (paling tidak di awal tenggang, H-30, H-14, H-7, H-1 sebelum bloikir).
- Setelah `grace_ends_at`: akses **diblokir penuh** (semua user tenant, termasuk Admin Tenant, tidak bisa login / tidak bisa memakai aplikasi). Pesan jelas: langganan berakhir, hubungi pemilik platform. Bukan mode baca-saja.
- Pembayaran (manual atau Midtrans) di masa tenggang memperpanjang `subscription_ends_at` dan menghitung ulang `grace_ends_at`.

**AC:**
- Invoice manual lunas memperpanjang langganan tepat sesuai interval.
- Tenant FreePass tidak pernah mendapat invoice dan tidak pernah diblokir karena tanggal langganan.
- Setelah 3 bulan tenggang, login tenant ditolak.
- Midtrans sandbox (jika dikerjakan): pembayaran sukses mengubah invoice jadi paid; notifikasi dobel tidak menggandakan perpanjangan; signature salah ditolak (HTTP 403).
- PDF invoice memuat nama tenant, periode, rincian paket + add-on, total, status.

## 9. Non-functional

- **Keamanan:** hash password bcrypt/argon, CSRF, rate limit login, validasi upload (tipe MIME + ukuran + kuota storage), secret Midtrans hanya di `.env`, policy di semua model, tidak ada kunci jawaban kuis di respons klien, `APP_DEBUG=false` di produksi.
- **Isolasi tenant:** lihat bagian 6; test wajib lulus di CI sebelum merge.
- **Video:** semua video di-host di **YouTube (Unlisted)** oleh akun YouTube guru; platform hanya menyimpan URL/ID. Embed lewat `youtube-nocookie.com`. Catatan: unlisted = siapa pun yang punya link bisa menonton; ini trade-off yang diterima untuk MVP.
- **Performa:** eager loading, indeks `tenant_id`, paginasi tabel; target 500 siswa/tenant dan beberapa tenant dalam satu akun shared. Waspadai batas LVE CloudLinux (CPU, RAM, entry process).
- **Ketersediaan & backup:** backup database + file harian terenkripsi (wajib, karena provider tidak menjamin backup) + uji restore sekali sebelum go-live; monitoring error (Sentry/Flare) dan uptime check.
- **Privasi:** data siswa (sering anak di bawah umur) minimal: nama, username, email opsional, progres. Hindari data sensitif.
- **Aksesibilitas/UX:** responsif HP, font besar, kontras baik; warna tenant jangan sampai merusak kontras (sediakan fallback jika kontras kurang).
- **Bahasa:** antarmuka Bahasa Indonesia.

## 10. Timeline (mulai Senin 7 Des 2026)

| Minggu | Tanggal | Fokus | Catatan |
|---|---|---|---|
| **1** | 7-13 Des | Fondasi: tenancy, login (username siswa), role, panel Filament, CRUD plan, flag FreePass. **Mulai daftar akun merchant Midtrans** (non-kode, lead time panjang). | |
| **2** | 14-20 Des | Kursus, modul, materi, enrollment, kuota siswa & storage, batas unggah PDF | Verifikasi SSH/PHP/cron di cPanel secara paralel |
| **3** | 21-27 Des | Kuis, progres, halaman belajar siswa, **branding per tenant**, dashboard | **Pekan Natal** (25 Des libur, kemungkinan cuti bersama 24 Des): kapasitas turun |
| **4** | 28 Des-3 Jan | Invoice manual (utama), Midtrans sandbox bila sempat, siklus langganan 3 bulan, testing, deploy cPanel, onboarding Bimbel KTN FreePass | **Tahun Baru** (1 Jan libur): kapasitas turun |

**Penempatan penagihan: Minggu 4.** Alasannya: (a) penagihan tidak menghalangi Bimbel KTN mulai belajar (FreePass); (b) membutuhkan model tenant, plan, dan kuota yang sudah stabil; (c) Minggu 3 sudah berat. **Garis potong:** kerjakan invoice + tandai lunas manual dulu; Midtrans Snap + webhook digeser bila perlu.

### Kapasitas (revisi v0.2)

Total estimasi setelah keputusan baru: sekitar **27 hari kerja** (sebelumnya 25,5). Tambahan utama: issue branding (±1 hari), daftar merchant Midtrans (±0,25 hari, non-kode), enforcement kuota storage + batas unggah di issue upload (±0,25 hari). Kapasitas 7 Des–3 Jan (Senin–Sabtu, dikurangi 25 Des, 1 Jan, dan kemungkinan 24 Des) tetap sekitar **21 hari efektif**. Rencana **overbooked sekitar 6 hari**.

**Urutan potong** (dari yang dipotong duluan):
1. Dashboard Admin Tenant & Super Admin (0,5 hari)
2. Dokumentasi (0,5)
3. Midtrans Snap + webhook (2) — invoice manual tetap masuk MVP
4. Test RBAC tambahan digabung ke test per fitur (0,5)

Jangan dipotong: kursus, materi, kuis, progres, login username siswa, FreePass, siklus tenggang 3 bulan, branding logo+warna, invoice manual, deploy. Cukup potong sampai muat.

## 11. Roadmap Phase 2 (di luar MVP)

Forum diskusi, SCORM, sertifikat, gamifikasi, pembelajaran adaptif, pembayaran berulang otomatis (auto-debit/subscription Midtrans), aplikasi mobile, **integrasi Zoom/Google Classroom** (membuka fitur add-on), subdomain atau custom domain otomatis per tenant, impersonate untuk support, jenis soal selain pilihan ganda, bank soal, laporan ekspor, pindah ke VPS bila skala sudah butuh.

## 12. Risiko & mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Solo developer, ~33 issue / ±27 hari vs ±21 hari efektif | Terlambat | Issue kecil, garis potong jelas, disiplin scope |
| Libur Natal dan Tahun Baru di Minggu 3-4 | Kapasitas turun | Minggu 3-4 buffer; yang nice-to-have dipotong lebih dulu; branding masuk M3 jadi dashboard M3 kandidat potong pertama |
| Shared hosting PHP.ID (resource, TOS CBT/ujian, dilarang proses persistent, tanpa backup resmi) | Suspend, job gagal, data hilang | Cron + `--stop-when-empty`; backup sendiri; pantau LVE; inform support; rencana pindah VPS |
| SSH / Composer / PHP 8.2 / cron belum dipastikan di akun | Deploy macet | Verifikasi di Minggu 2; sediakan jalur zip |
| Integrasi Midtrans (akun merchant belum ada) | Penagihan online telat | Daftar Minggu 1; invoice manual sebagai jalur utama |
| Kebocoran data antar tenant | Fatal untuk reputasi | Global scope + policy + test wajib di CI |
| Video YouTube unlisted bisa dibagikan linknya | Konten bocor | Diterima di MVP; Phase 2 pertimbangkan Bunny Stream/Vimeo domain-restricted |
| Scope creep ("sekalian tambah...") | Deadline jebol | Semua ide baru masuk backlog Phase 2 |

## 13. Asumsi

- **A1.** Peran **Mentor** tidak didefinisikan di pesan awal; diasumsikan sebagai **pendamping siswa** yang memantau progres/nilai siswa binaan yang ditugaskan, tanpa hak membuat konten.
- **A2.** Peran **Kurikulum** didefinisikan sebagai penyusun struktur kursus/modul, penugas guru, dan pemublish kursus; tidak mengisi materi/kuis (itu tugas Guru).
- **A3.** Daftar "Forum, SCORM, sertifikat, gamifikasi, pembelajaran adaptif, pembayaran otomatis, aplikasi mobile" yang muncul tepat setelah daftar fitur wajib MVP, tanpa judul, diperlakukan sebagai **Phase 2 / di luar MVP**.
- **A4.** Add-on Zoom/Google Classroom di MVP hanya flag + harga pada paket; integrasi di Phase 2.
- **A5.** "Pembayaran otomatis" = pembayaran berulang otomatis (auto-debit), ditunda. Jalur utama MVP = invoice + tandai lunas manual. Midtrans Snap + webhook dibangun dan diuji sandbox, production opsional.
- **A6.** Satu database dengan `tenant_id` (bukan database per tenant).
- **A7.** Guru mengunggah video ke akun YouTube masing-masing sebagai Unlisted, lalu menempel URL ke materi.
- **A8.** Siswa dibuat oleh Admin Tenant (tidak ada pendaftaran mandiri publik di MVP); username ditetapkan saat pendaftaran.
- **A9.** Paket "Premium, unlimited" di my.php.id merujuk pada paket berbayar **Unlimited** PHP.ID (PT Web Hosting Indonesia).
- **A10.** Moodle sendiri tidak menetapkan batas keras jumlah kursus; batas unggah biasanya mengikuti `php.ini` / `$CFG->maxbytes` (sering 2–50 MB tergantung instalasi). Rekomendasi kita (20 MB/file, kursus tak terbatas, storage 5 GB/plan) merujuk kebiasaan itu dan tetap dibuat dapat dikonfigurasi.

## 14. Keputusan produk (jawaban pertanyaan terbuka sebelumnya)

1. **Harga paket** bukan konstanta PRD. Super Admin melakukan CRUD penuh atas plan: interval bulanan/tahunan, harga, diskon % tahunan, add-on kelas online (flag + harga), kuota siswa, kuota storage. Nilai boleh diubah kapan saja tanpa rilis kode.
2. **Bimbel KTN** (tenant pertama, milik Fiastara Arthanev) mendapat **FreePass**: gratis, tidak pernah ditagih, tidak tunduk kedaluwarsa. Dimodelkan sebagai flag tenant (`is_freepass`) plus plan FreePass (harga 0) untuk kemudahan seed.
3. **Hosting produksi:** shared cPanel PHP.ID, dashboard [my.php.id](https://my.php.id/dashboard.html), paket Premium/Unlimited, SSL sudah aktif di domain existing `fiastaraa.co-id.id`. Domain produksi yang direncanakan: **arthanev.lms.id**. Rencana deploy dan identifikasi tenant path-based: bagian 7. Rekomendasi VPS kecil saat skala tumbuh: bagian 7.
4. **Langganan kedaluwarsa:** masa pemberitahuan/tenggang **3 bulan** (akses tetap penuh + pengingat), setelah itu **diblokir penuh** (tidak ada akses, termasuk Admin Tenant). Bukan mode baca-saja. FreePass dikecualikan.
5. **Login siswa:** username yang diberikan admin saat pendaftaran; email tidak wajib. Staf login dengan email.
6. **Akun merchant Midtrans belum ada.** Invoice manual = jalur utama. Midtrans dibangun & diuji sandbox. Issue non-kode "Daftar & verifikasi akun merchant Midtrans" dikerjakan di Minggu 1.
7. **Branding per tenant (logo + warna primary/secondary) masuk MVP**, diterapkan di halaman siswa (termasuk login) dan pengaturan tenant di Filament.
8. **Batas:** PDF maksimal **20 MB/file** (default, dapat dikonfigurasi); **jumlah kursus tidak dibatasi**; kuota storage **per plan, default 5 GB**, ditegakkan saat unggah.

## 15. Pertanyaan yang masih terbuka

Hanya item yang benar-benar belum bisa diputus dari jawaban yang ada:

1. **Versi PHP, SSH/Terminal, Composer, dan interval cron yang benar-benar aktif** di akun cPanel Premium ini — harus dicek di panel (Select PHP Version, Terminal, Cron Jobs). Temuan publik hanya menjamin kisaran fitur, bukan konfigurasi akun.
2. **Status domain `arthanev.lms.id`:** sudah didaftarkan? Nameserver / A record sudah diarahkan ke hosting PHP.ID? Kalau belum, kapan bisa diarahkan (butuh lead time DNS)?
3. **Pengiriman email produksi** (undangan set password, invoice, pengingat langganan): pakai email cPanel, atau SMTP eksternal (mis. Google Workspace / layanan SMTP)? Shared hosting sering masuk spam.
4. **Identitas legal untuk daftar Midtrans** (badan usaha vs individu, NPWP, rekening, URL + TOS situs) — dibutuhkan saat mengisi formulir merchant.
5. **Aturan pembentukan username siswa:** admin mengetik bebas, atau sistem menuliskan usulan (mis. dari nama / NIS) yang bisa diedit? Unik cukup per tenant (keputusan saat ini) atau global?
