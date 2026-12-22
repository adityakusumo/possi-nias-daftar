{{-- Langkah pendaftaran lomba (dipakai semua halaman lomba).
     $aktif    = kunci langkah yang sedang dibuka
     $terkunci = true → langkah lain dikunci (data kontingen belum disimpan) --}}
@php
    $langkah = [
        'kontingen' => ['lomba.form_a1',            'Data Kontingen'],
        'atlet'     => ['lomba.form_a1_namaatlet',  'Data Atlet'],
        'perorangan'=> ['lomba.form_a3_perorangan', 'A3 Perorangan'],
        'estafet'   => ['lomba.form_a3_estafet',    'A3 Estafet'],
        'anggota'   => ['lomba.anggota_estafet',    'Anggota Estafet'],
        'proses'    => ['lomba.proses',             'Proses'],
        'biaya'     => ['lomba.biaya',              'Biaya'],
    ];
    $kunci = array_keys($langkah);
    $posAktif = array_search($aktif, $kunci, true);
    $terkunci = $terkunci ?? false;
@endphp
<ul class="nav nav-tabs nav-fill" id="lombaTab" role="tablist">
@foreach($langkah as $k => [$rute, $label])
    @php $pos = $loop->index; $no = $pos + 1; @endphp
    <li class="nav-item">
    @if($k === $aktif)
        <a class="nav-link active fw-bold py-3 border-top-0 border-start-0 border-end-0" href="{{ route($rute) }}"><i class="bi bi-{{ $no }}-circle-fill me-1"></i> {{ $label }}</a>
    @elseif($terkunci)
        <a class="nav-link disabled text-muted py-3 border-0" href="#"><i class="bi bi-{{ $no }}-circle me-1"></i> {{ $label }}</a>
    @elseif($pos < $posAktif)
        <a class="nav-link py-3 border-0 text-muted" href="{{ route($rute) }}"><i class="bi bi-check-circle-fill text-success me-1"></i> {{ $label }}</a>
    @else
        <a class="nav-link py-3 border-0" href="{{ route($rute) }}"><i class="bi bi-{{ $no }}-circle me-1"></i> {{ $label }}</a>
    @endif
    </li>
@endforeach
</ul>
