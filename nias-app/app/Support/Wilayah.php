<?php

namespace App\Support;

/**
 * Daftar provinsi dan kota/kabupaten se-Indonesia untuk pilihan kontingen
 * (Data Kontingen & Lengkapi Data Pendaftaran).
 *
 * Sumber: app/Support/data/wilayah_indonesia.php — 38 provinsi, 514 kab/kota
 * (Kepmendagri No. 300.2.2-2138 Tahun 2025). Tabel lama PilihanPesertaKotaKab
 * (34 provinsi, pemekaran Papua belum ada) dibiarkan apa adanya untuk VB6.
 */
class Wilayah
{
    private static ?array $cache = null;

    /** [PROVINSI => [['jenis' => 'KAB', 'nama' => 'SIDOARJO', 'value' => 'KAB|SIDOARJO', 'label' => 'KAB. SIDOARJO'], ...]] */
    public static function kotaPerProvinsi(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $data = require __DIR__ . '/data/wilayah_indonesia.php';
        ksort($data);   // provinsi urut abjad
        $hasil = [];
        foreach ($data as $prov => $daftar) {
            // KOTA dulu, lalu KAB; masing-masing urut abjad (sama seperti sebelumnya)
            usort($daftar, fn ($a, $b) => [$b[0], $a[1]] <=> [$a[0], $b[1]]);
            foreach ($daftar as [$jenis, $nama]) {
                $hasil[$prov][] = [
                    'jenis' => $jenis,
                    'nama'  => $nama,
                    'value' => $jenis . '|' . $nama,
                    'label' => $jenis === 'KAB' ? "KAB. {$nama}" : "KOTA {$nama}",
                ];
            }
        }

        return self::$cache = $hasil;
    }

    /** Apakah kombinasi provinsi + jenis + kota ada di daftar resmi. */
    public static function valid(string $provinsi, string $jenis, string $kota): bool
    {
        $prov = strtoupper(trim($provinsi));
        $nilai = strtoupper(trim($jenis)) . '|' . strtoupper(trim($kota));
        foreach (self::kotaPerProvinsi()[$prov] ?? [] as $k) {
            if ($k['value'] === $nilai) {
                return true;
            }
        }

        return false;
    }
}
