@extends('layouts.app')
@section('title', 'Statistik Atlet')

@push('styles')
<style>
    /* Kolom nama tetap terlihat saat tabel di-scroll ke samping */
    .statistik-table th.sticky-col,
    .statistik-table td.sticky-col { position: sticky; left: 0; z-index: 1; background: #fff; }
    .statistik-table thead th.sticky-col { background: #212529; z-index: 2; }
    .statistik-table td.sticky-col { min-width: 220px; }
    .statistik-table td.waktu { white-space: nowrap; font-variant-numeric: tabular-nums; }
</style>
@endpush

@section('content')
<div class="card page-card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="mb-0">
            <i class="bi bi-bar-chart-line me-2"></i>Statistik Atlet —
            {{ $isAdmin ? (request('club') ?: 'Semua Club') : $namaclub }}
        </h5>
        <div class="d-flex gap-2">
            {{-- Tombol export: per event (setelah event dipilih) atau semua event dalam 1 file --}}
            @if($events->isNotEmpty())
            <div class="btn-group">
                <button type="button" class="btn btn-success btn-sm fw-semibold shadow-sm dropdown-toggle"
                        data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-file-earmark-arrow-down me-1"></i>Export Data
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    {{-- Export ikut semua filter yang sedang aktif di halaman --}}
                    @if($event)
                    <li><h6 class="dropdown-header">Event ini saja</h6></li>
                    <li><a class="dropdown-item" href="{{ route('nias.statistik.export', array_merge(request()->except('page'), ['format' => 'xlsx'])) }}">
                        <i class="bi bi-file-earmark-excel me-1"></i>Excel (.xlsx)</a></li>
                    <li><a class="dropdown-item" href="{{ route('nias.statistik.export', array_merge(request()->except('page'), ['format' => 'csv'])) }}">
                        <i class="bi bi-filetype-csv me-1"></i>CSV (.csv)</a></li>
                    <li><hr class="dropdown-divider"></li>
                    @endif
                    {{-- Semua event dalam 1 file: sheet "Perbandingan" (atlet x gaya, kolom per event) + 1 sheet per event --}}
                    <li><h6 class="dropdown-header">Semua event (untuk perbandingan)</h6></li>
                    <li><a class="dropdown-item" href="{{ route('nias.statistik.export', array_merge(request()->except('page'), ['event' => 'semua', 'format' => 'xlsx'])) }}">
                        <i class="bi bi-file-earmark-excel me-1"></i>Excel (.xlsx) — perbandingan + 1 sheet per event</a></li>
                    <li><a class="dropdown-item" href="{{ route('nias.statistik.export', array_merge(request()->except('page'), ['event' => 'semua', 'format' => 'csv'])) }}">
                        <i class="bi bi-filetype-csv me-1"></i>CSV (.csv) — tabel perbandingan</a></li>
                </ul>
            </div>
            @endif
            <a href="{{ route('nias.index') }}" class="btn btn-light btn-sm">
                <i class="bi bi-arrow-left me-1"></i>Kembali
            </a>
        </div>
    </div>

    <div class="card-body p-3">

        {{-- ── Langkah 1: pilih event ───────────────────────────────────── --}}
        <h6 class="fw-semibold mb-2">1. Pilih Event</h6>
        @if($events->isEmpty())
            <div class="alert alert-secondary small">
                <i class="bi bi-inbox me-2"></i>Belum ada hasil lomba yang diimport.
            </div>
        @else
        {{-- Dropdown event (bukan tombol) supaya halaman tetap rapi walau event sudah banyak.
             Dikelompokkan per tahun; bisa diketik untuk mencari (Select2).
             Memilih event langsung membuka hasilnya; filter lain direset. --}}
        <form method="GET" action="{{ route('nias.statistik') }}" class="row g-2 align-items-center mb-4" id="formEvent">
            @if(request('club'))
                <input type="hidden" name="club" value="{{ request('club') }}">
            @endif
            <div class="col-lg-8">
                <select name="event" id="pilihEvent" class="form-select" required>
                    <option value="">— Pilih event ({{ $events->count() }} event tersedia) —</option>
                    @foreach($events->groupBy(fn ($ev) => $ev->tglmulai?->format('Y') ?? 'Lainnya') as $tahun => $daftar)
                    <optgroup label="{{ $tahun }}">
                        @foreach($daftar as $ev)
                        {{-- Hanya nama event yang ditampilkan; kode event (mis. GubCup2026) disembunyikan --}}
                        <option value="{{ $ev->id }}" {{ $event && $event->id === $ev->id ? 'selected' : '' }}>
                            {{ $ev->namaevent }} — {{ $ev->tglmulai?->format('d/m/Y') }} ({{ $jumlahPerEvent[$ev->id] ?? 0 }} atlet)
                        </option>
                        @endforeach
                    </optgroup>
                    @endforeach
                </select>
            </div>
            {{-- Cadangan bila JavaScript mati: tombol untuk membuka event terpilih --}}
            <noscript><div class="col-auto"><button class="btn btn-primary">Tampilkan</button></div></noscript>
            @if($event)
            <div class="col-lg-4 small text-muted">
                <i class="bi bi-calendar-event me-1"></i>
                {{ $event->tglmulai?->format('d/m/Y') }}{{ $event->tglakhir && $event->tglakhir != $event->tglmulai ? ' – ' . $event->tglakhir->format('d/m/Y') : '' }}
                @if($event->lokasi)<br><i class="bi bi-geo-alt me-1"></i>{{ $event->lokasi }}@endif
            </div>
            @endif
        </form>
        @endif

        @if($event)
        {{-- ── Langkah 2: tabel hasil atlet pada event terpilih ──────────── --}}
        <h6 class="fw-semibold mb-2">2. Hasil Atlet — {{ $event->namaevent }}</h6>

        <div class="alert alert-info small mb-3">
            <i class="bi bi-info-circle me-2"></i>
            @if($isAdmin)
                Menampilkan atlet dari <strong>{{ request('club') ?: 'semua club' }}</strong>.
                {{ $event->jumlah_cocok }} dari {{ $event->jumlah_hasil }} hasil perorangan cocok dengan data NIAS
                (No NIAS, nama, gender &amp; tanggal lahir sama).
            @else
                Menampilkan atlet yang saat ini terdaftar di club <strong>{{ $namaclub }}</strong>.
            @endif
            Tiap kolom gaya berisi waktu hasil lomba; angka kecil = peringkat. Klik nama atlet untuk melihat grafiknya.
        </div>

        {{-- Filter --}}
        <form method="GET" action="{{ route('nias.statistik') }}" class="row g-2 mb-3">
            <input type="hidden" name="event" value="{{ $event->id }}">
            @if($isAdmin)
            <div class="col-md-3">
                <select name="club" class="form-select">
                    <option value="">— Semua Club —</option>
                    @foreach($allClubs as $club)
                    <option value="{{ $club }}" {{ request('club') === $club ? 'selected' : '' }}>{{ $club }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            <div class="col-md-3">
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" name="search" class="form-control border-start-0"
                           placeholder="Cari nama atau No. NIAS…" value="{{ request('search') }}">
                </div>
            </div>
            <div class="col-md-2">
                <select name="gender" class="form-select">
                    <option value="">— Putra &amp; Putri —</option>
                    <option value="Pa" {{ request('gender') === 'Pa' ? 'selected' : '' }}>Putra</option>
                    <option value="Pi" {{ request('gender') === 'Pi' ? 'selected' : '' }}>Putri</option>
                </select>
            </div>
            <div class="col-md-2">
                <select name="gaya" class="form-select">
                    <option value="">— Semua Gaya —</option>
                    @foreach($daftarGaya as $g)
                    <option value="{{ $g }}" {{ request('gaya') === $g ? 'selected' : '' }}>{{ $g }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto d-flex gap-1">
                <button type="submit" class="btn btn-primary">Cari</button>
                @if(request()->hasAny(['search', 'gender', 'gaya', 'club']))
                <a href="{{ route('nias.statistik', ['event' => $event->id]) }}" class="btn btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle mb-2 statistik-table">
                <thead class="table-dark">
                    <tr>
                        <th>#</th>
                        <th class="sticky-col">Nama</th>
                        <th>No NIAS</th>
                        <th>Gender</th>
                        @if($isAdmin)<th>Club</th>@endif
                        <th>KU</th>
                        {{-- Satu kolom per gaya lomba di event ini --}}
                        @foreach($daftarGaya as $g)
                        <th class="text-center text-nowrap">{{ $g }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                @forelse($atlet as $a)
                    @php $hasilAtlet = $hasil[$a->NONIAS] ?? collect(); @endphp
                    <tr>
                        <td class="text-muted small">{{ $atlet->firstItem() + $loop->index }}</td>
                        {{-- Klik nama = buka halaman detail + grafik atlet --}}
                        <td class="fw-semibold sticky-col">
                            <a href="{{ route('nias.statistik.atlet', array_filter(['nonias' => $a->NONIAS, 'event' => $event->id, 'club' => request('club')])) }}"
                               class="text-decoration-none" title="Lihat grafik atlet">
                                {{ $a->NAMA }} <i class="bi bi-graph-up small"></i>
                            </a>
                        </td>
                        <td><code class="small">{{ $a->NONIAS }}</code></td>
                        <td>
                            @if($a->GENDER === 'Pa')
                                <span class="badge bg-primary">Putra</span>
                            @else
                                <span class="badge bg-danger">Putri</span>
                            @endif
                        </td>
                        @if($isAdmin)<td class="small">{{ $a->NAMACLUB }}</td>@endif
                        {{-- KU saat lomba (bisa lebih dari satu bila turun di KU berbeda) --}}
                        <td class="small">{{ $hasilAtlet->flatten()->pluck('ku')->filter()->unique()->implode(', ') }}</td>
                        @foreach($daftarGaya as $g)
                        <td class="text-center waktu">
                            @forelse($hasilAtlet[$g] ?? [] as $h)
                                <div title="No. acara {{ $h->noacara }} · KU {{ $h->ku }} · waktu daftar {{ $h->daftar ?? '-' }}">
                                    @if($h->keterangan)
                                        <span class="badge bg-secondary">{{ $h->keterangan }}</span>
                                    @else
                                        <span class="{{ $h->peringkat && $h->peringkat <= 3 ? 'fw-bold text-success' : '' }}">{{ $h->hasil ?? '-' }}</span>
                                        @if($h->peringkat)<small class="text-muted">#{{ $h->peringkat }}</small>@endif
                                    @endif
                                </div>
                            @empty
                                <span class="text-muted">·</span>
                            @endforelse
                        </td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ 5 + ($isAdmin ? 1 : 0) + $daftarGaya->count() }}" class="text-center text-muted py-5">
                            <i class="bi bi-inbox fs-2 d-block mb-2 opacity-50"></i>
                            Tidak ada atlet yang cocok di event ini.
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <small class="text-muted">
                @if($atlet->total())
                    Menampilkan {{ $atlet->firstItem() }}–{{ $atlet->lastItem() }} dari <strong>{{ $atlet->total() }}</strong> atlet
                @endif
            </small>
            {{ $atlet->links('pagination::bootstrap-5') }}
        </div>
        @endif

    </div>
</div>
@endsection

@push('scripts')
<script>
// Dropdown event: bisa diketik untuk mencari, dan langsung membuka event saat dipilih
$(function () {
    const $pilih = $('#pilihEvent');
    if (!$pilih.length) return;
    if ($.fn.select2) {
        $pilih.select2({ theme: 'bootstrap-5', width: '100%', placeholder: $pilih.find('option:first').text() });
    }
    $pilih.on('change', function () {
        if (this.value) document.getElementById('formEvent').submit();
    });
});
</script>
@endpush
