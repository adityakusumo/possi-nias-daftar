<?php

namespace App\Console\Commands;

use App\Models\AppSetting;
use App\Support\BackupSetting;
use App\Support\Wib;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * Backup otomatis database ke file .sql.gz.
 *
 * Dijalankan cron server TIAP MENIT (lihat scripts/README_backup.md):
 *   * * * * * flock -n /tmp/dbnias_backup.lock php /var/www/possi-nias-daftar/nias-app/artisan db:backup
 * Perintah ini sendiri yang memutuskan apakah sudah waktunya backup,
 * berdasarkan pengaturan di halaman admin (folder, tiap berapa menit/jam/hari).
 *
 *   php artisan db:backup           → backup hanya kalau sudah jatuh tempo
 *   php artisan db:backup --paksa   → backup sekarang juga
 */
class BackupDatabase extends Command
{
    protected $signature = 'db:backup {--paksa : Backup sekarang tanpa melihat jadwal}';

    protected $description = 'Backup database ke folder yang diatur di Pengaturan > Backup Database';

    public function handle(): int
    {
        // Tanda bahwa cron masih hidup (ditampilkan di halaman admin)
        AppSetting::set('backup_cron_terakhir', now()->toDateTimeString());

        $s = BackupSetting::semua();
        $paksa = $this->option('paksa') || $s['minta'];

        // ── Sudah waktunya? ──────────────────────────────────────────────
        if (!$paksa) {
            if (!$s['aktif']) {
                return self::SUCCESS;                          // backup otomatis dimatikan
            }
            $berikut = BackupSetting::berikutnya($s);
            if ($berikut && now()->lt($berikut)) {
                return self::SUCCESS;                          // belum jatuh tempo
            }
        }

        // Catat waktu mulai lebih dulu: kalau gagal, tidak dicoba ulang tiap menit
        AppSetting::set('backup_terakhir', now()->toDateTimeString());
        AppSetting::set('backup_minta_sekarang', '0');

        try {
            $file = $this->buatBackup($s['folder']);
            $hapus = $this->bersihkan($s['folder'], max(1, $s['simpan_hari']));
            $ukuran = $this->ukuran(filesize($file));
            AppSetting::set('backup_status', 'OK');
            AppSetting::set('backup_file_terakhir', basename($file) . " ({$ukuran})");
            $this->info("Backup OK: {$file} ({$ukuran})" . ($hapus ? ", {$hapus} file lama dihapus" : ''));
        } catch (\Throwable $e) {
            AppSetting::set('backup_status', 'GAGAL: ' . mb_substr($e->getMessage(), 0, 500));
            $this->error('Backup GAGAL: ' . $e->getMessage());
            report($e);
        }

        AppSetting::set('backup_daftar', json_encode($this->daftarFile($s['folder'])));

        return self::SUCCESS;
    }

    /** Dump database → gzip → file .part → cek → ganti nama jadi .sql.gz */
    private function buatBackup(string $folder): string
    {
        if ($salah = BackupSetting::cekFolder($folder)) {
            throw new \RuntimeException($salah);
        }
        if (!is_dir($folder) && !@mkdir($folder, 0700, true)) {
            throw new \RuntimeException("Folder {$folder} tidak bisa dibuat (cek izin akses).");
        }
        // Syncthing kadang menyalin izin "read-only" dari laptop ke folder ini.
        // Folder milik user server sendiri, jadi izin tulisnya dipulihkan dulu.
        if (!is_writable($folder)) {
            @chmod($folder, 0700);
            clearstatcache(true, $folder);
        }
        if (!is_writable($folder)) {
            throw new \RuntimeException("Folder {$folder} tidak bisa ditulisi (cek izin akses).");
        }

        $db = config('database.connections.' . config('database.default'));
        $nama = 'dbnias_' . Wib::now()->format('Y-m-d_His') . '.sql.gz';   // nama file pakai jam WIB
        $tujuan = rtrim($folder, '/') . '/' . $nama;
        $part = $tujuan . '.part';   // Syncthing sebaiknya mengabaikan *.part

        // Password ditaruh di file sementara (izin 600), bukan di command line,
        // supaya tidak terlihat oleh user lain lewat daftar proses.
        $cnf = tempnam(sys_get_temp_dir(), 'dbbk');
        chmod($cnf, 0600);
        file_put_contents($cnf, "[client]\nuser=\"{$db['username']}\"\npassword=\"" . addcslashes((string) $db['password'], '"\\') . "\"\n"
            . "host=\"{$db['host']}\"\nport=\"{$db['port']}\"\n");

        try {
            $cmd = 'set -o pipefail; mariadb-dump --defaults-extra-file=' . escapeshellarg($cnf)
                . ' --single-transaction --quick --routines --no-tablespaces --default-character-set=utf8mb4 '
                . escapeshellarg($db['database']) . ' | gzip -6 > ' . escapeshellarg($part);
            // bash (bukan sh) supaya pipefail jalan: gagal dump = gagal backup
            $p = new Process(['/bin/bash', '-c', $cmd], null, null, null, 1800);
            $p->setEnv(['PATH' => '/usr/local/bin:/usr/bin:/bin']);
            $p->run();
            if (!$p->isSuccessful()) {
                throw new \RuntimeException('mariadb-dump gagal: ' . trim($p->getErrorOutput()));
            }

            // Cek hasil: gzip utuh, dan dump selesai sampai akhir
            $cek = Process::fromShellCommandline('gzip -t ' . escapeshellarg($part) . ' && zcat ' . escapeshellarg($part) . ' | tail -n 1');
            $cek->run();
            if (!$cek->isSuccessful() || !str_contains($cek->getOutput(), 'Dump completed')) {
                throw new \RuntimeException('File backup tidak lengkap / rusak.');
            }

            rename($part, $tujuan);
            chmod($tujuan, 0600);   // isi database bersifat rahasia
        } finally {
            @unlink($cnf);
            @unlink($part);
        }

        return $tujuan;
    }

    /** Hapus backup lebih lama dari N hari, tapi selalu sisakan 5 file terbaru. */
    private function bersihkan(string $folder, int $hari): int
    {
        $files = glob(rtrim($folder, '/') . '/dbnias_*.sql.gz') ?: [];
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));   // terbaru dulu
        $batas = time() - $hari * 86400;
        $hapus = 0;
        foreach (array_slice($files, BackupSetting::MIN_FILE_DISIMPAN) as $f) {
            if (filemtime($f) < $batas && @unlink($f)) {
                $hapus++;
            }
        }

        return $hapus;
    }

    /** 10 file backup terbaru, untuk ditampilkan di halaman admin. */
    private function daftarFile(string $folder): array
    {
        $files = glob(rtrim($folder, '/') . '/dbnias_*.sql.gz') ?: [];
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));

        return array_map(fn ($f) => [
            'nama'   => basename($f),
            'ukuran' => $this->ukuran(filesize($f)),
            'waktu'  => date('Y-m-d H:i:s', filemtime($f)),   // UTC (app timezone)
        ], array_slice($files, 0, 10));
    }

    private function ukuran(int $byte): string
    {
        return $byte >= 1048576 ? number_format($byte / 1048576, 1) . ' MB' : number_format($byte / 1024, 0) . ' KB';
    }
}
