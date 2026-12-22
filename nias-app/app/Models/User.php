<?php

namespace App\Models;

use Illuminate\Auth\Passwords\CanResetPassword; 
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable, CanResetPassword;

    protected $fillable = [
        'nama',
        'gender',
        'namaclub',
        'role',
        'email',
        'password',
        'bukti_transfer_path',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at'     => 'datetime',
        'password'          => 'hashed',
    ];

    public function nias()
    {
        return $this->hasMany(Nias::class, 'user_id');
    }

    /**
     * Catat waktu login terakhir akun ini (disimpan UTC, ditampilkan WIB).
     * Pakai query langsung (bukan $user->save()) supaya kolom updated_at
     * ("Diperbarui" di Manajemen Akun) tidak ikut berubah hanya karena login.
     */
    public static function catatLogin(int $id): void
    {
        \Illuminate\Support\Facades\DB::table('users')->where('id', $id)->update(['last_login_at' => now()]);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isRegular(): bool
    {
        return $this->role === 'regular';
    }
}
