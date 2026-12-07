<?php

namespace App\Http\Middleware;

use App\Support\LombaAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureLombaOpen
{
    // Jika fitur lomba dinonaktifkan (config/lomba.php → enabled=false),
    // semua URL /lomba/* dialihkan ke halaman utama — kecuali untuk admin
    // dan browser yang sudah membuka link khusus (/lomba/akses/{token}).
    public function handle(Request $request, Closure $next): Response
    {
        if (LombaAccess::allowed()) {
            return $next($request);
        }

        return redirect()->route('home')->with('lomba_coming_soon', true);
    }
}
