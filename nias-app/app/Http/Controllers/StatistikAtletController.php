<?php

namespace App\Http\Controllers;

use App\Models\HasilAtlet;
use App\Models\HasilEvent;
use App\Models\Nias;
use App\Models\NiasExisting;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Halaman "Statistik Atlet": hasil lomba (waktu per gaya) tiap atlet NIAS
 * pada event yang dipilih (mis. GubCup2026).
 *
 * Aturan akses:
 *   - Admin  : melihat semua atlet, bisa filter per club.
 *   - Lainnya: hanya atlet yang SEKARANG terdaftar di club-nya sendiri.
 *
 * "Sekarang" = club di tabel NIAS (diperbarui dari DBNIAS.mdb), bukan club
 * yang tertulis di file lomba. Jadi kalau atlet mutasi dari club A ke B,
 * official club A tidak lagi melihat atlet itu, dan official club B
 * langsung melihat seluruh riwayat hasilnya.
 */
class StatistikAtletController extends Controller
{
    // Jumlah atlet per halaman tabel
    private const PER_HALAMAN = 25;

    public function index(Request $request)
    {
        $user    = Auth::user();
        $isAdmin = $user->role === 'admin';

        // Semua event yang sudah diimport → ditampilkan sebagai tombol
        $events = HasilEvent::orderByDesc('tglmulai')->orderByDesc('id')->get();

        // Jumlah atlet yang BOLEH dilihat user ini per event (angka di tombol)
        $jumlahPerEvent = HasilAtlet::query()
            ->whereNotNull('nonias')
            ->whereIn('nonias', $this->atletTerlihat($request, $user, false)->select('NONIAS'))
            ->selectRaw('hasil_event_id, COUNT(DISTINCT nonias) AS jumlah')
            ->groupBy('hasil_event_id')
            ->pluck('jumlah', 'hasil_event_id');

        // Event yang sedang dipilih (?event=ID). Belum pilih = tampilkan tombol saja.
        $event = $request->filled('event') ? $events->firstWhere('id', (int) $request->event) : null;

        $data = [
            'events'         => $events,
            'jumlahPerEvent' => $jumlahPerEvent,
            'event'          => $event,
            'isAdmin'        => $isAdmin,
            'namaclub'       => $user->namaclub,
            'allClubs'       => $isAdmin ? $this->daftarClub() : collect(),
        ];

        if ($event) {
            $atlet = $this->queryAtletEvent($event, $request, $user)
                ->paginate(self::PER_HALAMAN)
                ->withQueryString();

            $data['atlet']      = $atlet;
            $data['daftarGaya'] = $this->daftarGaya($event);
            $data['hasil']      = $this->hasilPerAtlet($event, $atlet->pluck('NONIAS'));
        }

        return view('nias.statistik', $data);
    }

    /**
     * Export tabel statistik event terpilih ke XLSX / CSV.
     * Filter (club, cari, gender, gaya) sama persis dengan yang tampil di halaman.
     */
    public function export(Request $request)
    {
        $user    = Auth::user();
        $isAdmin = $user->role === 'admin';

        $event = HasilEvent::find((int) $request->event);
        if (!$event) {
            return back()->with('error', 'Pilih event terlebih dahulu sebelum export.');
        }

        $format = $request->get('format', 'xlsx') === 'csv' ? 'csv' : 'xlsx';

        $atlet = $this->queryAtletEvent($event, $request, $user)->get();
        if ($atlet->isEmpty()) {
            return back()->with('error', 'Tidak ada data atlet untuk diekspor.');
        }

        $daftarGaya = $this->daftarGaya($event);
        $hasil      = $this->hasilPerAtlet($event, $atlet->pluck('NONIAS'));

        // Header: identitas atlet lalu satu kolom per gaya lomba
        $header = ['NO', 'NAMA', 'NO NIAS', 'GENDER', 'TGL LAHIR', 'CLUB', 'KU'];
        foreach ($daftarGaya as $gaya) {
            $header[] = $gaya;
        }

        $rows = [];
        foreach ($atlet as $i => $a) {
            $hasilAtlet = $hasil[$a->NONIAS] ?? collect();
            $row = [
                $i + 1,
                $a->NAMA,
                "'" . $a->NONIAS,  // tanda kutip agar Excel tidak membuang angka 0 di depan
                $a->GENDER === 'Pa' ? 'Putra' : 'Putri',
                $a->TGLLAHIR ? Carbon::parse($a->TGLLAHIR)->format('d/m/Y') : '',
                $a->NAMACLUB,
                $hasilAtlet->flatten()->pluck('ku')->filter()->unique()->implode(', '),
            ];
            foreach ($daftarGaya as $gaya) {
                // Satu atlet bisa turun di gaya yang sama lebih dari sekali (beda KU) → digabung
                $row[] = ($hasilAtlet[$gaya] ?? collect())->map(fn ($h) => $h->tampilan())->implode(' / ');
            }
            $rows[] = $row;
        }

        $scope    = $isAdmin ? ($request->club ?: 'SemuaClub') : $user->namaclub;
        $namaFile = 'StatistikAtlet_' . preg_replace('/[^A-Za-z0-9_]/', '_', $event->kdevent . '_' . $scope)
            . '_' . now()->format('Ymd_His') . '.' . $format;

        if ($format === 'xlsx') {
            $tmp = tempnam(sys_get_temp_dir(), 'statistik_xlsx_') . '.xlsx';
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle(substr(preg_replace('/[^A-Za-z0-9 ]/', '', $event->kdevent), 0, 31) ?: 'Statistik');
            $sheet->fromArray(array_merge([$header], $rows), null, 'A1');

            $lastCol = Coordinate::stringFromColumnIndex(count($header));
            $sheet->getStyle("A1:{$lastCol}1")->getFont()->setBold(true);
            $sheet->freezePane('C2'); // kunci baris header + kolom nama saat di-scroll
            foreach (range(1, count($header)) as $c) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
            }

            (new Xlsx($spreadsheet))->save($tmp);
            $spreadsheet->disconnectWorksheets();

            return response()->download($tmp, $namaFile, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        }

        // CSV: UTF-8 dengan BOM supaya Excel membaca huruf dengan benar
        $tmp = tempnam(sys_get_temp_dir(), 'statistik_csv_');
        $out = fopen($tmp, 'w');
        fwrite($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($out, $header, ',', '"', '\\');
        foreach ($rows as $row) {
            fputcsv($out, $row, ',', '"', '\\');
        }
        fclose($out);

        return response()->download($tmp, $namaFile, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Halaman detail 1 atlet: grafik perkembangan waktu per gaya dari event
     * ke event, plus tabel seluruh hasil lombanya.
     * Aturan akses sama: official hanya bisa membuka atlet club-nya sendiri.
     */
    public function atlet(Request $request, string $nonias)
    {
        $user = Auth::user();

        // Atlet harus termasuk yang boleh dilihat user ini (club sendiri utk official)
        $atlet = $this->atletTerlihat($request, $user, false)
            ->select('NONIAS', 'NAMA', 'GENDER', 'TGLLAHIR', 'NAMACLUB')
            ->where('NONIAS', $nonias)
            ->first();
        abort_unless($atlet, 404, 'Atlet tidak ditemukan atau bukan atlet club Anda.');

        // Semua hasil atlet ini di semua event, urut dari event terlama
        $hasil = HasilAtlet::with('event')
            ->where('nonias', $nonias)
            ->join('hasil_event', 'hasil_event.id', '=', 'hasil_atlet.hasil_event_id')
            ->orderBy('hasil_event.tglmulai')
            ->orderBy('hasil_atlet.urut_gaya')
            ->select('hasil_atlet.*')
            ->get();

        // Data grafik: per gaya, daftar titik {event, tanggal, detik, waktu}.
        // Hanya hasil dengan waktu sah (DQ / No Dive tidak punya waktu).
        $grafik = $hasil->filter(fn ($h) => $h->hasil && !$h->keterangan)
            ->groupBy('gaya')
            ->map(fn ($baris) => $baris->map(fn ($h) => [
                'event'   => $h->event->kdevent,
                'nama'    => $h->event->namaevent,
                'tanggal' => $h->event->tglmulai?->format('d/m/Y'),
                'detik'   => $this->keDetik($h->hasil),
                'waktu'   => $h->hasil,
                'ku'      => $h->ku,
                'rank'    => $h->peringkat,
            ])->values());

        // Urutkan tombol gaya sesuai urutan MstGaya
        $urutan = $hasil->pluck('urut_gaya', 'gaya');
        $grafik = $grafik->sortBy(fn ($v, $gaya) => $urutan[$gaya] ?? 99);

        // Tombol "Kembali" kembali ke event yang tadi dibuka (kalau ada)
        $kembali = route('nias.statistik', array_filter($request->only('event', 'club')));

        return view('nias.statistik_atlet', compact('atlet', 'hasil', 'grafik', 'kembali'));
    }

    /**
     * "01:02.34" (menit:detik.perseratus) → 62.34 detik, untuk sumbu grafik.
     */
    private function keDetik(string $waktu): float
    {
        [$menit, $detik] = array_pad(explode(':', $waktu, 2), -2, '0');
        return round((int) $menit * 60 + (float) $detik, 2);
    }

    // ─────────────────────────────────────────────────────────────────────
    // Helper
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Query atlet NIAS yang BOLEH dilihat user ini.
     * Inilah inti aturan akses: non-admin dikunci ke club-nya sendiri
     * berdasarkan club atlet saat ini di tabel NIAS (ikut berubah saat mutasi).
     *
     * $pakaiFilterClub = false dipakai untuk angka di tombol event, supaya
     * angka tidak ikut berubah saat admin memilih filter club.
     */
    private function atletTerlihat(Request $request, $user, bool $pakaiFilterClub = true): Builder
    {
        // NiasExisting sudah otomatis menyembunyikan club non-aktif (global scope)
        $query = NiasExisting::query();

        if ($user->role === 'admin') {
            if ($pakaiFilterClub && $request->filled('club')) {
                $query->where('NAMACLUB', $request->club);
            }
        } else {
            // Official: hanya atlet club sendiri yang masih aktif (belum berhenti)
            $query->where('NAMACLUB', $user->namaclub)->aktif();
        }

        return $query;
    }

    /**
     * Atlet yang punya hasil di event terpilih + filter dari form pencarian.
     */
    private function queryAtletEvent(HasilEvent $event, Request $request, $user): Builder
    {
        // Subquery: No NIAS semua atlet yang punya hasil di event ini
        $punyaHasil = HasilAtlet::select('nonias')
            ->where('hasil_event_id', $event->id)
            ->whereNotNull('nonias');

        // Filter gaya: hanya atlet yang turun di gaya tersebut
        if ($request->filled('gaya')) {
            $punyaHasil->where('gaya', $request->gaya);
        }

        $query = $this->atletTerlihat($request, $user)
            ->select('NONIAS', 'NAMA', 'GENDER', 'TGLLAHIR', 'NAMACLUB') // tanpa NIK (data sensitif)
            ->whereIn('NONIAS', $punyaHasil);

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn ($q) => $q->where('NAMA', 'like', "%{$s}%")->orWhere('NONIAS', 'like', "%{$s}%"));
        }

        if (in_array($request->gender, ['Pa', 'Pi'], true)) {
            $query->where('GENDER', $request->gender);
        }

        // Admin: urut per club lalu nama; official: cukup urut nama
        if ($user->role === 'admin') {
            $query->orderBy('NAMACLUB');
        }
        return $query->orderBy('NAMA');
    }

    /**
     * Daftar gaya (= kolom tabel) yang ada di event ini, urut sesuai MstGaya.
     */
    private function daftarGaya(HasilEvent $event): Collection
    {
        return HasilAtlet::where('hasil_event_id', $event->id)
            ->whereNotNull('nonias')
            ->selectRaw('gaya, MIN(urut_gaya) AS urut')
            ->groupBy('gaya')
            ->orderBy('urut')
            ->orderBy('gaya')
            ->pluck('gaya');
    }

    /**
     * Ambil hasil lomba untuk sekumpulan atlet, dikelompokkan:
     *   [nonias => [gaya => [HasilAtlet, ...]]]
     * Sehingga di view cukup: $hasil[$nonias][$gaya].
     */
    private function hasilPerAtlet(HasilEvent $event, Collection $daftarNonias): Collection
    {
        if ($daftarNonias->isEmpty()) {
            return collect();
        }

        return HasilAtlet::where('hasil_event_id', $event->id)
            ->whereIn('nonias', $daftarNonias)
            ->orderBy('ku')
            ->get()
            ->groupBy('nonias')
            ->map(fn ($baris) => $baris->groupBy('gaya'));
    }

    /**
     * Pilihan club untuk dropdown filter admin (sama seperti halaman NIAS existing).
     */
    private function daftarClub(): Collection
    {
        return collect(Nias::canonicalClubNames(
            collect(Nias::activeClubNames())
                ->concat(NiasExisting::distinct()->orderBy('NAMACLUB')->pluck('NAMACLUB'))
        ));
    }
}
