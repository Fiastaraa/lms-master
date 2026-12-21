# Panduan Admin Tenant

Login di `/{slug}/login` dengan email, lalu masuk ke `/{slug}/admin`. Contoh lokal: `http://localhost:8000/bimbel-ktn/login` dengan `preview-admin@bimbel-ktn.test` / `password` setelah `php artisan db:seed` dan `php artisan db:seed --class=UiPreviewSeeder`.

## Membuat kursus

1. Buka menu **Kursus**, lalu **Buat**.
2. Isi judul. Simpan sebagai draf dulu bila materinya belum siap.
3. Di halaman kursus, tambah **modul**. Urutan modul bisa digeser.
4. Di tiap modul, tambah materi:
   - **Teks** untuk bacaan.
   - **YouTube** dengan tautan video unlisted.
   - **PDF** maksimal sesuai batas paket (default 20 MB). PDF tidak bisa dibuka tanpa login.
5. Untuk kuis, buka modul yang sama, tambah soal pilihan ganda. Setiap soal butuh 2–5 opsi dan tepat satu jawaban benar.
6. Ubah status kursus menjadi **terbit** supaya siswa yang terdaftar bisa melihatnya.

## Mengundang staf dan siswa

- Staf (kurikulum, guru, mentor) wajib punya email. Sistem mengirim tautan atur kata sandi.
- Siswa wajib punya username (huruf kecil, angka, titik, garis bawah, 3–30 karakter). Email boleh kosong. Kata sandi awal ditampilkan sekali; simpan dan berikan ke siswa.
- Guru hanya melihat kursus yang ditugaskan. Mentor hanya melihat siswa binaannya. Pasangkan keduanya dari kursus dan dari data siswa.

## Tagihan

Admin Tenant melihat menu **Tagihan**. Tenant FreePass, termasuk Bimbel KTN, tidak punya invoice. Tombol **Bayar** hanya muncul bila kunci Midtrans sudah diisi di server. Tanpa kunci itu, pembayaran tetap lewat invoice manual yang ditandai lunas oleh Super Admin.
