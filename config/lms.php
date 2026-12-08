<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Super admin awal
    |--------------------------------------------------------------------------
    |
    | Dipakai DatabaseSeeder saja. Ganti password sebelum lingkungan ini
    | dipakai orang lain. Seeder tidak menimpa akun yang sudah ada.
    |
    */

    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME', 'Super Admin'),
        'email' => env('SUPER_ADMIN_EMAIL', 'admin@lms-master.test'),
        'password' => env('SUPER_ADMIN_PASSWORD', 'password'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Login
    |--------------------------------------------------------------------------
    |
    | Percobaan gagal dihitung per identifier + IP + tenant. Berhasil masuk
    | mengosongkan penghitung itu.
    |
    */

    'login' => [
        'max_attempts' => 5,
        'decay_seconds' => 60,
    ],

    /*
|--------------------------------------------------------------------------
| Upload logo tenant
|--------------------------------------------------------------------------
|
| Disk public + symlink storage cocok untuk shared hosting cPanel.
| File siswa (PDF) tetap di disk privat; itu bukan logo.
|
*/

    'uploads' => [
        'logo_disk' => 'public',
        'logo_directory' => 'tenant-logos',
        'logo_max_kb' => 2048,
        'cover_disk' => 'public',
        'cover_directory' => 'course-covers',
        'cover_max_kb' => 2048,
        'pdf_disk' => 'local',
        'pdf_directory' => 'materials',
    ],

];
