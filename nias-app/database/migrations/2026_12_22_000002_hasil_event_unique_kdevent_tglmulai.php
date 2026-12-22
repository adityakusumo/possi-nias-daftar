<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kode event di file lomba TIDAK unik antar tahun: Kejurda 2025 dan
 * Kejurda 2026 sama-sama memakai KDEVENT "Kejurda Selam 1". Karena itu
 * satu event dikenali dari kombinasi kode event + tanggal mulai.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hasil_event', function (Blueprint $table) {
            $table->dropUnique('hasil_event_kdevent_unique');
            $table->unique(['kdevent', 'tglmulai']);
        });
    }

    public function down(): void
    {
        Schema::table('hasil_event', function (Blueprint $table) {
            $table->dropUnique(['kdevent', 'tglmulai']);
            $table->unique('kdevent');
        });
    }
};
