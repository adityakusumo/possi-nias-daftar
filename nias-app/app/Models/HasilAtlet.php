<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu hasil lomba perorangan: 1 atlet x 1 gaya pada 1 event.
 * Ditempelkan ke atlet lewat `nonias` (= NIAS.NONIAS), bukan ke club,
 * supaya hasil ikut pindah ketika atlet mutasi club.
 */
class HasilAtlet extends Model
{
    protected $table = 'hasil_atlet';

    protected $fillable = [
        'hasil_event_id', 'nonias', 'nama_atlet', 'gender', 'tgllahir', 'asal',
        'noacara', 'gaya', 'urut_gaya', 'ku', 'daftar', 'hasil', 'peringkat', 'keterangan',
    ];

    protected $casts = [
        'tgllahir' => 'date',
    ];

    public function event()
    {
        return $this->belongsTo(HasilEvent::class, 'hasil_event_id');
    }

    /**
     * Teks yang ditampilkan di sel tabel: waktu hasil, atau keterangan
     * (DQ / No Dive) kalau atlet tidak punya waktu sah.
     */
    public function tampilan(): string
    {
        if ($this->keterangan) {
            return $this->keterangan;
        }
        return $this->hasil ?: '-';
    }
}
