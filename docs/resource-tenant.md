# Menulis resource tenant yang aman

Panel tenant hidup di `/{slug}/admin`. Semua data bimbel memakai satu database dan kolom `tenant_id`. Isolasi tidak bergantung pada satu lapisan.

## Model

1. Pakai trait `BelongsToTenant` pada setiap model yang punya `tenant_id`.
2. Buat factory. Tes isolasi menemukan model ber-trait ini secara otomatis dan gagal bila factory-nya tidak ada. Kalau factory butuh beberapa baris (bukan cukup `tenant_id`), sediakan `forTenant(Tenant $tenant)`.
3. Jangan mengizinkan klien mengirim `tenant_id`. Trait mengisi kolom itu dari `TenantContext` dan menolak nilai yang tidak sama dengan bimbel yang sedang aktif. Setelah tersimpan, `tenant_id` tidak bisa dipindahkan, termasuk lewat `Model::query()->update()`.
4. Policy tetap membandingkan `tenant_id` aktor dan subjek. Global scope bukan pengganti policy.

`TenantContext` aktif hanya selama request tenant (middleware `SetTenantContext` atau `EnsureFilamentTenantAccess`). Panel super admin, seeder, dan job tidak punya konteks, jadi query tidak difilter. Job antrian selalu mulai dari konteks kosong.

## Query

Jangan memanggil `withoutGlobalScope('tenant')` di luar `App\Tenancy\TenantQuery`. Tes memindai `app/` dan gagal bila ada pemanggilan lain. `DB::table()` tidak kena scope; jangan memakainya untuk data tenant.

- `TenantQuery::forTenant(Model::class, $tenantId)` untuk satu bimbel yang disebut jelas.
- `TenantQuery::forPlatform(Model::class)` untuk baris `tenant_id` null (super admin).
- `TenantQuery::findAny()` hanya untuk pemeriksaan integritas, misalnya memastikan mentor dan siswa satu bimbel.

Relasi ke user lain (pivot) harus ikut menyaring `tenant_id` pivot, bukan hanya mengandalkan scope. Penugasan mentor menolak `mentor_id` atau `student_id` dari bimbel lain.

## Resource Filament

1. Letakkan resource di `app/Filament/App/Resources`. Panel sudah memakai `->tenant(Tenant::class)`.
2. Set `tenantOwnershipRelationshipName` bila relasi ke tenant bukan nama bawaan.
3. `getEloquentQuery()` boleh mempersempit lagi menurut peran, tetapi tidak boleh melebar ke bimbel lain.
4. Validasi `unique` / `exists` memakai `TenantQuery::forTenant()`, bukan query tanpa filter.
5. Action Livewire memuat record lewat query resource itu. Jangan menerima id lalu `Model::find()` tanpa scope.
6. Form tidak memuat field `tenant_id`.

Tes `TenantIsolationTest` menemukan resource ini dan, sebagai admin tenant A, membuka URL tenant B (403), URL edit record tenant B di panel A (404), serta memastikan update/delete query tidak menyentuh baris itu.

Helper tes: `actingAsTenantUser($role, $tenant)`. `$role` adalah `RoleName` atau string nilainya (`admin_tenant`, `guru`, …). Helper ini login, mengaktifkan panel `app`, dan mengisi `TenantContext`.

## Berkas

Logo tenant boleh di disk public (halaman login memuatnya). File baru wajib di `tenant-logos/{id}/`. Path di luar folder itu ditolak saat admin tenant menyimpan, dan penghapusan tenant hanya menghapus file di dalam foldernya. Cover kursus memakai pola yang sama di `course-covers/{id}/` pada disk public. PDF siswa nanti tetap di disk privat dan route ber-auth; jangan mengikuti pola logo.

## Cek sebelum merge

`php artisan test` di CI menjalankan suite ini, termasuk isolasi tenant. Resource atau model tenant yang baru ikut teruji tanpa mendaftarkannya satu per satu, selama modelnya memakai trait dan punya factory.
