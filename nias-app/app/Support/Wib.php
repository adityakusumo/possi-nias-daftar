<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Semua tanggal & jam yang dilihat pengguna memakai WIB (Asia/Jakarta, UTC+7).
 *
 * Catatan: database tetap menyimpan waktu dalam UTC (config app.timezone = UTC),
 * jadi di sini hanya "hari ini / sekarang" dan tampilan yang diubah ke WIB.
 * Tanpa ini, antara jam 00:00–07:00 WIB server masih menganggap "kemarin".
 */
class Wib
{
    public const TZ = 'Asia/Jakarta';

    /** Jam sekarang dalam WIB — untuk ditampilkan / nama file / kode bulan. */
    public static function now(): Carbon
    {
        return Carbon::now(self::TZ);
    }

    /**
     * Tanggal hari ini menurut WIB, jam 00:00, dalam zona app (UTC).
     * Bentuknya sama dengan kolom tanggal dari database (EXPIRED, TGLDAFTAR, ...),
     * jadi aman dibandingkan / dihitung selisih harinya.
     */
    public static function today(): Carbon
    {
        return Carbon::parse(self::now()->toDateString());
    }

    /**
     * Apakah sebuah tanggal (mis. EXPIRED) sudah lewat atau jatuh hari ini (WIB).
     * Pengganti ->isPast() untuk kolom tanggal: masa berlaku habis pada tanggalnya.
     */
    public static function lewat(CarbonInterface|string|null $tanggal): bool
    {
        if (!$tanggal) {
            return false;
        }
        $t = $tanggal instanceof CarbonInterface ? $tanggal : Carbon::parse($tanggal);

        return $t->copy()->startOfDay()->lte(self::today());
    }

    /** Format waktu dari database (UTC) ke WIB, mis. "22/12/2026 12:05". */
    public static function format(CarbonInterface|string|null $waktu, string $format = 'd/m/Y H:i'): ?string
    {
        if (!$waktu) {
            return null;
        }
        $t = $waktu instanceof CarbonInterface ? Carbon::instance($waktu) : Carbon::parse($waktu);

        return $t->copy()->timezone(self::TZ)->format($format);
    }
}
