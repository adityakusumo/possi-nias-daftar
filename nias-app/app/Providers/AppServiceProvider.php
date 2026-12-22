<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Catat "login terakhir" setiap kali akun NIAS berhasil login:
        // form login, otomatis login setelah daftar, maupun "ingat saya" (cookie).
        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                User::catatLogin($event->user->id);
            }
        });
    }
}
