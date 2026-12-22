@extends('layouts.app')
@section('title', 'Form A1 - Pendaftaran Lomba')

@section('content')
<div class="card page-card">
{{-- Header dengan Navigasi Tab --}}
<div class="card-header bg-white p-0 border-bottom-0">
@include('lomba._tabs', ['aktif' => 'kontingen', 'terkunci' => !$isKontingenSaved])
</div>

<div class="card-body p-4">
@if(session('error'))
<div class="alert alert-danger small"><i class="bi bi-exclamation-triangle me-2"></i>{{ session('error') }}</div>
@endif

@if($isKontingenSaved)
<div class="alert alert-success d-flex align-items-center small py-2">
<i class="bi bi-check-circle-fill me-2"></i>
Data kontingen sudah tersimpan. Lanjut ke <strong>Data Atlet</strong> atau perbarui di bawah.
</div>
@else
<div class="alert alert-info d-flex align-items-center small py-2">
<i class="bi bi-info-circle-fill me-2"></i>
Lengkapi <strong>Data Kontingen</strong> terlebih dahulu.
</div>
@endif

<form id="save-kontingen-form" action="{{ route('form_a1.saveKontingen') }}" method="POST">
@csrf
<div class="row g-4">
<div class="col-md-5">
<div class="p-3 bg-light rounded shadow-sm border">
<label class="form-label d-block mb-3 fw-bold">Jenis Kompetisi</label>
@php
    $jns = old('jnsKompetisi', $kontingen->jns_kompetisi ?? 'K');
    $jnsLabels = ['K' => 'Antar Kabupaten / Kota', 'P' => 'Antar Provinsi', 'C' => 'Antar Club'];
@endphp
@foreach(['K', 'P', 'C'] as $val)
<div class="form-check mb-2">
    <input class="form-check-input" type="radio" name="jnsKompetisi" id="jns{{ $val }}"
           value="{{ $val }}" {{ $jns == $val ? 'checked' : '' }} disabled>
    <label class="form-check-label text-muted" for="jns{{ $val }}">{{ $jnsLabels[$val] }}</label>
</div>
@endforeach
{{-- Hidden input carries the value on submit --}}
<input type="hidden" name="jnsKompetisi" value="{{ $jns }}">
<div class="small text-muted mt-2">
    <i class="bi bi-lock me-1"></i> Diatur oleh admin.
</div>
</div>
</div>

<div class="col-md-7">
<div class="mb-3">
<label class="form-label fw-bold">Nama Kontingen / Club</label>
<input type="text" name="nama_kontingen" class="form-control bg-light"
value="{{ Auth::user()?->namaclub ?? old('nama_kontingen', $kontingen->nama_kontingen ?? '') }}" readonly>
</div>

<div id="detail_lokasi">
@if($jns === 'K')
@php
    $provTerpilih = strtoupper(old('provinsi', $kontingen->provinsi ?? 'JAWA TIMUR'));
    $kotaTerpilih = strtoupper(old('jenis', $kontingen->jenis_wilayah ?? '') . '|' . old('nama_wilayah', $kontingen->nama_wilayah ?? ''));
@endphp
{{-- Provinsi + Kota/Kab se-Indonesia (sumber: App\Support\Wilayah — 38 provinsi, 514 kab/kota).
     Daftar kota/kab menyesuaikan provinsi yang dipilih. --}}
<div class="mb-3">
    <label class="form-label fw-bold">Provinsi <span class="text-danger">*</span></label>
    <select name="provinsi" id="pilihProvinsi" class="form-select" required>
        @foreach(array_keys($wilayah) as $prov)
            <option value="{{ $prov }}" {{ $provTerpilih === $prov ? 'selected' : '' }}>{{ $prov }}</option>
        @endforeach
    </select>
</div>
<div class="mb-3">
    <label class="form-label fw-bold">Kota / Kabupaten <span class="text-danger">*</span></label>
    <select name="kota_pilih" id="pilihKota" class="form-select" required>
        <option value="">— Pilih Kota / Kabupaten —</option>
        @foreach($wilayah as $prov => $kotas)
            <optgroup label="{{ $prov }}" data-prov="{{ $prov }}">
            @foreach($kotas as $k)
                <option value="{{ $k['value'] }}" data-jenis="{{ $k['jenis'] }}" data-nama="{{ $k['nama'] }}"
                    {{ ($provTerpilih === $prov && $kotaTerpilih === $k['value']) ? 'selected' : '' }}>{{ $k['label'] }}</option>
            @endforeach
            </optgroup>
        @endforeach
    </select>
    <div class="small text-muted mt-1"><i class="bi bi-info-circle me-1"></i>Pilih provinsi dulu; daftar kota/kabupaten menyesuaikan.</div>
</div>
<input type="hidden" name="jenis" id="input_jenis_wilayah" value="{{ old('jenis', $kontingen->jenis_wilayah ?? '') }}">
<input type="hidden" name="nama_wilayah" id="input_nama_wilayah" value="{{ old('nama_wilayah', $kontingen->nama_wilayah ?? '') }}">
@elseif($jns === 'P')
@php $provTerpilih = strtoupper(old('provinsi', $kontingen->provinsi ?? 'JAWA TIMUR')); @endphp
<div class="mb-3">
<label class="form-label fw-bold">Provinsi <span class="text-danger">*</span></label>
<select name="provinsi" class="form-select" required>
@foreach(array_keys($wilayah) as $prov)
<option value="{{ $prov }}" {{ $provTerpilih === $prov ? 'selected' : '' }}>{{ $prov }}</option>
@endforeach
</select>
</div>
@else
<div class="mb-3">
<label class="form-label fw-bold">Pilih Kabupaten / Kota</label>
<select id="select_kota_master" class="form-select shadow-sm" disabled>
<option value="">-- Pilih Wilayah --</option>
@foreach($listKota as $kota)
<option value="{{ $kota->ID }}"
data-jenis="{{ $kota->JENIS }}"
data-nama="{{ $kota->NAMAKOTA }}"
{{ (old('nama_wilayah', $kontingen->nama_wilayah ?? '') == $kota->NAMAKOTA) ? 'selected' : '' }}>
{{ $kota->JENIS }} {{ $kota->NAMAKOTA }}
</option>
@endforeach
</select>
</div>
<input type="hidden" name="jenis" id="input_jenis_wilayah" value="{{ old('jenis', $kontingen->jenis_wilayah ?? '') }}">
<input type="hidden" name="nama_wilayah" id="input_nama_wilayah" value="{{ old('nama_wilayah', $kontingen->nama_wilayah ?? '') }}">

<div class="mb-3">
<label class="form-label">Provinsi</label>
<input type="text" name="provinsi" class="form-control bg-light" value="JAWA TIMUR" readonly>
</div>
@endif
</div>
</div>
</div>

<hr class="my-4">
<div class="d-flex justify-content-end">
<button type="submit" class="btn btn-primary px-4 shadow">
<i class="bi bi-save me-1"></i>Simpan & Lanjutkan
</button>
</div>
</form>
</div>
</div>

<style>
.nav-tabs .nav-link { color: #6c757d; background-color: #f8f9fa; border: none; border-bottom: 2px solid transparent; }
.nav-tabs .nav-link.active { color: #003d8f !important; background-color: #fff !important; border-bottom: 3px solid #003d8f !important; }
.nav-tabs .nav-link.disabled { background-color: #e9ecef; opacity: 0.6; }
.nav-tabs .nav-link:hover:not(.disabled) { background-color: #e2e6ea; }
</style>
@endsection

@push('scripts')
<script>
// Tampilkan hanya kota/kab dari provinsi terpilih (daftar asli disimpan sekali)
(function () {
    var prov = document.getElementById('pilihProvinsi'), kota = document.getElementById('pilihKota');
    if (!prov || !kota) return;
    var asli = Array.prototype.slice.call(kota.querySelectorAll('optgroup')).map(function (g) { return g.cloneNode(true); });
    function saring(reset) {
        var nilai = reset ? '' : kota.value;
        kota.querySelectorAll('optgroup').forEach(function (g) { g.remove(); });
        asli.forEach(function (g) { if (g.dataset.prov === prov.value) kota.appendChild(g.cloneNode(true)); });
        kota.value = nilai;
        if (kota.value !== nilai) kota.value = '';
        kota.dispatchEvent(new Event('change'));
    }
    prov.addEventListener('change', function () { saring(true); });
    saring(false);
})();
</script>
<script>
$(document).ready(function() {
    // Antar Kota: kota/kab terpilih → isi field tersembunyi jenis + nama wilayah
    $('#pilihKota').on('change', function() {
        let opt = $(this).find(':selected');
        $('#input_jenis_wilayah').val(opt.data('jenis') || '');
        $('#input_nama_wilayah').val(opt.data('nama') || '');
    });

    $('#select_kota_master').on('change', function() {
        let selected = $(this).find(':selected');
        $('#input_jenis_wilayah').val(selected.data('jenis') || '');
        $('#input_nama_wilayah').val(selected.data('nama') || '');
    });

    // ── Club auto-fill: if kompetisi = C and kontingen has a club name,
    //     look up the club in NIAS and auto-select the matching kota/kab ──
    @if(isset($clubLookup) && $kontingen && $kontingen->jns_kompetisi === 'C' && $kontingen->nama_kontingen)
        var clubName = '{{ addslashes($kontingen->nama_kontingen) }}'.toUpperCase();
        var lookup = @json($clubLookup);
        if (lookup[clubName]) {
            var parts = lookup[clubName].split('|');
            var jenis = parts[0];
            var nama  = parts[1];
            // Find matching option in select
            $('#select_kota_master option').each(function() {
                var optJenis = $(this).data('jenis')?.toUpperCase() || '';
                var optNama  = $(this).data('nama')?.toUpperCase() || '';
                if (optJenis === jenis && optNama === nama) {
                    $(this).prop('selected', true);
                    $('#input_jenis_wilayah').val(jenis);
                    $('#input_nama_wilayah').val(nama);
                    return false; // break
                }
            });
        }
    @endif
});
</script>
@endpush
