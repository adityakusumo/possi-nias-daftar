<?php

namespace App\Support;

class LombaAccess
{
    /**
     * Fitur Daftar Lomba bisa diakses bila:
     *  - LOMBA_ENABLED=true (dibuka untuk semua), atau
     *  - user yang login adalah admin (mode uji coba saat fitur masih ditutup).
     */
    public static function allowed(): bool
    {
        return (bool) config('lomba.enabled') || self::adminTesting();
    }

    /** Admin mengakses fitur lomba yang masih ditutup untuk umum. */
    public static function adminTesting(): bool
    {
        return !config('lomba.enabled')
            && auth()->check()
            && auth()->user()->role === 'admin';
    }
}
