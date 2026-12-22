<?php

namespace App\Console\Commands;

use App\Models\HasilAtlet;
use App\Models\HasilEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/**
 * Import hasil lomba dari file .mdb aplikasi lomba (VB6) ke tabel
 * hasil_event + hasil_atlet, untuk halaman "Statistik Atlet".
 *
 * Contoh pemakaian (di server, dari folder nias-app):
 *   php artisan hasil:import ~/HasilLomba/Diving-GubCup2026.mdb --dry-run
 *   php artisan hasil:import ~/HasilLomba/Diving-GubCup2026.mdb
 *
 * Aturan pencocokan atlet (supaya yakin itu atlet yang sama):
 *   No NIAS + Nama + Gender + Tanggal lahir di file lomba HARUS SAMA dengan
 *   data di tabel NIAS. Kalau salah satu beda, hasil tetap disimpan tetapi
 *   tidak ditempelkan ke atlet mana pun (nonias = NULL) dan tidak tampil.
 *   Pengecualian: tanggal lahir dengan tanggal & bulan tertukar tetap
 *   diterima (salah ketik dd/mm vs mm/dd yang sering terjadi di file lomba).
 *
 * Import ulang event yang sama aman: hasil lama event itu dihapus lalu
 * diganti dengan isi file yang baru (dalam satu transaksi).
 *
 * Butuh: mdbtools (perintah mdb-export) terpasang di server.
 */
class ImportHasilLomba extends Command
{
    protected $signature = 'hasil:import
        {mdb : Lokasi file .mdb hasil lomba}
        {--table= : Nama tabel hasil di .mdb (default: otomatis, mis. HasilLombaKU)}
        {--kdevent= : Kode event yang diimport (default: dari tabel MstEvent)}
        {--dry-run : Hanya tampilkan ringkasan, tidak menulis ke database}
        {--nama-file= : Nama file asli yang dicatat (dipakai halaman upload admin)}';

    protected $description = 'Import hasil lomba perorangan dari file .mdb ke Statistik Atlet';

    // Tabel-tabel di .mdb yang biasanya berisi hasil lomba, dicoba berurutan.
    private const KANDIDAT_TABEL = ['HasilLombaKU', 'HasilLomba', 'HasilLombaOpen'];

    public function handle(): int
    {
        $mdb = $this->argument('mdb');
        if (!is_file($mdb)) {
            $this->error("File tidak ditemukan: {$mdb}");
            return self::FAILURE;
        }

        // ── 1. Info event dari tabel MstEvent ───────────────────────────────
        $events = $this->exportTable($mdb, 'MstEvent');
        $kdevent = $this->option('kdevent') ?: ($events[0]['KDEVENT'] ?? null);
        if (!$kdevent) {
            $this->error('KDEVENT tidak ditemukan di MstEvent. Isi manual dengan --kdevent=...');
            return self::FAILURE;
        }
        $infoEvent = collect($events)->firstWhere('KDEVENT', $kdevent) ?? [];
        $this->info("Event   : {$kdevent} — " . ($infoEvent['NAMAEVENT'] ?? '?'));

        // ── 2. Pilih tabel hasil: yang paling banyak berisi waktu untuk event ini
        $tabel = $this->option('table');
        $rows  = [];
        foreach ($tabel ? [$tabel] : self::KANDIDAT_TABEL as $kandidat) {
            $isi = array_filter(
                $this->exportTable($mdb, $kandidat),
                fn ($r) => ($r['KDEVENT'] ?? '') === $kdevent
            );
            $adaWaktu = count(array_filter($isi, fn ($r) => str_contains($r['HASIL'] ?? '', ':')));
            $this->line("  tabel {$kandidat}: " . count($isi) . " baris, {$adaWaktu} berisi waktu");
            if ($adaWaktu > 0 && count($isi) > count($rows)) {
                $rows  = $isi;
                $tabel = $kandidat;
            }
        }
        if (!$rows) {
            $this->error("Tidak ada hasil lomba untuk event {$kdevent} di file ini.");
            return self::FAILURE;
        }
        $this->info("Sumber  : tabel {$tabel}");

        // Hanya nomor perorangan; estafet (beregu) tidak ditempelkan ke 1 atlet.
        $rows = array_values(array_filter($rows, fn ($r) => ($r['NOMOR'] ?? '') === 'Perorangan'));

        // Urutan gaya untuk urutan kolom di tabel (MstGaya.NoUrut)
        $urutGaya = [];
        foreach ($this->exportTable($mdb, 'MstGaya') as $g) {
            $urutGaya[$g['Gaya']] = (int) $g['NoUrut'];
        }

        // ── 3. Data atlet NIAS untuk pencocokan, diindeks per No NIAS ───────
        // Pakai DB::table (bukan model NiasExisting) supaya atlet dari club
        // non-aktif pun tetap bisa dicocokkan; filter tampilan ada di halaman.
        $nias = DB::table('NIAS')
            ->select('NONIAS', 'NAMA', 'GENDER', 'TGLLAHIR')
            ->get()
            ->keyBy('NONIAS');

        // ── 4. Cocokkan tiap baris hasil dengan atlet NIAS ──────────────────
        $siap   = [];
        $statistik = ['cocok' => 0, 'tanpa_nias' => 0, 'tidak_cocok' => 0, 'tgl_tertukar' => 0];
        $now = now();
        foreach ($rows as $r) {
            $nonias   = $this->bersihkanNonias($r['NONISDA'] ?? '');
            $tgllahir = $r['TGLLAHIR'] ?: null;

            $atlet = $nonias ? ($nias[$nonias] ?? null) : null;
            $identitasSama = $atlet
                && $this->normalNama($atlet->NAMA) === $this->normalNama($r['NAMAATLET'])
                && $atlet->GENDER === $r['GENDER'];

            // Tanggal lahir harus sama. Pengecualian: tanggal & bulan tertukar
            // (salah ketik dd/mm vs mm/dd di aplikasi lomba, mis. 2008-12-08
            // tertulis 2008-08-12) tetap dianggap sama, karena No NIAS, nama
            // dan gender sudah identik.
            $tglPersis   = $identitasSama && (string) $atlet->TGLLAHIR === (string) $tgllahir;
            $tglTertukar = $identitasSama && !$tglPersis
                && $this->tukarTanggalBulan((string) $tgllahir) === (string) $atlet->TGLLAHIR;
            $sama = $tglPersis || $tglTertukar;

            if ($tglTertukar) {
                $tgllahir = $atlet->TGLLAHIR; // simpan tanggal yang benar (versi NIAS)
                $statistik['tgl_tertukar']++;
            }

            if ($sama) {
                $statistik['cocok']++;
            } elseif (!$nonias) {
                $statistik['tanpa_nias']++;
            } else {
                $statistik['tidak_cocok']++;
                $this->warn("  tidak cocok: {$nonias} {$r['NAMAATLET']} ({$r['GENDER']}, {$tgllahir})");
            }

            // Waktu sah berformat mm:ss.cc; "........" atau kosong = tidak ada waktu
            $hasil = str_contains($r['HASIL'] ?? '', ':') ? $r['HASIL'] : null;
            $ket   = trim($r['KETERANGAN'] ?? '') ?: null;

            $siap[] = [
                'nonias'     => $sama ? $nonias : null,  // hanya ditempelkan kalau 4 data sama
                'nama_atlet' => trim(preg_replace('/\s+/', ' ', $r['NAMAATLET'])),
                'gender'     => $r['GENDER'] ?: null,
                'tgllahir'   => $tgllahir,
                'asal'       => $r['ASAL'] ?: null,
                'noacara'    => $r['NOACARA'] ?: null,
                'gaya'       => $r['GAYA'],
                'urut_gaya'  => $urutGaya[$r['GAYA']] ?? 99,
                'ku'         => $r['KU'] ?: null,
                'daftar'     => str_contains($r['DAFTAR'] ?? '', ':') ? $r['DAFTAR'] : null,
                'hasil'      => $hasil,
                // peringkat hanya berarti kalau atlet punya waktu sah
                'peringkat'  => ($hasil && !$ket && ctype_digit($r['NOURUTJUARA'] ?? '')) ? (int) $r['NOURUTJUARA'] : null,
                'keterangan' => $ket,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->table(['Hasil perorangan', 'Cocok atlet NIAS', '(dari situ: tgl/bln tertukar)', 'Tanpa No NIAS', 'No NIAS ada tapi data beda'], [[
            count($siap), $statistik['cocok'], $statistik['tgl_tertukar'], $statistik['tanpa_nias'], $statistik['tidak_cocok'],
        ]]);

        if ($this->option('dry-run')) {
            $this->comment('Dry-run: tidak ada yang ditulis ke database.');
            return self::SUCCESS;
        }

        // ── 5. Simpan dalam satu transaksi (gagal = tidak ada yang berubah) ─
        DB::transaction(function () use ($kdevent, $infoEvent, $mdb, $tabel, $siap, $statistik) {
            // Event dikenali dari kode + tanggal mulai: kode saja tidak unik antar
            // tahun (Kejurda 2025 & 2026 sama-sama "Kejurda Selam 1").
            // Import ulang file yang sama → event yang sama diperbarui, bukan dobel.
            $event = HasilEvent::updateOrCreate([
                'kdevent'  => $kdevent,
                'tglmulai' => ($infoEvent['TGLMULAIEVENT'] ?? '') ?: null,
            ], [
                'namaevent'    => $infoEvent['NAMAEVENT'] ?? $kdevent,
                'tglakhir'     => ($infoEvent['TGLAKHIREVENT'] ?? '') ?: null,
                'lokasi'       => $infoEvent['LOKASI'] ?? null,
                'sumber_file'  => $this->option('nama-file') ?: basename($mdb),
                'sumber_tabel' => $tabel,
                'jumlah_hasil' => count($siap),
                'jumlah_cocok' => $statistik['cocok'],
            ]);

            // Import ulang: buang hasil lama event ini lalu isi dengan yang baru
            HasilAtlet::where('hasil_event_id', $event->id)->delete();
            // Insert per 500 baris supaya query tidak terlalu besar
            foreach (array_chunk($siap, 500) as $potongan) {
                HasilAtlet::insert(array_map(
                    fn ($baris) => $baris + ['hasil_event_id' => $event->id],
                    $potongan
                ));
            }
        });

        $this->info("Selesai: {$statistik['cocok']} hasil ditempelkan ke atlet NIAS.");
        return self::SUCCESS;
    }

    /**
     * Baca satu tabel .mdb lewat mdb-export → array of [kolom => nilai].
     * Tanggal diminta dalam format YYYY-MM-DD supaya langsung cocok dengan MariaDB.
     */
    private function exportTable(string $mdb, string $table): array
    {
        // Pakai path lengkap bila ada: saat dijalankan dari web (halaman upload admin)
        // PATH milik PHP-FPM bisa kosong sehingga "mdb-export" saja tidak ditemukan.
        $bin = is_executable('/usr/bin/mdb-export') ? '/usr/bin/mdb-export' : 'mdb-export';
        $proses = Process::timeout(300)->run([$bin, '-T', '%Y-%m-%d', $mdb, $table]);
        if (!$proses->successful()) {
            $this->warn("  (tabel {$table} tidak bisa dibaca: " . trim($proses->errorOutput()) . ')');
            return [];
        }

        // Pakai fgetcsv dari stream supaya nama yang berisi baris baru tetap terbaca benar
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $proses->output());
        rewind($stream);

        $header = fgetcsv($stream, null, ',', '"', '');
        $rows = [];
        while ($header && ($data = fgetcsv($stream, null, ',', '"', '')) !== false) {
            if (count($data) === count($header)) {
                $rows[] = array_combine($header, $data);
            }
        }
        fclose($stream);
        return $rows;
    }

    /**
     * No NIAS di file lomba ditulis dengan tanda kutip di depan ('0513...)
     * agar Excel tidak membuang angka 0. Nilai "-" / "NONIAS" = tidak punya NIAS.
     */
    private function bersihkanNonias(string $v): ?string
    {
        $v = trim(ltrim(trim($v), "'"));
        return ($v === '' || $v === '-' || strtoupper($v) === 'NONIAS') ? null : $v;
    }

    /**
     * "2008-08-12" → "2008-12-08" (tukar bulan dan tanggal).
     * Hasilnya null kalau tanggal hasil tukar tidak valid (mis. tanggal 25 → bulan 25).
     */
    private function tukarTanggalBulan(string $tgl): ?string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tgl, $m) || $m[2] === $m[3]) {
            return null;
        }
        return checkdate((int) $m[3], (int) $m[2], (int) $m[1]) ? "{$m[1]}-{$m[3]}-{$m[2]}" : null;
    }

    /**
     * Nama dibandingkan tanpa peduli huruf besar/kecil, tanda baca, dan spasi
     * ganda. Contoh: "Dimas Putra" == "DIMAS  PUTRA".
     */
    private function normalNama(?string $nama): string
    {
        $nama = strtoupper((string) $nama);
        $nama = preg_replace('/[^A-Z]+/', ' ', $nama);
        return trim($nama);
    }
}
