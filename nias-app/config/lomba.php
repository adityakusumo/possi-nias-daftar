<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Fitur Daftar Lomba (sementara nonaktif)
    |--------------------------------------------------------------------------
    |
    | true  → fitur lomba AKTIF (halaman /lomba dan semua route lomba bisa diakses)
    | false → fitur lomba NONAKTIF (tombol di halaman utama dinonaktifkan dan
    |         semua URL /lomba/* dialihkan ke halaman utama)
    |
    | Ubah lewat file .env:  LOMBA_ENABLED=true|false
    | Setelah mengubah .env, jalankan: php artisan config:clear
    |
    */
    'enabled' => env('LOMBA_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Link khusus pendaftaran lomba
    |--------------------------------------------------------------------------
    |
    | Selama fitur lomba NONAKTIF, hanya admin dan pemegang link
    | https://<domain>/lomba/akses/<LOMBA_ACCESS_TOKEN> yang bisa masuk.
    | Kosongkan untuk mematikan link; ganti nilainya untuk mencabut link lama
    | (lalu jalankan: php artisan config:cache).
    |
    */
    'access_token' => env('LOMBA_ACCESS_TOKEN', ''),
];
