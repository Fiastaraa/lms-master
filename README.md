# LMS Master

LMS multi-tenant untuk bimbel dan sekolah. Tenant pertama yang di-seed: **Bimbel KTN** (FreePass).

Dokumen produk: [PRD LMS Master v0.2](docs/PRD.md).

Panel platform (super admin) ada di `/super`. URL produksi yang direncanakan berbentuk `https://arthanev.lms.id/{slug}/...`. Panel staf tenant ada di `/{slug}/admin`. Halaman siswa ada di `/{slug}`.

Panduan peran: [admin](docs/panduan-admin.md), [guru](docs/panduan-guru.md), [siswa](docs/panduan-siswa.md). Operasi server: [runbook](docs/runbook.md). Keputusan dan Phase 2: [catatan](docs/keputusan-dan-phase-2.md).

## Stack

- PHP 8.2
- Laravel 12
- Filament 3 (panel admin) dan Livewire 3
- MySQL 8
- Pest, Laravel Pint
- Antrean: driver `database` (tanpa Redis dan tanpa worker yang jalan terus-menerus)

`spatie/laravel-permission` memakai teams. Team = tenant. Enam role (`super_admin`, `admin_tenant`, `kurikulum`, `guru`, `mentor`, `siswa`) dan izinnya di-seed dari matriks PRD bagian 3. Role bersifat global; penugasan ke user membawa `tenant_id` tenant itu. Super admin (`tenant_id` NULL) memakai team platform `0` pada pivot karena kolom team tidak boleh kosong.

## Syarat mesin lokal

- PHP 8.2 dengan ekstensi `mbstring`, `xml`, `curl`, `zip`, `bcmath`, `intl`, `pdo_mysql`, `gd`, `fileinfo`
- Composer 2
- MySQL 8

Node tidak dipakai untuk menjalankan panel admin. Asset Filament sudah ikut di `public/`. `npm` hanya perlu kalau halaman bawaan Laravel (Vite) mau diubah.

## Menjalankan

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Buat database, lalu isi `DB_*` di `.env` (contoh user `root`):

```sql
CREATE DATABASE lms_master CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE lms_master_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

```bash
php artisan migrate
php artisan db:seed
php artisan serve
```

Pratinjau tampilan (hanya `APP_ENV=local`): jalankan `php artisan db:seed --class=UiPreviewSeeder`, lalu buka <http://localhost:8000/tampilan> untuk galeri UI dan tombol masuk cepat per peran (kata sandi demo: `password`).

Buka <http://localhost:8000/super/login> untuk super admin. Dari situ super admin mengelola tenant dan paket (harga serta kuota adalah data, bukan konstanta).

Login tenant ada di `/{slug}/login`. Contoh tenant yang di-seed: <http://localhost:8000/bimbel-ktn/login>. Form itu menerima username atau email. Staf (admin tenant, kurikulum, guru, mentor) setelah masuk diarahkan ke `/{slug}/admin`. Siswa tetap di halaman `/{slug}`; mereka tidak masuk panel Filament. Username siswa: huruf kecil, angka, titik, dan garis bawah, panjang 3–30, unik per tenant (huruf besar dinormalisasi saat login). Lima percobaan gagal per menit mengunci login untuk identifier itu. Halaman lupa kata sandi selalu menjawab dengan kalimat yang sama. Tautan dikirim hanya jika akun punya email dan boleh masuk; akun tanpa email direset admin bimbel dari panel.

Membuat tenant di panel super admin sekaligus membuat admin tenant pertama dan mengirim email untuk mengatur kata sandi. Email itu memakai antrean database yang sama dengan cron di bawah; produksi belum menentukan SMTP. Tenant FreePass tidak mendapat tanggal kedaluwarsa yang memblokir dan tidak masuk jadwal invoice.

Logo tenant diunggah ke disk `public` (`storage/app/public`). Jalankan sekali:

```bash
php artisan storage:link
```

Di cPanel, symlink `public/storage` ke `storage/app/public` cukup. PDF materi tidak ikut di sana: berkas disimpan di disk privat `storage/app/private/materials/{id-bimbel}/` dengan nama UUID, lalu dibuka lewat route yang meminta login.

Batas unggah PDF per file mengikuti `plans.max_upload_mb` (default 20 MB) dan kuota penyimpanan mengikuti `plans.storage_quota_mb` (default 5120 MB, mencakup PDF, cover kursus, dan logo). PHP di shared hosting sering menolak berkas sebelum Laravel melihatnya. Set di MultiPHP INI Editor / `php.ini`, keduanya minimal sebesar batas paket terbesar:

```ini
upload_max_filesize = 20M
post_max_size = 24M
```

Kalau batas server lebih kecil, form materi menampilkan nilai `upload_max_filesize` dan `post_max_size` yang sedang aktif. Unggahan yang ditolak PHP memunculkan pesan agar kedua nilai itu dinaikkan, terpisah dari pesan berkas yang melebihi batas paket atau kuota penyimpanan yang penuh.

Akun super admin dari seeder (ubah dulu di `.env` kalau tidak mau memakai nilai contoh):

- email: `admin@lms-master.test`
- password: `password`

`db:seed` tidak menimpa password akun yang sudah ada, dan tidak menimpa plan atau tenant yang sudah tersimpan.

## Tes

Tes memakai MySQL, bukan SQLite. `phpunit.xml` mengarah ke database `lms_master_testing` dengan user `root` dan password `password` (sama seperti service MySQL di GitHub Actions). Sesuaikan nilai itu kalau kredensial lokal berbeda.

```bash
php artisan test
vendor/bin/pint
```

CI (`.github/workflows/ci.yml`) menjalankan `composer install`, Pint, `php artisan migrate` ke MySQL 8, lalu `php artisan test` pada PHP 8.2.

## Branch

`main` adalah cabang stabil. Kerjakan di feature branch, lalu buka pull request ke `main`. Jangan commit langsung ke `main`.

## Produksi (shared hosting)

Document root domain mengarah ke folder `public/`. Butuh PHP 8.2+ (pilih lewat MultiPHP / Select PHP Version). Tidak ada Redis, Node, atau proses yang berjalan terus-menerus di server.

Cron memanggil scheduler setiap menit (sesuaikan path PHP dan folder dengan akun cPanel):

```bash
* * * * * /usr/bin/php /path/ke/lms-master/artisan schedule:run >> /dev/null 2>&1
```

Scheduler menjalankan `queue:work --stop-when-empty --max-time=50`, lalu prosesnya berhenti. Sekali sehari pukul 01:00 scheduler juga menjalankan `subscription:cycle` (invoice H-7 dan pengingat tenggang). Langkah deploy, rollback, restore, dan rotasi kunci Midtrans ada di [runbook](docs/runbook.md). URL notifikasi Midtrans: `https://arthanev.lms.id/midtrans/notification`.

Kalau SSH/Composer tidak tersedia di hosting, jalankan `composer install --no-dev --optimize-autoloader` di mesin lain dan unggah folder `vendor/` bersama kodenya.

## Catatan dependensi

Framework yang terpasang adalah Laravel 12 (constraint `^12.0`, saat ini 12.75) dan tetap berjalan di PHP 8.2 bersama Filament 3. Pemblokiran advisory Composer aktif. `composer audit` harus bersih sebelum merge.
