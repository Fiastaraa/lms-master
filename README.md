# LMS Master

LMS multi-tenant untuk bimbel dan sekolah. Tenant pertama yang di-seed: **Bimbel KTN** (FreePass).

Dokumen produk: [PRD LMS Master v0.2](docs/PRD.md).

Panel platform (super admin) ada di `/admin`. URL produksi yang direncanakan berbentuk `https://arthanev.lms.id/{slug}/...`. Panel tenant dan halaman siswa menyusul di issue berikutnya.

## Stack

- PHP 8.2
- Laravel 11
- Filament 3 (panel admin) dan Livewire 3
- MySQL 8
- Pest, Laravel Pint
- Antrean: driver `database` (tanpa Redis dan tanpa worker yang jalan terus-menerus)

`spatie/laravel-permission` sudah terpasang beserta migrasi tabelnya. Enam role dan izin belum diisi; itu issue #3.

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

Buka <http://localhost:8000/admin/login>.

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

Scheduler menjalankan `queue:work --stop-when-empty --max-time=50`, lalu prosesnya berhenti.

Kalau SSH/Composer tidak tersedia di hosting, jalankan `composer install --no-dev --optimize-autoloader` di mesin lain dan unggah folder `vendor/` bersama kodenya.

## Catatan dependensi

Rilis Laravel 11 terakhir (11.57) masih tercatat di beberapa advisory keamanan yang patch-nya baru ada di Laravel 12/13. Proyek ini tetap di Laravel 11 supaya cocok dengan Filament 3 dan PHP 8.2. `composer audit` akan melaporkan advisory itu. Keputusan ini dicatat di pull request fondasi dan perlu ditinjau owner sebelum production.
