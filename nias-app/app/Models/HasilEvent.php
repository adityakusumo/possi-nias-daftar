<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Event/kejuaraan yang hasil lombanya sudah diimport (mis. GubCup2026).
 * Diisi oleh perintah: php artisan hasil:import <file.mdb>
 */
class HasilEvent extends Model
{
    protected $table = 'hasil_event';

    protected $fillable = [
        'kdevent', 'namaevent', 'tglmulai', 'tglakhir', 'lokasi',
        'sumber_file', 'sumber_tabel', 'jumlah_hasil', 'jumlah_cocok',
    ];

    protected $casts = [
        'tglmulai' => 'date',
        'tglakhir' => 'date',
    ];

    // Semua baris hasil lomba milik event ini
    public function hasil()
    {
        return $this->hasMany(HasilAtlet::class, 'hasil_event_id');
    }
}
