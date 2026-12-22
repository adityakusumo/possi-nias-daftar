# Statistik Atlet — Import Hasil Lomba dari file .mdb

Halaman **Statistik Atlet** (`/nias/statistik`, tombol di halaman NIAS) menampilkan
waktu hasil lomba tiap atlet NIAS per event, plus halaman detail + grafik per atlet
(`/nias/statistik/atlet/{nonias}`). Datanya diimport dari file `.mdb` aplikasi lomba (VB6).

## Aturan

- **Sumber data**: tabel hasil di `.mdb` — otomatis dipilih (`HasilLombaKU`, lalu
  `HasilLomba`, `HasilLombaOpen`: yang paling banyak berisi waktu untuk event di `MstEvent`).
  Bisa dipaksa dengan `--table=NamaTabel`.
- **Hanya nomor perorangan**. Estafet tidak ditempelkan ke atlet.
- **Pencocokan atlet**: No NIAS + nama + gender + tanggal lahir harus **sama** dengan
  tabel `NIAS`. Tanggal lahir dengan tanggal & bulan tertukar (salah ketik dd/mm,
  banyak terjadi di file 2025) tetap diterima. Nama dibandingkan tanpa peduli huruf besar/kecil, tanda baca, spasi.
  Yang tidak cocok tetap disimpan (nonias = NULL) tapi tidak tampil, dan dicetak sebagai
  `tidak cocok: ...` saat import supaya bisa diperbaiki di DBNIAS/file lomba.
- **Akses**: admin melihat semua; user lain hanya atlet yang **saat ini** terdaftar di
  club-nya (kolom `NIAS.NAMACLUB`). Mutasi club otomatis berlaku setelah DBNIAS disinkron
  (`sync_nias_mdb.py`) — tidak perlu import ulang.

## Cara import event baru — lewat website (disarankan)

Login sebagai admin → **Pengaturan → tab Statistik Atlet** (`/settings/statistik`):
pilih file `.mdb` → **1. Cek File Dulu** (laporan saja) → **2. Import ke Statistik**.
Di halaman itu juga bisa mengganti nama event yang tampil, atau menghapus event.
Panduan lengkap untuk admin tertulis di halaman tersebut.

File .mdb (30–100 MB) dikompres gzip otomatis di browser (±5 MB) sebelum diupload,
karena batas upload server 25 MB. File sementara dihapus setelah diproses.

## Cara import event baru — lewat terminal (di server)

```bash
# 1) Upload file .mdb dari laptop (PowerShell)
scp "D:\Info_Swim\POSSI\Aplikasi\Backup\Diving_NamaEvent.mdb" possi-vps:HasilLomba/

# 2) Di server (shell login = fish, jadi jalankan lewat bash)
ssh possi-vps
bash
cd /var/www/possi-nias-daftar/nias-app
php artisan hasil:import ~/HasilLomba/Diving_NamaEvent.mdb --dry-run   # cek dulu
php artisan hasil:import ~/HasilLomba/Diving_NamaEvent.mdb             # simpan
```

Import ulang file/event yang sama aman: hasil lama event itu diganti.
Satu event dikenali dari **KDEVENT + tanggal mulai** (KDEVENT saja tidak unik antar tahun:
Kejurda 2025 dan 2026 sama-sama "Kejurda Selam 1").
Opsi lain: `--kdevent=KODE` bila MstEvent berisi lebih dari satu event.

## Catatan instalasi

User database aplikasi (`itpossi`) sengaja hanya punya SELECT/INSERT/UPDATE/DELETE,
jadi tabel `hasil_event` / `hasil_atlet` dibuat sekali oleh root:

```bash
php artisan migrate --pretend --path=database/migrations/2026_12_22_000001_create_hasil_lomba_tables.php
# jalankan SQL hasilnya via: sudo mariadb dbnias
# lalu catat migrasinya:
#   INSERT INTO migrations (migration,batch) SELECT '2026_12_22_000001_create_hasil_lomba_tables', MAX(batch)+1 FROM migrations;
```
