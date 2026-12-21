# Keputusan teknis dan Phase 2

Keputusan yang sudah dipakai di kode:

- Isolasi tenant memakai `tenant_id` dan konteks permintaan, bukan database terpisah.
- Siswa masuk dengan username. Staf masuk dengan email.
- FreePass tidak punya tanggal yang memblokir dan tidak masuk jadwal invoice.
- Setelah akhir periode berbayar ada tenggang 3 bulan. Akses tetap penuh, lalu diblokir penuh.
- Progres kursus dihitung sekali di `CourseProgress`: materi selesai ditambah kuis lulus, dibagi jumlah materi dan kuis.
- Video hanya lewat YouTube. PDF disimpan di disk privat.
- Antrean memakai tabel `jobs` dan cron, bukan worker yang hidup terus-menerus.
- Harga paket adalah data yang diubah Super Admin. Invoice yang sudah terbit tidak ikut berubah.

Phase 2, belum dibangun:

- Sinkronisasi siswa dari sistem bimbel lewat API.
- Plugin dan tema.
- Hak akses yang bisa diubah Admin Tenant sendiri.
- Integrasi Zoom atau Google Classroom untuk add-on kelas online. Di MVP add-on hanya flag dan harga.
- Pembayaran berulang otomatis.
- Forum, SCORM, sertifikat, gamifikasi, bank soal, dan jenis soal selain pilihan ganda.
- Subdomain atau domain sendiri per tenant.
- Aplikasi mobile.

Akun merchant Midtrans (#33) masih langkah non-kode. Sampai kunci production ada, tagihan lunas dicatat manual.
