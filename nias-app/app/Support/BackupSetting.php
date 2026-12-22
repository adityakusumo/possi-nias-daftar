<?php

namespace App\Support;

use App\Models\AppSetting;
use Carbon\Carbon;

/**
 * Pengaturan backup otomatis database (disimpan di tabel app_settings).
 * Dipakai oleh halaman admin (Pengaturan > Backup Database) dan oleh
 * perintah `php artisan db:backup` yang dijalankan cron tiap menit.
 */
class BackupSetting
{
    public const SATUAN = ['menit' => 'Menit', 'jam' => 'Jam', 'hari' => 'Hari'];
    public const FOLDER_DEFAULT = '/home/itpossijatim/NIAS_DB/auto_backup';
    public const MIN_MENIT = 5;          // backup paling sering tiap 5 menit
    public const MIN_FILE_DISIMPAN = 5;  // file terbaru yang selalu disimpan

    /** Semua pengaturan + status terakhir dalam satu array. */
    public static function semua(): array
    {
        return [
            'aktif'        => AppSetting::get('backup_aktif', '0') === '1',
            'folder'       => AppSetting::get('backup_folder', self::FOLDER_DEFAULT),
            'interval'     => (int) AppSetting::get('backup_interval', '1'),
            'satuan'       => AppSetting::get('backup_satuan', 'hari'),
            'simpan_hari'  => (int) AppSetting::get('backup_simpan_hari', '14'),
            'terakhir'     => AppSetting::get('backup_terakhir'),          // waktu UTC
            'status'       => AppSetting::get('backup_status'),
            'file_terakhir'=> AppSetting::get('backup_file_terakhir'),
            'daftar'       => json_decode(AppSetting::get('backup_daftar', '[]'), true) ?: [],
            'minta'        => AppSetting::get('backup_minta_sekarang', '0') === '1',
            'cron_terakhir'=> AppSetting::get('backup_cron_terakhir'),     // tanda cron masih jalan
        ];
    }

    /** Jarak antar backup dalam menit (mis. 2 jam = 120). */
    public static function intervalMenit(int $nilai, string $satuan): int
    {
        return $nilai * match ($satuan) {
            'jam'  => 60,
            'hari' => 1440,
            default => 1,
        };
    }

    /** Kapan backup berikutnya dijadwalkan (null = segera / tidak aktif). */
    public static function berikutnya(array $s): ?Carbon
    {
        if (!$s['aktif'] || !$s['terakhir']) {
            return null;
        }

        return Carbon::parse($s['terakhir'])->addMinutes(self::intervalMenit($s['interval'], $s['satuan']));
    }

    /**
     * Cek folder tujuan. Mengembalikan pesan salah, atau null kalau boleh.
     * Backup TIDAK boleh di dalam /var/www (bisa ikut terbaca dari web).
     */
    public static function cekFolder(string $folder): ?string
    {
        if (!preg_match('#^/[A-Za-z0-9._/ -]+$#', $folder)) {
            return 'Folder harus path lengkap Linux yang diawali "/", tanpa karakter aneh.';
        }
        if (str_contains($folder, '..')) {
            return 'Folder tidak boleh mengandung "..".';
        }
        $norm = rtrim($folder, '/') . '/';
        foreach (['/var/www/', '/etc/', '/proc/', '/sys/', '/dev/', '/boot/', '/bin/', '/sbin/', '/usr/'] as $larang) {
            if (str_starts_with($norm, $larang)) {
                return "Folder di dalam {$larang} tidak diizinkan.";
            }
        }
        if ($norm === '/') {
            return 'Folder tidak boleh root "/".';
        }

        return null;
    }
}
