@extends('layouts.app')
@section('title', 'Statistik Atlet — Pengaturan Admin')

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
            <li class="nav-item"><a class="nav-link active fw-bold border-bottom-0" href="{{ route('settings.statistik') }}"><i class="bi bi-bar-chart-line me-2"></i>Statistik Atlet</a></li>
            <li class="nav-item"><a class="nav-link" href="{{ route('settings.backup') }}"><i class="bi bi-database-check me-2"></i>Backup Database</a></li>
        </ul>

        <div class="p-4">
            <div class="row g-4">
                {{-- ── Kiri: form upload ─────────────────────────────────── --}}
                <div class="col-lg-7">
                    <div class="card shadow-sm">
                        <div class="card-header bg-light fw-bold"><i class="bi bi-cloud-upload me-2"></i>Upload Hasil Lomba (.mdb)</div>
                        <div class="card-body">
                            <form id="formUpload">
                                <div class="mb-3">
                                    <label for="fileMdb" class="form-label">File database lomba</label>
                                    <input type="file" class="form-control" id="fileMdb" accept=".mdb,.accdb" required>
                                    <div class="form-text">Contoh: <code>Diving_Kejurda_2026.mdb</code>. File akan dikompres otomatis sebelum dikirim.</div>
                                </div>
                                <div class="d-flex gap-2 flex-wrap">
                                    {{-- Cek = dry-run: hanya laporan, tidak menyimpan --}}
                                    <button type="button" class="btn btn-outline-primary" data-dry="1">
                                        <i class="bi bi-search me-1"></i>1. Cek File Dulu
                                    </button>
                                    <button type="button" class="btn btn-success" data-dry="0">
                                        <i class="bi bi-database-add me-1"></i>2. Import ke Statistik
                                    </button>
                                </div>
                            </form>

                            {{-- Status proses + laporan dari perintah import --}}
                            <div id="statusUpload" class="mt-3 small"></div>
                            <pre id="laporan" class="bg-dark text-light p-3 rounded small mt-2 mb-0" style="display:none; max-height: 360px; overflow:auto; white-space: pre-wrap;"></pre>
                        </div>
                    </div>
                </div>

                {{-- ── Kanan: panduan admin ─────────────────────────────── --}}
                <div class="col-lg-5">
                    <div class="card shadow-sm border-info">
                        <div class="card-header bg-info-subtle fw-bold"><i class="bi bi-book me-2"></i>Panduan Admin</div>
                        <div class="card-body small">
                            <ol class="ps-3 mb-3">
                                <li class="mb-2">Setelah lomba selesai dan semua hasil sudah diinput di aplikasi lomba (desktop),
                                    ambil file database lomba, mis. dari folder <code>D:\Info_Swim\POSSI\Aplikasi\Backup</code>.</li>
                                <li class="mb-2">Klik <strong>Choose File / Pilih File</strong> lalu pilih file <code>.mdb</code> event tersebut.</li>
                                <li class="mb-2">Klik <strong>1. Cek File Dulu</strong>. Tidak ada data yang disimpan; sistem hanya menampilkan laporan:
                                    <ul class="mt-1">
                                        <li><em>Cocok atlet NIAS</em>: hasil yang akan tampil di Statistik Atlet.</li>
                                        <li><em>Tanpa No NIAS</em>: atlet tanpa NIAS (mis. dari luar Jatim), tidak ditampilkan.</li>
                                        <li><em>Data beda</em>: No NIAS ada, tetapi nama / gender / tanggal lahir berbeda dengan data NIAS. Daftar namanya muncul di laporan.</li>
                                    </ul>
                                </li>
                                <li class="mb-2">Jika laporan sudah sesuai, klik <strong>2. Import ke Statistik</strong>. Event langsung muncul sebagai tombol di halaman Statistik Atlet.</li>
                                <li class="mb-2">Bila perlu, ubah <strong>nama event</strong> yang tampil di tabel di bawah, lalu klik <i class="bi bi-check-lg"></i>.</li>
                            </ol>

                            <h6 class="fw-bold">Perlu diketahui</h6>
                            <ul class="ps-3 mb-0">
                                <li class="mb-1">Atlet dicocokkan dengan data NIAS memakai <strong>No NIAS + nama + gender + tanggal lahir</strong>.
                                    Tanggal lahir yang tanggal &amp; bulannya tertukar (salah ketik dd/mm) tetap diterima.</li>
                                <li class="mb-1">Ada nama yang tidak cocok karena salah ketik? Perbaiki datanya di aplikasi lomba atau DBNIAS, lalu upload ulang file yang sama.</li>
                                <li class="mb-1"><strong>Upload ulang</strong> event yang sama aman: hasil lama event itu diganti dengan yang baru, tidak dobel.</li>
                                <li class="mb-1">Official club hanya melihat atlet club-nya <strong>saat ini</strong>. Jika atlet mutasi, hasilnya otomatis ikut ke club baru setelah DBNIAS disinkron. Tidak perlu upload ulang.</li>
                                <li class="mb-1">Hanya nomor <strong>perorangan</strong> yang diimport; estafet tidak.</li>
                                <li>Tombol <i class="bi bi-trash"></i> menghapus event beserta semua hasilnya dari Statistik Atlet.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ── Daftar event yang sudah diimport ───────────────────────── --}}
            <div class="card shadow-sm mt-4">
                <div class="card-header bg-light fw-bold d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-list-ul me-2"></i>Event yang Sudah Diimport ({{ $events->count() }})</span>
                    <a href="{{ route('nias.statistik') }}" class="btn btn-sm btn-light"><i class="bi bi-bar-chart-line me-1"></i>Buka Statistik Atlet</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="min-width: 320px">Nama event (tampil ke user)</th>
                                    <th>Tanggal</th>
                                    <th class="text-end">Hasil cocok</th>
                                    <th>File sumber</th>
                                    <th>Terakhir diimport</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                            @forelse($events as $ev)
                                <tr>
                                    <td>
                                        {{-- Ganti nama event --}}
                                        <form method="POST" action="{{ route('settings.statistik.rename', $ev) }}" class="d-flex gap-1">
                                            @csrf @method('PUT')
                                            <input type="text" name="namaevent" value="{{ $ev->namaevent }}" class="form-control form-control-sm" maxlength="150" required>
                                            <button class="btn btn-sm btn-outline-success" title="Simpan nama"><i class="bi bi-check-lg"></i></button>
                                        </form>
                                    </td>
                                    <td class="small text-nowrap">{{ $ev->tglmulai?->format('d/m/Y') }}{{ $ev->tglakhir && $ev->tglakhir != $ev->tglmulai ? ' – ' . $ev->tglakhir->format('d/m/Y') : '' }}</td>
                                    <td class="text-end small">{{ number_format($ev->jumlah_cocok) }} / {{ number_format($ev->jumlah_hasil) }}</td>
                                    <td class="small">{{ $ev->sumber_file }}</td>
                                    <td class="small text-nowrap">{{ $ev->updated_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td>
                                    <td>
                                        <form method="POST" action="{{ route('settings.statistik.destroy', $ev) }}"
                                              onsubmit="return confirm('Hapus event &quot;{{ addslashes($ev->namaevent) }}&quot; beserta semua hasilnya?')">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" title="Hapus event"><i class="bi bi-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada event yang diimport.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .nav-tabs .nav-link { border: 1px solid transparent; color: #6c757d; }
    .nav-tabs .nav-link.active { background-color: #fff !important; border-color: #dee2e6 #dee2e6 #fff !important; color: #0d6efd !important; }
</style>
@endsection

@push('scripts')
<script>
(function () {
    const input   = document.getElementById('fileMdb');
    const status  = document.getElementById('statusUpload');
    const laporan = document.getElementById('laporan');
    const tombol  = document.querySelectorAll('#formUpload button[data-dry]');
    const BATAS_TANPA_KOMPRES = 25 * 1024 * 1024; // batas upload server

    const tulisStatus = (html, kelas) => { status.className = 'mt-3 small ' + (kelas || ''); status.innerHTML = html; };

    // Kompres file di browser dengan gzip (fitur bawaan browser modern)
    async function kompres(file) {
        const stream = file.stream().pipeThrough(new CompressionStream('gzip'));
        return await new Response(stream).blob();
    }

    async function kirim(dryRun) {
        const file = input.files[0];
        if (!file) { tulisStatus('Pilih file .mdb terlebih dahulu.', 'text-danger'); return; }
        if (!/\.(mdb|accdb)$/i.test(file.name)) { tulisStatus('File harus berekstensi .mdb', 'text-danger'); return; }

        tombol.forEach(b => b.disabled = true);
        laporan.style.display = 'none';

        try {
            const data = new FormData();
            data.append('nama_asli', file.name);
            data.append('dry_run', dryRun ? '1' : '0');

            if ('CompressionStream' in window) {
                tulisStatus('<span class="spinner-border spinner-border-sm me-1"></span> Mengompres file (' + (file.size / 1048576).toFixed(1) + ' MB)…');
                const gz = await kompres(file);
                data.append('file', gz, file.name + '.gz');
                data.append('gzip', '1');
            } else if (file.size <= BATAS_TANPA_KOMPRES) {
                // Browser lama tanpa fitur kompres: kirim apa adanya bila < 25 MB
                data.append('file', file);
                data.append('gzip', '0');
            } else {
                throw new Error('Browser ini tidak bisa mengompres file. Gunakan Google Chrome / Microsoft Edge versi terbaru.');
            }

            tulisStatus('<span class="spinner-border spinner-border-sm me-1"></span> Mengunggah &amp; memproses… jangan tutup halaman ini.');
            const res = await fetch(@json(route('settings.statistik.upload')), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json' },
                body: data,
            });

            let json;
            try { json = await res.json(); } catch (e) { throw new Error('Server membalas dengan error (' + res.status + ').'); }
            if (res.status === 422 && json.errors) {
                throw new Error(Object.values(json.errors).flat().join(' '));
            }

            laporan.textContent = json.output || '';
            laporan.style.display = 'block';
            if (!json.ok) {
                tulisStatus('<i class="bi bi-x-circle me-1"></i> Gagal. Lihat laporan di bawah.', 'text-danger fw-semibold');
            } else if (dryRun) {
                tulisStatus('<i class="bi bi-check-circle me-1"></i> Pengecekan selesai. Belum ada yang disimpan. Jika laporan sudah sesuai, klik <strong>2. Import ke Statistik</strong>.', 'text-primary fw-semibold');
            } else {
                // Laporan tetap tampil; daftar event di bawah diperbarui lewat tombol muat ulang
                tulisStatus('<i class="bi bi-check-circle me-1"></i> Import berhasil. <a href="" class="ms-1">Muat ulang daftar event</a>', 'text-success fw-semibold');
            }
        } catch (e) {
            tulisStatus('<i class="bi bi-x-circle me-1"></i> ' + e.message, 'text-danger fw-semibold');
        } finally {
            tombol.forEach(b => b.disabled = false);
        }
    }

    tombol.forEach(b => b.addEventListener('click', () => kirim(b.dataset.dry === '1')));
})();
</script>
@endpush
