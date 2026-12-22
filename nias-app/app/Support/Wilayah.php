<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Daftar provinsi dan kota/kabupaten se-Indonesia untuk pilihan kontingen
 * kompetisi Antar Kota. Sumber: tabel PilihanPesertaKotaKab (514 kota/kab, 34 provinsi).
 */
class Wilayah
{
    /** [PROVINSI => [['jenis' => 'KAB', 'nama' => 'SIDOARJO', 'value' => 'KAB|SIDOARJO', 'label' => 'KAB. SIDOARJO'], ...]] */
    public static function kotaPerProvinsi(): array
    {
        $hasil = [];
        $rows = DB::table('PilihanPesertaKotaKab')
            ->whereNotNull('NAMAKOTA')->where('NAMAKOTA', '!=', '')
            ->orderBy('NAMAPROPINSI')->orderBy('JENIS', 'desc')->orderBy('NAMAKOTA')   // KOTA dulu, lalu KAB
            ->get(['JENIS', 'NAMAKOTA', 'NAMAPROPINSI']);
        foreach ($rows as $r) {
            $jenis = strtoupper(trim($r->JENIS));
            $nama = strtoupper(trim($r->NAMAKOTA));
            $prov = strtoupper(trim($r->NAMAPROPINSI));
            $hasil[$prov][] = [
                'jenis' => $jenis,
                'nama'  => $nama,
                'value' => $jenis . '|' . $nama,
                'label' => $jenis === 'KAB' ? "KAB. {$nama}" : "KOTA {$nama}",
            ];
        }

        return $hasil;
    }

    /** Apakah kombinasi provinsi + jenis + kota ada di daftar resmi. */
    public static function valid(string $provinsi, string $jenis, string $kota): bool
    {
        return DB::table('PilihanPesertaKotaKab')
            ->whereRaw('UPPER(TRIM(NAMAPROPINSI)) = ?', [strtoupper(trim($provinsi))])
            ->whereRaw('UPPER(TRIM(JENIS)) = ?', [strtoupper(trim($jenis))])
            ->whereRaw('UPPER(TRIM(NAMAKOTA)) = ?', [strtoupper(trim($kota))])
            ->exists();
    }
}
