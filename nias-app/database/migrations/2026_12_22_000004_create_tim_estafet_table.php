<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anggota tim estafet (halaman Daftar Lomba > Anggota Estafet).
 * Satu baris = satu tim pada satu nomor estafet (mis. TIM A, 4 x 50 m Estafet Surface):
 * 4 perenang inti (1–4) + 2 cadangan (5–6). Tim & waktunya tetap di tabel A3
 * (NOMOR = 'Estafet', NAMAATLET = nama tim); tabel ini hanya menyimpan siapa anggotanya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('TimEstafet', function (Blueprint $table) {
            $table->id();
            $table->string('ASAL', 100);
            $table->string('NAMACLUB', 100)->nullable();
            $table->string('NAMATIM', 50);              // = A3.NAMAATLET untuk NOMOR 'Estafet'
            $table->string('PREFIX', 10);               // ESTMON / ESTSUB / ESTMONM / ESTSUBM
            $table->unsignedSmallInteger('JARAK');      // jarak total, mis. 200 = 4 x 50 m
            $table->string('GAYA', 60);                 // mis. "4 x 50 m Estafet Surface"
            for ($i = 1; $i <= 6; $i++) {
                $table->unsignedInteger("IDATLET{$i}")->nullable();   // Atlet.IDATLET
                $table->string("NAMAATLET{$i}", 50)->nullable();
            }
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['ASAL', 'NAMATIM', 'PREFIX', 'JARAK'], 'timestafet_unik');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('TimEstafet');
    }
};
