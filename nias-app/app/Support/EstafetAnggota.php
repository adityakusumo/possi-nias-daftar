<?php

namespace App\Support;

use App\Http\Controllers\LombaController;
use App\Models\A3Entry;
use App\Models\PesertaAtlet;
use App\Models\TimEstafet;

/**
 * Aturan anggota tim estafet, dipakai halaman "Anggota Estafet" dan "Proses Form A3".
 *
 *  - "Nomor estafet" = satu tim (baris A3 NOMOR='Estafet') pada satu gaya yang diisi waktunya.
 *  - Tiap nomor estafet wajib punya 4 perenang inti; cadangan (5–6) boleh kosong.
 *  - Anggota HARUS atlet kontingen ini yang juga terdaftar di nomor PERORANGAN
 *    (punya entry A3 Perorangan dengan minimal satu waktu).
 *  - Tim Putra = semua Pa, Tim Putri = semua Pi, Tim Mix = 2 Pa + 2 Pi (inti).
 *  - Cadangan: tim non-Mix maksimal 1; tim Mix maksimal 2 dan bila keduanya diisi
 *    harus 1 putra + 1 putri (mengisi 1 saja boleh).
 *  - KU atlet harus sama dengan KU tim, kecuali tim KU "OPEN" (semua KU boleh).
 *  - Daftar ini hanya acuan panitia: official masih boleh mengganti pada hari-H.
 *  - Satu atlet tidak boleh dobel dalam satu tim, dan tidak boleh jadi perenang inti
 *    di dua tim pada gaya estafet yang sama.
 */
class EstafetAnggota
{
    public const JUMLAH_INTI = 4;
    public const JUMLAH_SLOT = 6;

    /** Jumlah slot yang dipakai nomor ini: 4 inti + 1 cadangan (non-Mix) atau + 2 cadangan (Mix). */
    public static function jumlahSlot(array $nomor): int
    {
        return $nomor['mix'] ? self::JUMLAH_SLOT : self::JUMLAH_INTI + 1;
    }

    /** KU atlet cocok dengan KU tim? Tim KU "OPEN" menerima semua KU. */
    public static function kuCocok(array $nomor, ?string $kuAtlet): bool
    {
        $kuTim = strtoupper(trim((string) $nomor['ku']));

        return $kuTim === 'OPEN' || $kuTim === strtoupper(trim((string) $kuAtlet));
    }

    /** Label slot: 1–4 "Perenang n", 5–6 "Cadangan n". */
    public static function labelSlot(int $i): string
    {
        return $i <= self::JUMLAH_INTI ? "Perenang {$i}" : 'Cadangan ' . ($i - self::JUMLAH_INTI);
    }

    /** Semua nomor estafet kontingen (tim × gaya yang ada waktunya), urut nama tim lalu gaya. */
    public static function daftarNomor(string $asal): array
    {
        $hasil = [];
        $tim = A3Entry::where('ASAL', $asal)->where('NOMOR', 'Estafet')->orderBy('NAMAATLET')->get();
        foreach ($tim as $e) {
            foreach (LombaController::ESTAFET_STYLES as [$prefix, $dists, $template]) {
                foreach ($dists as $dist) {
                    if (empty($e->{$prefix . $dist . 'SS'})) {
                        continue;
                    }
                    $waktu = str_pad((string) $e->{$prefix . $dist . 'MM'}, 2, '0', STR_PAD_LEFT) . ':'
                        . str_pad((string) $e->{$prefix . $dist . 'SS'}, 2, '0', STR_PAD_LEFT) . '.'
                        . str_pad((string) $e->{$prefix . $dist . 'HS'}, 2, '0', STR_PAD_LEFT);
                    $hasil[] = [
                        'key'    => $e->NAMAATLET . '|' . $prefix . '|' . $dist,
                        'a3_id'  => $e->IDA3P,
                        'tim'    => $e->NAMAATLET,
                        'gender' => $e->GENDERMIX === '1' ? 'Mix' : $e->GENDER,   // Mix = GENDER 'Pa' + GENDERMIX '1' (VB6)
                        'ku'     => $e->KU,
                        'sp'     => $e->SP,
                        'prefix' => $prefix,
                        'jarak'  => $dist,
                        'gaya'   => sprintf($template, intdiv($dist, 4)),   // kolom A3 = jarak total
                        'waktu'  => $waktu,
                        // Gaya "Mix" atau tim bergender Mix → aturan 2 Pa + 2 Pi
                        'mix'    => str_ends_with($prefix, 'M') || $e->GENDERMIX === '1',
                    ];
                }
            }
        }

        return $hasil;
    }

    /**
     * Atlet yang boleh jadi anggota estafet: atlet kontingen ini yang terdaftar
     * di minimal satu nomor perorangan. Kunci = IDATLET.
     */
    public static function atletLayak(string $asal): array
    {
        $namaPerorangan = [];
        $entries = A3Entry::where('ASAL', $asal)
            ->where(fn ($q) => $q->whereNull('NOMOR')->orWhere('NOMOR', 'Perorangan'))
            ->get();
        foreach ($entries as $e) {
            foreach (LombaController::PERORANGAN_STYLES as [$prefix, $dists]) {
                foreach ($dists as $dist) {
                    if (!empty($e->{$prefix . $dist . 'SS'})) {
                        $namaPerorangan[strtoupper(trim($e->NAMAATLET))] = true;
                        continue 3;   // cukup satu nomor perorangan
                    }
                }
            }
        }

        $hasil = [];
        foreach (PesertaAtlet::where('ASAL', $asal)->orderBy('NAMAATLET')->get() as $a) {
            if (isset($namaPerorangan[strtoupper(trim($a->NAMAATLET))])) {
                $hasil[(int) $a->IDATLET] = [
                    'id'       => (int) $a->IDATLET,
                    'nama'     => $a->NAMAATLET,
                    'gender'   => $a->GENDER,
                    'ku'       => $a->KU,
                    'nonias'   => $a->NONIAS,
                    'tgllahir' => $a->TGLLAHIR,
                ];
            }
        }

        return $hasil;
    }

    /** Atlet layak yang gender & KU-nya cocok untuk nomor ini (Mix = semua gender, OPEN = semua KU). */
    public static function pilihanUntuk(array $nomor, array $layak): array
    {
        return array_filter($layak, fn ($a) => ($nomor['mix'] || $a['gender'] === $nomor['gender'])
            && self::kuCocok($nomor, $a['ku']));
    }

    /**
     * Cek susunan anggota satu nomor. $ids = [1 => IDATLET|null, ..., 6 => ...].
     * Mengembalikan daftar pesan salah (kosong = OK).
     */
    public static function cek(array $nomor, array $ids, array $layak): array
    {
        $salah = [];
        $dipakai = [];
        $pa = $pi = 0;
        $genderCadangan = [];
        $maks = self::jumlahSlot($nomor);

        for ($i = 1; $i <= self::JUMLAH_SLOT; $i++) {
            $id = $ids[$i] ?? null;
            if ($id && $i > $maks) {
                $salah[] = 'Tim non-Mix hanya boleh 1 cadangan.';
                continue;
            }
            if (!$id) {
                if ($i <= self::JUMLAH_INTI) {
                    $salah[] = self::labelSlot($i) . ' belum diisi.';
                }
                continue;
            }
            if (isset($dipakai[$id])) {
                $salah[] = self::labelSlot($i) . ' sama dengan ' . self::labelSlot($dipakai[$id]) . '.';
                continue;
            }
            $dipakai[$id] = $i;

            $a = $layak[$id] ?? null;
            if (!$a) {
                $nama = PesertaAtlet::find($id)?->NAMAATLET ?? "ID {$id}";
                $salah[] = self::labelSlot($i) . " ({$nama}) tidak terdaftar di nomor perorangan.";
                continue;
            }
            if (!$nomor['mix'] && $a['gender'] !== $nomor['gender']) {
                $salah[] = self::labelSlot($i) . " ({$a['nama']}) gendernya {$a['gender']}, tim ini {$nomor['gender']}.";
            }
            if (!self::kuCocok($nomor, $a['ku'])) {
                $salah[] = self::labelSlot($i) . " ({$a['nama']}) KU {$a['ku']}, tim ini KU {$nomor['ku']}.";
            }
            if ($i <= self::JUMLAH_INTI) {
                $a['gender'] === 'Pa' ? $pa++ : $pi++;
            } else {
                $genderCadangan[] = $a['gender'];
            }
        }

        if ($nomor['mix'] && count($genderCadangan) === 2 && $genderCadangan[0] === $genderCadangan[1]) {
            $salah[] = 'Dua cadangan tim Mix harus 1 putra + 1 putri.';
        }

        if ($nomor['mix'] && $pa + $pi === self::JUMLAH_INTI && ($pa !== 2 || $pi !== 2)) {
            $salah[] = "Tim Mix harus 2 putra + 2 putri (sekarang {$pa} Pa + {$pi} Pi).";
        }

        return $salah;
    }

    /**
     * Status semua nomor estafet kontingen, untuk ditampilkan & sebagai syarat Proses Form A3.
     * Tiap item = nomor + 'tim_row' (TimEstafet|null) + 'ids' + 'anggota' + 'salah'.
     */
    public static function status(string $asal): array
    {
        $layak = self::atletLayak($asal);
        $rows = TimEstafet::where('ASAL', $asal)->get()
            ->keyBy(fn ($r) => $r->NAMATIM . '|' . $r->PREFIX . '|' . $r->JARAK);

        $status = [];
        $intiPerGaya = [];   // [prefix|jarak][IDATLET] = [nama tim, ...]
        foreach (self::daftarNomor($asal) as $n) {
            $row = $rows[$n['key']] ?? null;
            $ids = $row ? $row->idAnggota() : array_fill(1, self::JUMLAH_SLOT, null);
            $n['tim_row'] = $row;
            $n['ids'] = $ids;
            $n['anggota'] = [];
            foreach ($ids as $i => $id) {
                $n['anggota'][$i] = $id ? ($layak[$id] ?? ['id' => $id, 'nama' => $row?->{"NAMAATLET{$i}"}, 'gender' => '?', 'ku' => '?', 'nonias' => '', 'tgllahir' => null]) : null;
            }
            $n['salah'] = $row ? self::cek($n, $ids, $layak) : ['Anggota tim belum diisi.'];
            if ($row) {
                for ($i = 1; $i <= self::JUMLAH_INTI; $i++) {
                    if ($ids[$i]) {
                        $intiPerGaya[$n['prefix'] . '|' . $n['jarak']][$ids[$i]][] = $n['tim'];
                    }
                }
            }
            $status[] = $n;
        }

        // Satu atlet tidak boleh jadi perenang inti di dua tim pada gaya yang sama
        foreach ($status as &$n) {
            if (!$n['tim_row']) {
                continue;
            }
            for ($i = 1; $i <= self::JUMLAH_INTI; $i++) {
                $id = $n['ids'][$i];
                $timLain = array_diff($intiPerGaya[$n['prefix'] . '|' . $n['jarak']][$id] ?? [], [$n['tim']]);
                if ($id && $timLain) {
                    $nama = $n['anggota'][$i]['nama'] ?? '';
                    $n['salah'][] = "{$nama} juga perenang di tim " . implode(', ', $timLain) . " pada gaya yang sama.";
                }
            }
        }
        unset($n);

        return $status;
    }

    /** Daftar masalah singkat untuk Proses Form A3 (kosong = semua lengkap & benar). */
    public static function masalah(string $asal): array
    {
        $hasil = [];
        foreach (self::status($asal) as $n) {
            foreach ($n['salah'] as $s) {
                $hasil[] = "{$n['tim']} — {$n['gaya']}: {$s}";
            }
        }

        return $hasil;
    }
}
