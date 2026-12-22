@extends('layouts.app')
@section('title', 'Anggota Tim Estafet')

@php
    use App\Support\EstafetAnggota;
    $jmlLengkap = collect($status)->filter(fn ($n) => !$n['salah'])->count();
    $gagalKey = session('gagal_key');   // kartu yang gagal disimpan → isi ulang dari old()
@endphp

@section('content')
<div class="card page-card">
<div class="card-header bg-white p-0 border-bottom-0">
@include('lomba._tabs', ['aktif' => 'anggota'])
</div>

<div class="card-body p-4">
@if(session('error'))
<div class="alert alert-danger small"><i class="bi bi-exclamation-triangle me-2"></i>{{ session('error') }}</div>
@endif

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h5 class="mb-0 fw-bold"><i class="bi bi-people-fill me-2"></i>Anggota Tim Estafet — {{ $kontingen->nama_kontingen }}</h5>
    @if(count($status))
    <span class="badge {{ $jmlLengkap === count($status) ? 'bg-success' : 'bg-warning text-dark' }} fs-6">
        {{ $jmlLengkap }} / {{ count($status) }} nomor estafet lengkap
    </span>
    @endif
</div>

{{-- Catatan penting: susunan tim boleh berubah pada hari-H --}}
<div class="alert alert-warning small">
    <i class="bi bi-megaphone-fill me-1"></i>
    <b>Catatan:</b> susunan anggota tim estafet di halaman ini <b>hanya sebagai acuan panitia</b>.
    Setiap official masih boleh <b>mengganti anggota tim pada hari-H</b> pelaksanaan lomba.
</div>

<div class="alert alert-info small">
    <i class="bi bi-info-circle me-1"></i>
    Isi <b>4 perenang</b> (wajib) dan cadangan (boleh kosong) untuk setiap tim di setiap nomor estafet.
    <ul class="mb-0 mt-1">
        <li>Yang bisa dipilih hanya atlet kontingen Anda yang <b>sudah terdaftar di nomor perorangan</b> (tab A3 Perorangan).</li>
        <li>Tim Putra hanya atlet putra, tim Putri hanya atlet putri, tim <b>Mix = 2 putra + 2 putri</b>.</li>
        <li>Cadangan: tim Putra/Putri <b>maksimal 1</b>; tim Mix <b>maksimal 2</b> dan bila diisi keduanya harus <b>1 putra + 1 putri</b> (mengisi 1 saja boleh).</li>
        <li>KU atlet harus <b>sama dengan KU tim</b>, kecuali tim KU <b>OPEN</b> (semua KU boleh).</li>
        <li>Satu atlet tidak boleh menjadi perenang di dua tim pada nomor estafet yang sama.</li>
        <li>Data anggota ikut terkirim ke panitia (file terpisah) saat <b>Proses Form A3</b>.</li>
    </ul>
</div>

@if(!count($status))
    <div class="alert alert-warning">
        <i class="bi bi-exclamation-circle me-1"></i>
        Belum ada nomor estafet. Isi dulu tim dan waktunya di tab
        <a href="{{ route('lomba.form_a3_estafet') }}" class="alert-link">A3 Estafet</a>.
        Kalau kontingen Anda tidak ikut estafet, langsung lanjut ke
        <a href="{{ route('lomba.proses') }}" class="alert-link">Proses</a>.
    </div>
@elseif(!count($layak))
    <div class="alert alert-warning">
        <i class="bi bi-exclamation-circle me-1"></i>
        Belum ada atlet yang terdaftar di nomor perorangan. Daftarkan dulu atletnya di tab
        <a href="{{ route('lomba.form_a3_perorangan') }}" class="alert-link">A3 Perorangan</a>.
    </div>
@endif

@foreach($status as $n)
@php
    $id = 'n' . md5($n['key']);
    $pilihan = EstafetAnggota::pilihanUntuk($n, $layak);
    $isiUlang = $gagalKey === $n['key'];
    $genderLabel = $n['mix'] ? 'Mix' : ($n['gender'] === 'Pa' ? 'Putra' : 'Putri');
@endphp
<div class="card section-card mb-3 {{ $n['salah'] ? 'border-warning' : 'border-success' }}" id="{{ $id }}">
    <div class="card-header bg-white text-dark py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>
            <span class="fw-bold">{{ $n['tim'] }}</span> — {{ $n['gaya'] }}
            <span class="badge bg-secondary ms-1">{{ $genderLabel }}</span>
            <span class="badge bg-light text-dark border">KU {{ $n['ku'] }}</span>
            <span class="badge bg-light text-dark border font-monospace">{{ $n['waktu'] }}</span>
        </span>
        @if(!$n['salah'])
            <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Lengkap</span>
        @elseif(!$n['tim_row'])
            <span class="badge bg-warning text-dark"><i class="bi bi-hourglass me-1"></i>Belum diisi</span>
        @else
            <span class="badge bg-danger"><i class="bi bi-exclamation-triangle me-1"></i>Perlu diperbaiki</span>
        @endif
    </div>
    <div class="card-body">
        @if($n['tim_row'] && $n['salah'])
            <ul class="text-danger small mb-3">@foreach($n['salah'] as $s)<li>{{ $s }}</li>@endforeach</ul>
        @endif

        <form method="POST" action="{{ route('lomba.anggota_estafet.save') }}">
            @csrf
            <input type="hidden" name="key" value="{{ $n['key'] }}">
            <div class="row g-2">
            @for($i = 1; $i <= EstafetAnggota::jumlahSlot($n); $i++)
                @php
                    $terpilih = $isiUlang ? old("anggota.$i") : $n['ids'][$i];
                    $diluar = $terpilih && !isset($pilihan[$terpilih]);   // sudah tersimpan tapi tidak memenuhi syarat lagi
                @endphp
                <div class="col-md-6 col-lg-3">
                    <label class="form-label small fw-semibold mb-1 {{ $i > EstafetAnggota::JUMLAH_INTI ? 'text-muted' : '' }}">
                        {{ EstafetAnggota::labelSlot($i) }}@if($i <= EstafetAnggota::JUMLAH_INTI) <span class="text-danger">*</span>@endif
                    </label>
                    <select name="anggota[{{ $i }}]" class="form-select form-select-sm pilih-atlet">
                        <option value="">— {{ $i <= EstafetAnggota::JUMLAH_INTI ? 'Pilih atlet' : 'Kosong' }} —</option>
                        @if($diluar)
                            <option value="{{ $terpilih }}" selected>{{ $n['anggota'][$i]['nama'] ?? 'Atlet' }} (tidak memenuhi syarat)</option>
                        @endif
                        @foreach($pilihan as $a)
                            <option value="{{ $a['id'] }}" {{ (string) $terpilih === (string) $a['id'] ? 'selected' : '' }}>
                                {{ $a['nama'] }} · {{ $a['gender'] }} · KU {{ $a['ku'] }}
                            </option>
                        @endforeach
                    </select>
                </div>
                @if($i === EstafetAnggota::JUMLAH_INTI)<div class="w-100"></div>@endif
            @endfor
            </div>
            <div class="d-flex gap-2 mt-3">
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Simpan Anggota</button>
            </div>
        </form>
        @if($n['tim_row'])
            <form method="POST" action="{{ route('lomba.anggota_estafet.delete', $n['tim_row']->id) }}" class="mt-2"
                  onsubmit="return confirm('Hapus daftar anggota {{ addslashes($n['tim']) }} — {{ $n['gaya'] }}?');">
                @csrf @method('DELETE')
                <button class="btn btn-link btn-sm text-danger p-0"><i class="bi bi-trash me-1"></i>Kosongkan anggota tim ini</button>
            </form>
        @endif
    </div>
</div>
@endforeach

<hr class="my-3">
<div class="d-flex justify-content-between">
<a href="{{ route('lomba.form_a3_estafet') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Kembali ke A3 Estafet</a>
<a href="{{ route('lomba.proses') }}" class="btn btn-primary px-4 shadow">Lanjut ke Proses <i class="bi bi-arrow-right ms-1"></i></a>
</div>
</div>
</div>

<style>
.nav-tabs .nav-link { color: #6c757d; background-color: #f8f9fa; border: none; border-bottom: 2px solid transparent; }
.nav-tabs .nav-link.active { color: #003d8f !important; background-color: #fff !important; border-bottom: 3px solid #003d8f !important; }
.nav-tabs .nav-link:hover:not(.disabled) { background-color: #e2e6ea; }
</style>
@endsection

@push('scripts')
<script>
// Pilihan atlet bisa dicari dengan mengetik nama
$(function () {
    if ($.fn.select2) {
        $('.pilih-atlet').select2({ theme: 'bootstrap-5', width: '100%' });
    }
});
</script>
@endpush
