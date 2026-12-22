<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Anggota tim estafet: 4 inti (1–4) + 2 cadangan (5–6). Lihat App\Support\EstafetAnggota. */
class TimEstafet extends Model
{
    protected $table = 'TimEstafet';

    protected $guarded = ['id'];

    /** Daftar ID atlet [1 => id, ..., 6 => id] (null = kosong). */
    public function idAnggota(): array
    {
        $ids = [];
        for ($i = 1; $i <= 6; $i++) {
            $ids[$i] = $this->{"IDATLET{$i}"} ? (int) $this->{"IDATLET{$i}"} : null;
        }

        return $ids;
    }
}
