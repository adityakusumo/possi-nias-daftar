@extends('layouts.app')
@section('title', 'Backup Database — Pengaturan Admin')

@php
    use App\Support\Wib;
    use App\Support\BackupSetting;
    // Cron dianggap hidup kalau terakhir jalan < 5 menit lalu
    $cronHidup = $s['cron_terakhir'] && \Carbon\Carbon::parse($s['cron_terakhir'])->gt(now()->subMinutes(5));
    $statusOk  = $s['status'] === 'OK';
@endphp

@section('content')
<div class="card page-card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold"><i class="bi bi-gear-fill me-2"></i>Pengaturan Sistem</h5>
        <a href="{{ route('welcome') }}" class="btn btn-light btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Kembali ke Portal
        </a>
    </div>

    <div class="card-body p-0">
        {{-- Tab yang sama dengan halaman Pengaturan; tab ini aktif --}}
        <ul class="nav nav-tabs px-3 pt-3 bg-light">
            <li class="nav-item"><a class="nav-link" href="{{ route('settings', ['tab' => 'nias']) }}"><i class="bi bi-person-vcard me-2"></i>Setting NIAS</a></li>
            <li class="nav-item"><a class="nav-link" href="{{ route('settings', ['tab' => 'lomba']) }}"><i class="bi bi-trophy me-2"></i>Setting Lomba (User)</a></li>
            <li class="nav-item"><a class="nav-link" href="{{ route('settings', ['tab' => 'akun']) }}"><i class="bi bi-people me-2"></i>Manajemen Akun</a></li>
            <li class="nav-item"><a class="nav-link" href="{{ route('settings.statistik') }}"><i class="bi bi-bar-chart-line me-2"></i>Statistik Atlet</a></li>
            <li class="nav-item"><a class="nav-link active fw-bold border-bottom-0" href="{{ route('settings.backup') }}"><i class="bi bi-database-check me-2"></i>Backup Database</a></li>
        </ul>

        <div class="p-4">
            <div class="row g-4">
                {{-- ── Kiri: pengaturan ─────────────────────────────────────── --}}
                <div class="col-lg-6">
                    <div class="card shadow-sm">
                        <div class="card-header bg-light fw-bold"><i class="bi bi-sliders me-2"></i>Pengaturan Backup Otomatis</div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('settings.backup.save') }}">
                                @csrf
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" role="switch" id="aktif" name="aktif" value="1"
                                           {{ old('aktif', $s['aktif'] ? '1' : null) ? 'checked' : '' }}>
                                    <label class="form-check-label fw-semibold" for="aktif">Backup otomatis aktif</label>
                                </div>

                                <div class="mb-3">
                                    <label for="folder" class="form-label fw-semibold">Folder tujuan di server</label>
                                    <input type="text" class="form-control font-monospace @error('folder') is-invalid @enderror"
                                           id="folder" name="folder" value="{{ old('folder', $s['folder']) }}" required>
                                    @error('folder')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    <div class="form-text">
                                        Path lengkap di server. Default <code>{{ BackupSetting::FOLDER_DEFAULT }}</code>
                                        (di dalam folder Syncthing, jadi ikut tersalin ke laptop). Folder dibuat otomatis
                                        kalau belum ada. Tidak boleh di dalam <code>/var/www</code>.
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Backup setiap</label>
                                    <div class="input-group" style="max-width:320px">
                                        <input type="number" class="form-control @error('interval') is-invalid @enderror" name="interval"
                                               min="1" max="999" value="{{ old('interval', $s['interval']) }}" required>
                                        <select class="form-select" name="satuan">
                                            @foreach(BackupSetting::SATUAN as $k => $label)
                                                <option value="{{ $k }}" {{ old('satuan', $s['satuan']) === $k ? 'selected' : '' }}>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    @error('interval')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                                    <div class="form-text">Paling sering tiap {{ BackupSetting::MIN_MENIT }} menit. Contoh: 6 Jam, atau 1 Hari.</div>
                                </div>

                                <div class="mb-4">
                                    <label class="form-label fw-semibold">Simpan backup selama</label>
                                    <div class="input-group" style="max-width:220px">
                                        <input type="number" class="form-control @error('simpan_hari') is-invalid @enderror" name="simpan_hari"
                                               min="1" max="3650" value="{{ old('simpan_hari', $s['simpan_hari']) }}" required>
                                        <span class="input-group-text">hari</span>
                                    </div>
                                    @error('simpan_hari')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                                    <div class="form-text">File yang lebih lama dihapus otomatis, tetapi {{ BackupSetting::MIN_FILE_DISIMPAN }} file terbaru selalu disimpan.</div>
                                </div>

                                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan Pengaturan</button>
                            </form>
                        </div>
                    </div>
                </div>

                {{-- ── Kanan: status ───────────────────────────────────────── --}}
                <div class="col-lg-6">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-light fw-bold d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-activity me-2"></i>Status (WIB)</span>
                            <form method="POST" action="{{ route('settings.backup.now') }}" class="m-0">
                                @csrf
                                <button type="submit" class="btn btn-success btn-sm" {{ $s['minta'] ? 'disabled' : '' }}>
                                    <i class="bi bi-play-circle me-1"></i>{{ $s['minta'] ? 'Menunggu diproses…' : 'Backup Sekarang' }}
                                </button>
                            </form>
                        </div>
                        <div class="card-body">
                            <table class="table table-sm mb-0">
                                <tr><th class="text-muted fw-normal" style="width:42%">Penjadwal (cron) server</th>
                                    <td>@if($cronHidup)<span class="badge bg-success">Berjalan</span>
                                        @else<span class="badge bg-danger">Tidak berjalan</span>
                                            <div class="small text-danger mt-1">Cron belum dipasang / berhenti. Lihat panduan di bawah.</div>@endif</td></tr>
                                <tr><th class="text-muted fw-normal">Backup otomatis</th>
                                    <td>{!! $s['aktif'] ? '<span class="badge bg-success">Aktif</span> setiap ' . e($s['interval'] . ' ' . strtolower(BackupSetting::SATUAN[$s['satuan']] ?? $s['satuan'])) : '<span class="badge bg-secondary">Mati</span>' !!}</td></tr>
                                <tr><th class="text-muted fw-normal">Backup terakhir</th>
                                    <td>{{ Wib::format($s['terakhir']) ?? 'Belum pernah' }}
                                        @if($s['status'])
                                            <br><span class="badge {{ $statusOk ? 'bg-success' : 'bg-danger' }}">{{ $statusOk ? 'Berhasil' : 'Gagal' }}</span>
                                            @unless($statusOk)<div class="small text-danger mt-1">{{ $s['status'] }}</div>@endunless
                                        @endif</td></tr>
                                <tr><th class="text-muted fw-normal">File terakhir</th><td class="small font-monospace">{{ $s['file_terakhir'] ?? '—' }}</td></tr>
                                <tr><th class="text-muted fw-normal">Backup berikutnya</th>
                                    <td>@if($s['minta']) ±1 menit lagi (diminta manual)
                                        @elseif(!$s['aktif']) —
                                        @elseif($berikutnya) {{ Wib::format($berikutnya) }}
                                        @else ±1 menit lagi @endif</td></tr>
                            </table>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-header bg-light fw-bold"><i class="bi bi-files me-2"></i>10 File Backup Terbaru</div>
                        <div class="card-body p-0">
                            <table class="table table-sm table-striped mb-0">
                                <thead><tr><th>File</th><th>Ukuran</th><th>Waktu (WIB)</th></tr></thead>
                                <tbody>
                                @forelse($s['daftar'] as $f)
                                    <tr><td class="small font-monospace">{{ $f['nama'] }}</td><td class="small">{{ $f['ukuran'] }}</td><td class="small">{{ Wib::format($f['waktu']) }}</td></tr>
                                @empty
                                    <tr><td colspan="3" class="text-center text-muted py-3">Belum ada file backup.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                {{-- ── Panduan admin ───────────────────────────────────────── --}}
                <div class="col-12">
                    <div class="card shadow-sm">
                        <div class="card-header bg-light fw-bold"><i class="bi bi-journal-text me-2"></i>Panduan Admin</div>
                        <div class="card-body small">
                            <ol class="mb-3">
                                <li>Isi <b>folder tujuan</b>, pilih <b>backup setiap</b> berapa menit / jam / hari, dan <b>lama penyimpanan</b>, lalu nyalakan <b>Backup otomatis aktif</b> dan klik <b>Simpan Pengaturan</b>.</li>
                                <li>Klik <b>Backup Sekarang</b> untuk mencoba. Tunggu ±1 menit lalu muat ulang halaman: status harus <span class="badge bg-success">Berhasil</span> dan file muncul di daftar.</li>
                                <li>File bernama <code>dbnias_TAHUN-BULAN-TANGGAL_JAMMENITDETIK.sql.gz</code> (jam WIB). Kalau folder berada di dalam <code>~/NIAS_DB</code>, Syncthing menyalinnya ke laptop secara otomatis.</li>
                                <li>Kalau status <span class="badge bg-danger">Gagal</span>, baca pesan di bawahnya. Biasanya folder tidak bisa ditulisi: pilih folder di dalam <code>/home/itpossijatim/</code>.</li>
                            </ol>
                            <p class="mb-1 fw-semibold">Mengembalikan (restore) database dari backup — di server, oleh teknisi:</p>
                            <pre class="bg-light border rounded p-2 mb-3">gunzip -c dbnias_2026-12-22_020000.sql.gz | sudo mariadb dbnias</pre>
                            <p class="mb-1 fw-semibold">Kalau penjadwal (cron) "Tidak berjalan" — dipasang sekali oleh teknisi (<code>crontab -e</code> sebagai user server):</p>
                            <pre class="bg-light border rounded p-2 mb-0">* * * * * flock -n /tmp/dbnias_backup.lock php /var/www/possi-nias-daftar/nias-app/artisan db:backup &gt;/dev/null 2&gt;&amp;1</pre>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
