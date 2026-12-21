# Runbook operasi

Lingkungan produksi yang direncanakan: shared cPanel PHP.ID, domain `arthanev.lms.id`, document root ke folder `public/`. Jangan menjalankan `queue:work` tanpa batas waktu. TOS hosting melarang proses yang hidup terus-menerus.

## Deploy

1. Pastikan PHP CLI dan PHP situs sama-sama 8.2 atau lebih baru.
2. Di server: `git pull`, lalu `composer install --no-dev --optimize-autoloader`. Kalau Composer tidak ada, bangun `vendor/` di mesin lain dan unggah bersama kodenya.
3. Salin `.env`. Wajib: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://arthanev.lms.id`, `QUEUE_CONNECTION=database`.
4. `php artisan key:generate` hanya pada instalasi pertama.
5. `php artisan migrate --force`
6. `php artisan storage:link`
7. `php artisan config:cache && php artisan route:cache && php artisan view:cache`

Cron, tiap menit, memakai path PHP CLI akun itu:

```bash
* * * * * /usr/bin/php /path/ke/lms-master/artisan schedule:run >> /dev/null 2>&1
```

Scheduler mengosongkan antrean database (`queue:work --stop-when-empty --max-time=50`) dan menjalankan `subscription:cycle` tiap hari pukul 01:00.

## Rollback

1. Catat commit yang sedang hidup: `git rev-parse HEAD`.
2. `git checkout` ke commit sebelumnya yang sudah lulus CI.
3. `composer install --no-dev --optimize-autoloader`
4. Jika migrasi baru yang gagal harus dibatalkan: `php artisan migrate:rollback --step=1 --force` hanya untuk migrasi yang memang aman dibalik. Jangan mengembalikan migrasi yang sudah berisi data produksi tanpa cadangan.
5. `php artisan config:cache && php artisan route:cache && php artisan view:cache`

## Cadangan dan pemulihan

Hosting tidak menjanjikan cadangan otomatis. Simpan dump database dan `storage/app` di luar server, terenkripsi.

```bash
mysqldump --single-transaction -u USER -p NAMA_DB | gzip > lms-$(date +%F).sql.gz
tar -czf storage-$(date +%F).tar.gz storage/app
```

Uji pulih di database kosong, bukan di produksi:

```bash
gunzip -c lms-YYYY-MM-DD.sql.gz | mysql -u USER -p NAMA_DB_UJI
```

Lalu buka satu kursus dan satu akun siswa di salinan itu. Ulangi uji ini sekali sebelum go-live.

## Kunci Midtrans

Kosongkan `MIDTRANS_SERVER_KEY` dan `MIDTRANS_CLIENT_KEY` sampai akun merchant terverifikasi. Invoice manual tetap jalan. Setelah kunci sandbox atau production ada:

1. Isi kedua kunci di `.env`. `MIDTRANS_IS_PRODUCTION=false` untuk sandbox.
2. `php artisan config:cache`
3. Daftarkan URL notifikasi `https://arthanev.lms.id/midtrans/notification` di dasbor Midtrans.
4. Rotasi: buat kunci baru di Midtrans, ganti `.env`, cache ulang, cabut kunci lama. Jangan menaruh server key di halaman atau di repositori.

## Pindah dari shared hosting

Siapkan VPS kecil bila ada tenant berbayar kedua, batas LVE CloudLinux tercapai, atau hosting menolak pola kuis. Sampai saat itu, path `/{slug}/...` tetap dipakai. Subdomain per bimbel tidak otomatis.
