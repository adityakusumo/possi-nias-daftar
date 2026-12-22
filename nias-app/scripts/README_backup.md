# Backup otomatis database (dbnias)

Diatur admin di **Pengaturan > Backup Database** (`/settings/backup`):
folder tujuan, backup setiap N menit / jam / hari, dan lama penyimpanan.

## Cara kerja

- Pengaturan disimpan di tabel `app_settings` (`backup_*`).
- Cron user server (`itpossijatim`) menjalankan tiap menit:

      * * * * * flock -n /tmp/dbnias_backup.lock php /var/www/possi-nias-daftar/nias-app/artisan db:backup >/dev/null 2>&1

  `db:backup` sendiri yang memutuskan apakah sudah jatuh tempo.
  `php artisan db:backup --paksa` = backup sekarang juga.
- Tombol "Backup Sekarang" di halaman admin hanya memberi tanda
  (`backup_minta_sekarang`); cron mengerjakannya dalam ±1 menit. Web server
  (www-data) memang tidak punya izin menulis ke folder Syncthing.
- Hasil: `dbnias_YYYY-MM-DD_HHMMSS.sql.gz` (jam WIB), izin 600. Ditulis dulu
  sebagai `*.part`, dicek (`gzip -t` + baris "Dump completed"), baru diganti nama.
  `~/NIAS_DB/.stignore` berisi `*.part` supaya Syncthing tidak menyalin file setengah jadi.
- Pembersihan: file lebih tua dari "simpan selama N hari" dihapus, tetapi
  5 file terbaru selalu disisakan.
- Folder di dalam `/var/www`, `/etc`, `/usr` dsb. ditolak.

## Restore

    gunzip -c dbnias_2026-12-22_020000.sql.gz | sudo mariadb dbnias
