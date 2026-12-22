<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel untuk fitur "Statistik Atlet".
 *
 * hasil_event  = satu baris per event/kejuaraan yang sudah diimport
 *                (mis. KDEVENT "GubCup2026"). Tiap event tampil sebagai
 *                tombol pilihan di halaman Statistik Atlet.
 * hasil_atlet  = satu baris per hasil lomba perorangan (1 atlet x 1 gaya)
 *                yang diambil dari file .mdb aplikasi lomba (tabel HasilLombaKU).
 *
 * Hasil lomba DITEMPELKAN ke atlet lewat kolom `nonias` (= NIAS.NONIAS),
 * bukan ke club. Club atlet selalu dibaca dari tabel NIAS saat halaman
 * dibuka, jadi ketika atlet mutasi dari club A ke club B, otomatis hanya
 * official club B yang bisa melihat hasilnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hasil_event', function (Blueprint $table) {
            $table->id();
            $table->string('kdevent', 30)->unique();        // kode event dari MstEvent, mis. GubCup2026
            $table->string('namaevent', 150)->nullable();    // nama lengkap event
            $table->date('tglmulai')->nullable();
            $table->date('tglakhir')->nullable();
            $table->string('lokasi', 150)->nullable();
            $table->string('sumber_file', 255)->nullable();  // nama file .mdb asal data
            $table->string('sumber_tabel', 50)->nullable();  // tabel .mdb asal data (mis. HasilLombaKU)
            $table->unsignedInteger('jumlah_hasil')->default(0);   // total baris hasil perorangan
            $table->unsignedInteger('jumlah_cocok')->default(0);   // baris yang cocok dengan atlet NIAS
            $table->timestamps();
        });

        Schema::create('hasil_atlet', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hasil_event_id')->constrained('hasil_event')->cascadeOnDelete();

            // Kunci penghubung ke atlet. NULL = tidak cocok dengan atlet NIAS mana pun
            // (mis. atlet luar Jatim tanpa NIAS) — disimpan hanya untuk statistik import.
            $table->string('nonias', 30)->nullable()->index();

            // Identitas atlet sesuai yang tertulis di file lomba (untuk jejak/audit)
            $table->string('nama_atlet', 100);
            $table->string('gender', 2)->nullable();       // Pa = putra, Pi = putri
            $table->date('tgllahir')->nullable();
            $table->string('asal', 100)->nullable();       // club/kontingen SAAT lomba (bukan club sekarang)

            // Data hasil lomba
            $table->string('noacara', 5)->nullable();      // nomor acara
            $table->string('gaya', 60);                    // gaya/nomor lomba, mis. "50 m Bifin"
            $table->unsignedSmallInteger('urut_gaya')->default(99); // urutan kolom gaya (MstGaya.NoUrut)
            $table->string('ku', 30)->nullable();          // kelompok umur
            $table->string('daftar', 10)->nullable();      // waktu pendaftaran (entry time)
            $table->string('hasil', 10)->nullable();       // waktu hasil lomba, mis. 00:23.50
            $table->unsignedSmallInteger('peringkat')->nullable(); // urutan juara
            $table->string('keterangan', 30)->nullable();  // DQ / No Dive / dll.

            $table->timestamps();
            $table->index(['hasil_event_id', 'nonias']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hasil_atlet');
        Schema::dropIfExists('hasil_event');
    }
};
