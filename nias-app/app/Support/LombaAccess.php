<?php

namespace App\Support;

class LombaAccess
{
    /** Nama cookie (terenkripsi) yang menandai browser sudah membuka link khusus lomba. */
    public const COOKIE = 'lomba_akses';

    /** Masa berlaku akses dari link khusus (menit) — 30 hari. */
    public const COOKIE_MINUTES = 60 * 24 * 30;

    /**
     * Fitur Daftar Lomba bisa diakses bila:
     *  - LOMBA_ENABLED=true (dibuka untuk semua), atau
     *  - user yang login adalah admin (mode uji coba), atau
     *  - browser ini pernah membuka link khusus /lomba/akses/{token}
     *    (LOMBA_ACCESS_TOKEN di .env), atau sudah login sebagai akun lomba.
     */
    public static function allowed(): bool
    {
        return (bool) config('lomba.enabled') || self::isAdmin() || self::hasLinkAccess();
    }

    /**
     * Kartu "Pendaftaran Lomba" di halaman welcome hanya aktif bila fitur dibuka
     * untuk umum atau untuk admin. Pemegang link khusus tidak melihatnya di
     * welcome — mereka masuk lewat link tersebut.
     */
    public static function showOnWelcome(): bool
    {
        return (bool) config('lomba.enabled') || self::isAdmin();
    }

    /** Admin mengakses fitur lomba yang masih ditutup untuk umum. */
    public static function adminTesting(): bool
    {
        return !config('lomba.enabled') && self::isAdmin();
    }

    /** Token link khusus valid? (pembanding waktu-konstan) */
    public static function tokenMatches(?string $token): bool
    {
        $expected = (string) config('lomba.access_token');
        return $expected !== '' && is_string($token) && hash_equals($expected, $token);
    }

    public static function hasLinkAccess(): bool
    {
        if ((string) config('lomba.access_token') === '') {
            return false;
        }
        // Akun lomba yang sudah login pasti masuk lewat link khusus.
        if (session()->has('lomba_user_id')) {
            return true;
        }
        return self::tokenMatches(session('lomba_akses'))
            || self::tokenMatches(request()->cookie(self::COOKIE));
    }

    private static function isAdmin(): bool
    {
        return auth()->check() && auth()->user()->role === 'admin';
    }
}
