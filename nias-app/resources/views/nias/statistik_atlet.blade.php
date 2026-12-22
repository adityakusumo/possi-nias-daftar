@extends('layouts.app')
@section('title', 'Statistik ' . $atlet->NAMA)

@push('styles')
<style>
    /* Warna grafik dikumpulkan di satu tempat (1 seri = 1 warna, tanpa legenda) */
    .viz-root {
        --surface-1: #ffffff;
        --text-primary: #191919;
        --text-secondary: #666666;
        --grid: #e5e5e5;
        --series-1: #257de0;
    }
    .viz-root svg { display: block; width: 100%; max-width: 900px; height: auto; overflow: visible; }
    .viz-root .axis-label { fill: var(--text-secondary); font-size: 12px; }
    .viz-root .gridline { stroke: var(--grid); stroke-width: 1; }
    .viz-root .line { fill: none; stroke: var(--series-1); stroke-width: 2; stroke-linejoin: round; }
    .viz-root .dot { fill: var(--series-1); stroke: var(--surface-1); stroke-width: 2; }
    .viz-root .dot.active { r: 7; }
    .viz-root .crosshair { stroke: var(--text-secondary); stroke-width: 1; stroke-dasharray: 3 3; }
    .viz-root .best-label { fill: var(--text-primary); font-size: 12px; font-weight: 600; }
    .viz-tooltip {
        position: absolute; pointer-events: none; background: #fff; color: var(--text-primary);
        border: 1px solid #ddd; border-radius: 6px; padding: 6px 10px; font-size: 13px;
        box-shadow: 0 2px 8px rgba(0,0,0,.12); white-space: nowrap; display: none; z-index: 5;
    }
</style>
@endpush

@section('content')
<div class="card page-card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="mb-0"><i class="bi bi-person-badge me-2"></i>{{ $atlet->NAMA }}</h5>
        <a href="{{ $kembali }}" class="btn btn-light btn-sm"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
    </div>
    <div class="card-body p-3">
        {{-- Identitas atlet (club = club SEKARANG di data NIAS) --}}
        <div class="row g-2 small mb-3">
            <div class="col-sm-3"><span class="text-muted">No NIAS</span><br><code>{{ $atlet->NONIAS }}</code></div>
            <div class="col-sm-2"><span class="text-muted">Gender</span><br>{{ $atlet->GENDER === 'Pa' ? 'Putra' : 'Putri' }}</div>
            <div class="col-sm-3"><span class="text-muted">Tanggal lahir</span><br>{{ $atlet->TGLLAHIR ? \Carbon\Carbon::parse($atlet->TGLLAHIR)->format('d/m/Y') : '-' }}</div>
            <div class="col-sm-4"><span class="text-muted">Club</span><br>{{ $atlet->NAMACLUB }}</div>
        </div>

        @if($grafik->isEmpty())
            <div class="alert alert-secondary small mb-0">Belum ada waktu hasil lomba untuk atlet ini.</div>
        @else
        {{-- Pilih gaya: 1 grafik saja, isinya berganti sesuai gaya yang dipilih.
             Tiap gaya punya skala waktu sendiri (50 m ≈ detik, 800 m ≈ menit),
             jadi tidak digabung dalam satu sumbu. --}}
        <div class="d-flex flex-wrap gap-1 mb-2" id="gayaButtons">
            @foreach($grafik as $gaya => $titik)
            <button type="button" class="btn btn-sm {{ $loop->first ? 'btn-primary' : 'btn-outline-primary' }}"
                    data-gaya="{{ $gaya }}">{{ $gaya }} <span class="opacity-75">({{ count($titik) }})</span></button>
            @endforeach
        </div>

        <div class="viz-root position-relative" id="chartBox">
            <div class="fw-semibold mb-1" id="chartTitle"></div>
            <div class="small text-muted mb-2">Waktu hasil lomba per event — semakin rendah garis, semakin cepat.</div>
            <svg id="chart" viewBox="0 0 760 320" role="img" aria-labelledby="chartTitle"></svg>
            <div class="viz-tooltip" id="tooltip"></div>
        </div>
        @endif
    </div>
</div>

{{-- Tabel semua hasil (juga berfungsi sebagai versi teks dari grafik) --}}
<div class="card page-card">
    <div class="card-header"><h6 class="mb-0"><i class="bi bi-table me-2"></i>Semua Hasil Lomba</h6></div>
    <div class="card-body p-3">
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>Event</th><th>Tanggal</th><th>Gaya</th><th>KU</th>
                        <th>Club saat lomba</th><th class="text-end">Waktu daftar</th>
                        <th class="text-end">Hasil</th><th class="text-center">Peringkat</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($hasil as $h)
                    <tr>
                        <td class="small fw-semibold">{{ $h->event->namaevent }}</td>
                        <td class="small text-nowrap">{{ $h->event->tglmulai?->format('d/m/Y') }}</td>
                        <td class="text-nowrap">{{ $h->gaya }}</td>
                        <td class="small">{{ $h->ku }}</td>
                        <td class="small">{{ $h->asal }}</td>
                        <td class="text-end small">{{ $h->daftar ?? '-' }}</td>
                        <td class="text-end fw-semibold">
                            @if($h->keterangan)<span class="badge bg-secondary">{{ $h->keterangan }}</span>@else{{ $h->hasil ?? '-' }}@endif
                        </td>
                        <td class="text-center">{{ $h->peringkat ?? '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">Belum ada hasil lomba.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@if($grafik->isNotEmpty())
<script>
(function () {
    // Data dari controller: { "50 m Bifin": [ {event, nama, tanggal, detik, waktu, ku, rank}, ... ], ... }
    const DATA = @json($grafik);

    const svg = document.getElementById('chart');
    const tip = document.getElementById('tooltip');
    const box = document.getElementById('chartBox');
    const W = 760, H = 320, M = { top: 24, right: 24, bottom: 64, left: 64 };
    const NS = 'http://www.w3.org/2000/svg';

    // 62.34 detik → "01:02.34" (format waktu yang sama dengan hasil lomba)
    const fmt = s => {
        const m = Math.floor(s / 60), d = (s - m * 60).toFixed(2).padStart(5, '0');
        return String(m).padStart(2, '0') + ':' + d;
    };
    const el = (tag, attrs, text) => {
        const n = document.createElementNS(NS, tag);
        for (const k in attrs) n.setAttribute(k, attrs[k]);
        if (text !== undefined) n.textContent = text;
        svg.appendChild(n);
        return n;
    };

    // Pecah nama event panjang jadi maksimal 2 baris (per kata); sisanya diberi "…"
    const pecahNama = (nama, maks) => {
        const kata = (nama || '').split(/\s+/), baris = [''];
        for (const k of kata) {
            const cur = baris[baris.length - 1];
            if (!cur || (cur + ' ' + k).length <= maks) baris[baris.length - 1] = (cur + ' ' + k).trim();
            else if (baris.length < 2) baris.push(k);
            else { baris[1] = baris[1].replace(/…?$/, '…'); break; }
        }
        return baris;
    };

    function draw(gaya) {
        const pts = DATA[gaya];
        svg.innerHTML = '';
        tip.style.display = 'none';
        document.getElementById('chartTitle').textContent = gaya;

        // Sumbu Y: rentang waktu atlet + sedikit ruang atas/bawah
        let min = Math.min(...pts.map(p => p.detik)), max = Math.max(...pts.map(p => p.detik));
        const pad = Math.max((max - min) * 0.15, 0.5);
        min = Math.max(0, min - pad); max = max + pad;

        const iw = W - M.left - M.right, ih = H - M.top - M.bottom;
        // X: tiap event diberi jarak sama (urut tanggal); 1 titik = di tengah.
        // INSET = jarak titik pertama/terakhir dari tepi, supaya label tidak terpotong.
        const INSET = 60;
        const x = i => M.left + (pts.length === 1 ? iw / 2 : INSET + (i / (pts.length - 1)) * (iw - 2 * INSET));
        const y = v => M.top + ih - ((v - min) / (max - min)) * ih;

        // Garis bantu horizontal + label waktu (5 garis)
        for (let t = 0; t <= 4; t++) {
            const v = min + (max - min) * t / 4;
            el('line', { x1: M.left, x2: W - M.right, y1: y(v), y2: y(v), class: 'gridline' });
            el('text', { x: M.left - 8, y: y(v) + 4, 'text-anchor': 'end', class: 'axis-label' }, fmt(v));
        }
        // Label di bawah tiap titik: nama event (maks. 2 baris) + tanggal.
        // Kode event sengaja tidak ditampilkan agar tidak membingungkan.
        pts.forEach((p, i) => {
            const baris = pecahNama(p.nama, pts.length > 3 ? 16 : 24);
            baris.forEach((teks, b) => {
                const t = el('text', { x: x(i), y: H - M.bottom + 18 + b * 15, 'text-anchor': 'middle', class: 'axis-label' }, teks);
                t.appendChild(document.createElementNS(NS, 'title')).textContent = p.nama; // nama lengkap saat hover
            });
            el('text', { x: x(i), y: H - M.bottom + 18 + baris.length * 15, 'text-anchor': 'middle', class: 'axis-label' }, p.tanggal || '');
        });

        // Garis perkembangan waktu
        if (pts.length > 1) {
            el('path', { d: pts.map((p, i) => (i ? 'L' : 'M') + x(i) + ',' + y(p.detik)).join(' '), class: 'line' });
        }

        // Label hanya pada waktu terbaik (tidak semua titik diberi angka)
        const best = pts.reduce((b, p, i) => (p.detik < pts[b].detik ? i : b), 0);
        // Label di titik paling kiri/kanan diratakan ke dalam supaya tidak menabrak sumbu
        const anchor = pts.length > 1 && best === 0 ? 'start' : (pts.length > 1 && best === pts.length - 1 ? 'end' : 'middle');
        const dx = anchor === 'start' ? -6 : (anchor === 'end' ? 6 : 0);
        // Waktu terbaik = titik paling bawah, jadi labelnya ditaruh di BAWAH titik
        // supaya tidak tertimpa garis yang naik ke kiri/kanan.
        el('text', { x: x(best) + dx, y: y(pts[best].detik) + 22, 'text-anchor': anchor, class: 'best-label' },
            'Terbaik ' + pts[best].waktu);

        // Garis bantu vertikal saat hover + titik data
        const cross = el('line', { y1: M.top, y2: M.top + ih, class: 'crosshair', visibility: 'hidden' });
        const dots = pts.map((p, i) => el('circle', { cx: x(i), cy: y(p.detik), r: 5, class: 'dot' }));

        // Area hover selebar grafik: tooltip mengikuti titik terdekat dari kursor
        const hit = el('rect', { x: M.left - 20, y: M.top, width: iw + 40, height: ih, fill: 'transparent' });
        const show = evt => {
            const r = svg.getBoundingClientRect();
            const mx = (evt.clientX - r.left) * (W / r.width);
            let i = 0;
            pts.forEach((p, j) => { if (Math.abs(x(j) - mx) < Math.abs(x(i) - mx)) i = j; });
            const p = pts[i];
            dots.forEach((d, j) => d.classList.toggle('active', j === i));
            cross.setAttribute('x1', x(i)); cross.setAttribute('x2', x(i)); cross.setAttribute('visibility', 'visible');
            tip.innerHTML = '<strong>' + p.waktu + '</strong><br>' + p.nama + '<br>' + (p.tanggal || '') +
                ' · KU ' + (p.ku || '-') + (p.rank ? ' · peringkat ' + p.rank : '');
            tip.style.display = 'block';
            const px = x(i) * r.width / W, py = y(p.detik) * r.height / H + svg.offsetTop;
            tip.style.left = Math.min(Math.max(px - tip.offsetWidth / 2, 0), box.clientWidth - tip.offsetWidth) + 'px';
            tip.style.top = (py - tip.offsetHeight - 14) + 'px';
        };
        hit.addEventListener('mousemove', show);
        hit.addEventListener('touchstart', e => show(e.touches[0]), { passive: true });
        hit.addEventListener('mouseleave', () => {
            tip.style.display = 'none'; cross.setAttribute('visibility', 'hidden');
            dots.forEach(d => d.classList.remove('active'));
        });
    }

    // Tombol gaya: ganti isi grafik
    document.querySelectorAll('#gayaButtons button').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('#gayaButtons button').forEach(b => {
                b.classList.toggle('btn-primary', b === btn);
                b.classList.toggle('btn-outline-primary', b !== btn);
            });
            draw(btn.dataset.gaya);
        });
    });
    draw(Object.keys(DATA)[0]);
})();
</script>
@endif
@endpush
