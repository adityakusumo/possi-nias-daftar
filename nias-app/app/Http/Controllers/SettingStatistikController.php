<?php

namespace App\Http\Controllers;

use App\Models\HasilEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Pengaturan (khusus admin) untuk halaman Statistik Atlet:
 * upload file .mdb hasil lomba, ganti nama event, dan hapus event.
 *
 * Kenapa file di-gzip di browser?
 *   File .mdb berukuran 30–100 MB, sedangkan batas upload server 25 MB.
 *   File .mdb isinya banyak ruang kosong sehingga setelah di-gzip tinggal
 *   ±5 MB. Browser mengompres otomatis (CompressionStream) sebelum upload,
 *   lalu di sini file dibuka lagi menjadi .mdb asli. Jadi batas server
 *   tidak perlu dinaikkan.
 *
 * Proses import-nya memakai perintah yang sama dengan di terminal:
 *   php artisan hasil:import <file.mdb>   (lihat ImportHasilLomba)
 */
class SettingStatistikController extends Controller
{
    // Batas ukuran .mdb setelah dibuka dari gzip (pengaman dari file "bom gzip")
    private const MAKS_MDB_BYTE = 400 * 1024 * 1024;

    public function index()
    {
        // Daftar event yang sudah diimport, terbaru dulu
        $events = HasilEvent::orderByDesc('tglmulai')->orderByDesc('id')->get();

        return view('settings_statistik', compact('events'));
    }

    /**
     * Terima file (gzip dari browser, atau .mdb biasa bila < 25 MB),
     * simpan sementara, jalankan import, lalu hapus file sementaranya.
     * Hasil berupa JSON berisi laporan import untuk ditampilkan di halaman.
     */
    public function upload(Request $request)
    {
        $request->validate([
            'file'      => 'required|file|max:25600', // KB = 25 MB (batas server)
            'nama_asli' => 'required|string|max:200',
            'gzip'      => 'nullable|boolean',
            'dry_run'   => 'nullable|boolean',
        ]);

        $namaAsli = basename($request->nama_asli);
        if (!preg_match('/\.(mdb|accdb)$/i', $namaAsli)) {
            return response()->json(['ok' => false, 'output' => 'File harus berekstensi .mdb'], 422);
        }

        // Folder sementara di storage (bukan folder publik)
        $folder = storage_path('app/private/hasil_lomba');
        if (!is_dir($folder)) {
            mkdir($folder, 0775, true);
        }
        $path = $folder . '/' . \App\Support\Wib::now()->format('Ymd_His') . '_' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $namaAsli);

        try {
            // 1) Simpan sebagai .mdb asli (buka gzip bila dikompres di browser)
            $asal = $request->file('file')->getRealPath();
            if ($request->boolean('gzip')) {
                $this->bukaGzip($asal, $path);
            } else {
                copy($asal, $path);
            }

            // 2) Pastikan benar-benar file database Access (cek tanda di awal file)
            $kepala = file_get_contents($path, false, null, 0, 20);
            if (!str_contains($kepala, 'Standard Jet DB') && !str_contains($kepala, 'Standard ACE DB')) {
                return response()->json(['ok' => false, 'output' => 'File bukan database Access (.mdb) yang valid.'], 422);
            }

            // 3) Jalankan import (dry-run = hanya cek, tidak menyimpan)
            set_time_limit(300);
            $kode = Artisan::call('hasil:import', [
                'mdb'         => $path,
                '--dry-run'   => $request->boolean('dry_run'),
                '--nama-file' => $namaAsli,
            ]);
            $laporan = Artisan::output();

            Log::info('Statistik Atlet: upload hasil lomba', [
                'admin_id' => Auth::id(),
                'file'     => $namaAsli,
                'dry_run'  => $request->boolean('dry_run'),
                'ok'       => $kode === 0,
            ]);

            return response()->json(['ok' => $kode === 0, 'output' => $laporan]);
        } catch (\Throwable $e) {
            Log::error('Statistik Atlet: upload gagal', ['file' => $namaAsli, 'error' => $e->getMessage()]);
            return response()->json(['ok' => false, 'output' => 'Gagal memproses file: ' . $e->getMessage()], 500);
        } finally {
            // File .mdb tidak disimpan permanen — data sudah masuk ke database
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /** Ganti nama event yang tampil di halaman Statistik Atlet. */
    public function rename(Request $request, HasilEvent $event)
    {
        $data = $request->validate(['namaevent' => 'required|string|max:150']);
        $event->update(['namaevent' => trim($data['namaevent'])]);

        return redirect()->route('settings.statistik')->with('success', 'Nama event berhasil diubah.');
    }

    /** Hapus event beserta seluruh hasil lombanya (hasil_atlet ikut terhapus / cascade). */
    public function destroy(HasilEvent $event)
    {
        $nama = $event->namaevent;
        $event->delete();
        Log::info('Statistik Atlet: event dihapus', ['admin_id' => Auth::id(), 'event' => $nama]);

        return redirect()->route('settings.statistik')->with('success', "Event \"{$nama}\" dan semua hasilnya dihapus.");
    }

    /**
     * Buka file gzip ke $tujuan sedikit demi sedikit (hemat memori),
     * berhenti dengan error bila hasilnya melebihi MAKS_MDB_BYTE.
     */
    private function bukaGzip(string $asal, string $tujuan): void
    {
        $in  = gzopen($asal, 'rb');
        $out = fopen($tujuan, 'wb');
        if (!$in || !$out) {
            throw new \RuntimeException('File kompresi tidak bisa dibuka.');
        }

        $total = 0;
        while (!gzeof($in)) {
            $potongan = gzread($in, 1024 * 1024);
            if ($potongan === false) {
                throw new \RuntimeException('File kompresi rusak.');
            }
            $total += strlen($potongan);
            if ($total > self::MAKS_MDB_BYTE) {
                throw new \RuntimeException('File terlalu besar (maks. 400 MB setelah dibuka).');
            }
            fwrite($out, $potongan);
        }
        gzclose($in);
        fclose($out);
    }
}
