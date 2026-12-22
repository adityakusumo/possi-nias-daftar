<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Support\BackupSetting;
use Illuminate\Http\Request;

/**
 * Pengaturan (khusus admin): backup otomatis database.
 *
 * Halaman ini hanya MENYIMPAN pengaturan. Backup-nya dikerjakan oleh
 * `php artisan db:backup` yang dijalankan cron server tiap menit sebagai user
 * server (bukan user web), karena hanya user itu yang boleh menulis ke folder
 * Syncthing. Tombol "Backup Sekarang" cukup memberi tanda; cron mengerjakannya
 * dalam ±1 menit.
 */
class SettingBackupController extends Controller
{
    public function index()
    {
        $s = BackupSetting::semua();
        $berikutnya = BackupSetting::berikutnya($s);

        return view('settings_backup', compact('s', 'berikutnya'));
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'aktif'       => 'nullable|in:1',
            'folder'      => 'required|string|max:200',
            'interval'    => 'required|integer|min:1|max:999',
            'satuan'      => 'required|in:' . implode(',', array_keys(BackupSetting::SATUAN)),
            'simpan_hari' => 'required|integer|min:1|max:3650',
        ], [], [
            'interval' => 'tiap berapa', 'satuan' => 'satuan waktu', 'simpan_hari' => 'lama penyimpanan',
        ]);

        $folder = rtrim(trim($data['folder']), '/');
        if ($salah = BackupSetting::cekFolder($folder)) {
            return back()->withErrors(['folder' => $salah])->withInput();
        }
        if (BackupSetting::intervalMenit((int) $data['interval'], $data['satuan']) < BackupSetting::MIN_MENIT) {
            return back()->withErrors(['interval' => 'Backup paling sering tiap ' . BackupSetting::MIN_MENIT . ' menit.'])->withInput();
        }

        AppSetting::set('backup_aktif', !empty($data['aktif']) ? '1' : '0');
        AppSetting::set('backup_folder', $folder);
        AppSetting::set('backup_interval', (string) (int) $data['interval']);
        AppSetting::set('backup_satuan', $data['satuan']);
        AppSetting::set('backup_simpan_hari', (string) (int) $data['simpan_hari']);

        return redirect()->route('settings.backup')->with('success', 'Pengaturan backup disimpan.');
    }

    /** Minta backup secepatnya (dikerjakan cron dalam ±1 menit). */
    public function runNow()
    {
        AppSetting::set('backup_minta_sekarang', '1');

        return redirect()->route('settings.backup')
            ->with('success', 'Backup dijadwalkan. Muat ulang halaman ini sekitar 1 menit lagi untuk melihat hasilnya.');
    }
}
