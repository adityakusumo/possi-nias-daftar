@extends('layouts.app')
@section('title', 'Update / Perpanjang NIAS')

@section('content')
    <div class="card page-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="bi bi-arrow-repeat me-2"></i>Form Update / Perpanjang NIAS</h5>
            <a href="{{ route('nias.index') }}" class="btn btn-light btn-sm">
                <i class="bi bi-arrow-left me-1"></i>Kembali
            </a>
        </div>

        <div class="card-body p-4">
            <div class="alert alert-info small mb-4">
                <i class="bi bi-info-circle me-2"></i>Fitur ini digunakan untuk memperbarui data atlet atau memperpanjang
                masa berlaku NIAS yang akan/sudah habis.
                Data yang disubmit akan masuk ke daftar atlet dengan keterangan <strong>UPDATE / PERPANJANG</strong>.
            </div>

            @if($errors->any())
                <div class="alert alert-danger small mb-3">
                    <i class="bi bi-exclamation-triangle me-2"></i><strong>Mohon perbaiki kesalahan berikut:</strong>
                    <ul class="mb-0 mt-1">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('nias.store') }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="is_update" value="1">

                <div class="row g-3">

                    {{-- 1. Tipe Update --}}
                    <div class="col-md-12">
                        <label class="form-label fw-bold">Tipe Update <span class="text-danger">*</span></label>
                        <select name="tipe_update" id="tipe_update" class="form-select border-primary" required>
                            <option value="" selected disabled>— Pilih Tipe Update —</option>
                            <option value="perpanjangan">Perpanjangan (Club dan Domisili tidak berubah)</option>
                            <option value="update_club">Pindah Club</option>
                            <option value="update_domisili">Pindah Domisili (KK)</option>
                            <option value="update_all">Pindah Club dan Domisili</option>
                        </select>
                        <div class="invalid-feedback">Silakan pilih tipe update terlebih dahulu.</div>
                    </div>

                    {{-- No NIAS Jatim — wajib pilih dari data existing, tidak boleh manual --}}
                    <div class="col-md-4">
                        <label class="form-label">
                            No NIAS Jatim <span class="text-danger">*</span>
                        </label>
                        <select name="NONIAS" id="NONIAS" class="form-select select2-nonias" required>
                            <option value="">— Pilih No NIAS —</option>
                            {{-- Grup: hanya club sendiri (dipakai saat perpanjangan / pindah domisili) --}}
                            @foreach($existingNiasMyClub as $en)
                                <option value="{{ $en->NONIAS }}" class="opt-myclub" data-nama="{{ $en->NAMA }}"
                                    data-gender="{{ $en->GENDER }}" data-tptlahir="{{ $en->TPTLAHIR }}"
                                    data-tgllahir="{{ $en->TGLLAHIR ? \Carbon\Carbon::parse($en->TGLLAHIR)->format('Y-m-d') : '' }}"
                                    data-expired="{{ $en->EXPIRED ? \Carbon\Carbon::parse($en->EXPIRED)->format('Y-m-d') : '' }}"
                                    {{ old('NONIAS') == $en->NONIAS ? 'selected' : '' }}>
                                    {{ $en->NONIAS }} — {{ $en->NAMA }}
                                </option>
                            @endforeach
                            {{-- Grup: semua club lain (hanya tampil saat pindah club / pindah club & domisili) --}}
                            @foreach($existingNias->whereNotIn('NONIAS', $existingNiasMyClub->pluck('NONIAS')) as $en)
                                <option value="{{ $en->NONIAS }}" class="opt-otherclub" style="display:none"
                                    data-nama="{{ $en->NAMA }}" data-gender="{{ $en->GENDER }}"
                                    data-tptlahir="{{ $en->TPTLAHIR }}"
                                    data-tgllahir="{{ $en->TGLLAHIR ? \Carbon\Carbon::parse($en->TGLLAHIR)->format('Y-m-d') : '' }}"
                                    data-expired="{{ $en->EXPIRED ? \Carbon\Carbon::parse($en->EXPIRED)->format('Y-m-d') : '' }}"
                                    {{ old('NONIAS') == $en->NONIAS ? 'selected' : '' }}>
                                    {{ $en->NONIAS }} — {{ $en->NAMA }}
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text">Pilih No NIAS dari data existing. Nama, gender, dan TTL akan terisi otomatis.
                        </div>
                        {{-- Pesan blokir perpanjangan dini (mode Perpanjangan) --}}
                        <div id="perpanjang_hint" class="form-text text-danger fw-semibold" style="display:none;"></div>
                    </div>

                    {{-- Nama & TTL --}}
                    <div class="col-md-6">
                        <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                        <select name="NAMA" id="NAMA" class="form-select select2-nama" required>
                            <option value="">— Pilih atau ketik nama —</option>
                            {{-- Grup: hanya club sendiri --}}
                            @foreach($existingNamesMyClub as $nm)
                                <option value="{{ $nm }}" class="opt-myclub" {{ old('NAMA') == $nm ? 'selected' : '' }}>
                                    {{ $nm }}
                                </option>
                            @endforeach
                            {{-- Grup: semua club lain (hanya tampil saat pindah club / pindah club & domisili) --}}
                            @foreach(array_diff($existingNames, $existingNamesMyClub) as $nm)
                                <option value="{{ $nm }}" class="opt-otherclub" style="display:none" {{ old('NAMA') == $nm ? 'selected' : '' }}>
                                    {{ $nm }}
                                </option>
                            @endforeach
                            {{-- Jika old('NAMA') tidak ada di list sama sekali (ketik manual) --}}
                            @if(old('NAMA') && !in_array(old('NAMA'), $existingNames))
                                <option value="{{ old('NAMA') }}" selected>{{ old('NAMA') }}</option>
                            @endif
                        </select>
                        <div class="form-text text-muted small">
                            <i class="bi bi-info-circle me-1"></i>
                            Pilih dari daftar atau ketik nama baru jika belum terdaftar.
                        </div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Tempat Lahir <span class="text-danger">*</span></label>
                        <input type="text" name="TEMPATLAHIR" class="form-control text-uppercase"
                            value="{{ old('TEMPATLAHIR') }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Tanggal Lahir <span class="text-danger">*</span></label>
                        <input type="date" name="TGLLAHIR" class="form-control" value="{{ old('TGLLAHIR') }}" required>
                    </div>

                    {{-- Gender & Club --}}
                    <div class="col-md-3">
                        <label class="form-label">Jenis Kelamin <span class="text-danger">*</span></label>
                        <select name="GENDER" class="form-select" required>
                            <option value="L" {{ old('GENDER') === 'L' ? 'selected' : '' }}>Laki-laki</option>
                            <option value="P" {{ old('GENDER') === 'P' ? 'selected' : '' }}>Perempuan</option>
                        </select>
                    </div>
                    <div class="col-md-9">
                        <label class="form-label">Club Terkini</label>
                        <input type="text" name="NAMACLUB" class="form-control bg-light" value="{{ $userClub }}" readonly>
                        <div class="form-text">Otomatis mengikuti club akun pelatih.</div>
                    </div>

                    {{-- Domisili KK — hanya tampil saat update_domisili / update_all --}}
                    <div class="col-12" id="wrapper_domisili" style="display:none;">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label" id="label_jenisdom">
                                    Jenis Wilayah (KK) <span class="text-danger">*</span>
                                </label>
                                <select name="JENISDOM" id="JENISDOM" class="form-select">
                                    <option value="">— Pilih Jenis —</option>
                                    <option value="KOTA" {{ old('JENISDOM') === 'KOTA' ? 'selected' : '' }}>KOTA</option>
                                    <option value="KAB" {{ old('JENISDOM') === 'KAB' ? 'selected' : '' }}>KABUPATEN</option>
                                </select>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label" id="label_kotadom">
                                    Nama Kota/Kab (KK) <span class="text-danger">*</span>
                                </label>
                                <select name="NAMAKOTADOM" id="NAMAKOTADOM" class="form-select select2">
                                    <option value="">— Pilih Kota/Kab —</option>
                                    @foreach($domisilis as $d)
                                        <option value="{{ $d }}" {{ old('NAMAKOTADOM') === $d ? 'selected' : '' }}>
                                            {{ $d }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            {{-- Radio: Mutasi dari luar Jatim --}}
                            <div class="col-12" id="wrapper_mutasi_luar_jatim">
                                <label class="form-label fw-semibold">
                                    Mutasi dari luar Jawa Timur?
                                    <span class="text-danger">*</span>
                                </label>
                                <div class="d-flex gap-4">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="mutasi_luar_jatim" id="mutasi_ya"
                                            value="ya" {{ old('mutasi_luar_jatim') === 'ya' ? 'checked' : '' }} required>
                                        <label class="form-check-label" for="mutasi_ya">Ya</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="mutasi_luar_jatim"
                                            id="mutasi_tidak" value="tidak" {{ old('mutasi_luar_jatim', 'tidak') === 'tidak' ? 'checked' : '' }}>
                                        <label class="form-check-label" for="mutasi_tidak">Tidak</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Upload Dokumen --}}
                    <div class="col-12 mt-2">
                        <h6 class="border-bottom pb-2">
                            <i class="bi bi-file-earmark-arrow-up me-2"></i>Upload Dokumen Pendukung
                        </h6>
                    </div>

                    {{-- Foto (Wajib) --}}
                    <div class="col-md-4">
                        <label class="form-label">File Foto <span class="text-danger">*</span></label>
                        <input type="file" name="file_foto" class="form-control" accept=".jpg,.jpeg,.png" required>
                        <div class="form-text">Format: JPG/PNG, Maks: 5MB</div>
                    </div>

                    {{-- Kartu Keluarga (conditional: update_domisili / update_all) --}}
                    <div class="col-md-4" id="wrapper_file_kk" style="display:none;">
                        <label class="form-label">File Kartu Keluarga <span class="text-danger">*</span></label>
                        <input type="file" name="file_kk" id="file_kk" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
                        <div class="form-text text-danger fw-bold">Wajib untuk update Domisili</div>
                    </div>

                    {{-- SK Mutasi (conditional: update_club / update_all) --}}
                    <div class="col-md-4" id="wrapper_file_sk_mutasi" style="display:none;">
                        <label class="form-label">File SK Mutasi <span class="text-danger">*</span></label>
                        <input type="file" name="file_sk_mutasi" id="file_sk_mutasi" class="form-control"
                            accept=".pdf,.jpg,.jpeg,.png">
                        <div class="form-text text-danger fw-bold">Wajib untuk update Club</div>
                    </div>

                    {{-- Estimasi Masa Berlaku --}}
                    <div class="col-12">
                        <div class="p-3 border rounded bg-light">
                            <div class="row align-items-center">
                                <div class="col-sm-6 text-muted small">
                                    <i class="bi bi-calendar-check me-1"></i>Estimasi Masa Berlaku Baru:
                                </div>
                                <div class="col-sm-6 text-end">
                                    <strong class="text-primary fs-5">{{ $expiredDate->format('d F Y') }}</strong>
                                    <input type="hidden" name="EXPIRED" value="{{ $expiredDate->format('Y-m-d') }}">
                                    <input type="hidden" name="TGLDAFTAR" value="{{ \App\Support\Wib::now()->format('Y-m-d') }}">
                                </div>
                            </div>
                        </div>
                    </div>

                </div>{{-- end .row --}}

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('nias.index') }}" class="btn btn-outline-secondary px-4">
                        <i class="bi bi-x-circle me-1"></i>Batal
                    </a>
                    <button type="submit" id="btn_submit" class="btn btn-primary px-4">
                        <i class="bi bi-arrow-repeat me-1"></i>Proses Update
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        $(function () {
            $('.select2').select2({ theme: 'bootstrap-5', width: '100%' });

            // ── Filter Nama Kota/Kab berdasarkan Jenis Wilayah (KK) ──
            let jenisDomFilter = $('#JENISDOM').val() || '';
            function makeKotaDomMatcher() {
                return function (params, data) {
                    if (jenisDomFilter) {
                        const v = String(data.id || '').toUpperCase();
                        const match = jenisDomFilter === 'KOTA'
                            ? v.indexOf('KOTA') > -1
                            : v.indexOf('KAB.') > -1;
                        if (!match) return null;
                    }
                    if (!params.term || params.term.trim() === '') return data;
                    if (data.text.toUpperCase().indexOf(params.term.toUpperCase()) > -1) return data;
                    return null;
                };
            }
            // Re-init NAMAKOTADOM dengan matcher filter
            if ($('#NAMAKOTADOM').hasClass('select2-hidden-accessible')) {
                $('#NAMAKOTADOM').select2('destroy');
            }
            $('#NAMAKOTADOM').select2({
                theme: 'bootstrap-5',
                width: '100%',
                matcher: makeKotaDomMatcher(),
            });
            $('#JENISDOM').on('change', function () {
                jenisDomFilter = $(this).val() || '';
                const $kd = $('#NAMAKOTADOM');
                const cur = $kd.val();
                if (cur && jenisDomFilter) {
                    const v = cur.toUpperCase();
                    const ok = jenisDomFilter === 'KOTA' ? v.indexOf('KOTA') > -1 : v.indexOf('KAB.') > -1;
                    if (!ok) $kd.val('').trigger('change');
                }
            });

            const userClub = '{{ $userClub }}';

            // Matcher: filter option berdasarkan class yg aktif
            function makeNoniasMatcher(filterByClub) {
                return function (params, data) {
                    // Jika tidak ada search term, filter berdasarkan class
                    const $el = $(data.element);
                    if (filterByClub && $el.hasClass('opt-otherclub')) {
                        return null; // sembunyikan
                    }
                    // Apply search term jika ada
                    if (!params.term || params.term.trim() === '') return data;
                    if (data.text.toUpperCase().indexOf(params.term.toUpperCase()) > -1) return data;
                    return null;
                };
            }

            function initNoniasSelect2(filterByClub) {
                if ($('#NONIAS').hasClass('select2-hidden-accessible')) {
                    $('#NONIAS').select2('destroy');
                }
                $('#NONIAS').select2({
                    theme: 'bootstrap-5',
                    width: '100%',
                    placeholder: '— Pilih No NIAS —',
                    allowClear: true,
                    matcher: makeNoniasMatcher(filterByClub),
                });
                bindNoniasChange();
            }

            function initNamaSelect2(filterByClub) {
                if ($('#NAMA').hasClass('select2-hidden-accessible')) {
                    $('#NAMA').select2('destroy');
                }
                $('#NAMA').select2({
                    theme: 'bootstrap-5',
                    width: '100%',
                    placeholder: '— Pilih atau ketik nama —',
                    allowClear: true,
                    tags: true,
                    matcher: makeNoniasMatcher(filterByClub), // pakai matcher yang sama
                    createTag: function (params) {
                        const term = $.trim(params.term).toUpperCase();
                        if (!term) return null;
                        return { id: term, text: term, newTag: true };
                    },
                    language: {
                        noResults: function () { return 'Ketik nama baru jika belum terdaftar'; }
                    }
                });
            }

            // ══ Guard Perpanjangan Dini (hanya mode perpanjangan; mode mutasi dilewati) ══
            // Ambang blokir diambil dari konstanta controller agar sama dengan validasi server.
            const PERPANJANG_EARLY_DAYS = {{ \App\Http\Controllers\NiasController::PERPANJANG_EARLY_DAYS }};
            const BULAN_NAMES = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
            let perpanjangBlocked = false;

            function fmtTanggal(ymd) {
                if (!ymd) return '';
                const [y, m, d] = ymd.split('-').map(Number);
                return d + ' ' + (BULAN_NAMES[m - 1] || m) + ' ' + y;
            }

            // Sisa hari masa berlaku (0 = habis hari ini, negatif = sudah habis)
            function daysLeft(expiredYmd) {
                if (!expiredYmd) return null;
                const [y, m, d] = expiredYmd.split('-').map(Number);
                const expUtc = Date.UTC(y, m - 1, d);
                const now = new Date();
                const todayUtc = Date.UTC(now.getFullYear(), now.getMonth(), now.getDate());
                return Math.round((expUtc - todayUtc) / 86400000);
            }

            function resetPerpanjangGuard() {
                perpanjangBlocked = false;
                $('#perpanjang_hint').hide().text('');
                $('#btn_submit').prop('disabled', false);
            }

            function runPerpanjangGuard($selected) {
                // Mode selain perpanjangan (pindah club/domisili = mutasi) → tanpa cek
                if ($('#tipe_update').val() !== 'perpanjangan') {
                    resetPerpanjangGuard();
                    return;
                }
                const expired = $selected.data('expired');
                if (!expired) {
                    resetPerpanjangGuard();
                    return;
                }

                const remaining = daysLeft(expired);
                if (remaining === null) {
                    resetPerpanjangGuard();
                    return;
                }

                const nama = $selected.data('nama') || 'Atlet ini';

                if (remaining > PERPANJANG_EARLY_DAYS) {
                    // Masih aktif lama → blokir perpanjangan dini
                    perpanjangBlocked = true;
                    $('#perpanjang_hint')
                        .text('NIAS atlet masih aktif sampai ' + fmtTanggal(expired) +
                              ' (sisa ±' + remaining + ' hari). Perpanjangan diblokir: ajukan paling cepat ' +
                              PERPANJANG_EARLY_DAYS + ' hari sebelum masa berlaku habis, atau pilih tipe update lain (mutasi).')
                        .show();
                    $('#btn_submit').prop('disabled', true);
                    Swal.fire({
                        title: 'NIAS Masih Aktif — Perpanjangan Diblokir',
                        html: 'NIAS <strong>' + nama + '</strong> masih aktif sampai <strong>' +
                            fmtTanggal(expired) + '</strong> (sisa ±' + remaining + ' hari).<br><br>' +
                            'Untuk mencegah perpanjangan yang tidak perlu, pengajuan perpanjangan baru bisa dilakukan ' +
                            'paling cepat <strong>' + PERPANJANG_EARLY_DAYS + ' hari</strong> sebelum masa berlaku habis.' +
                            '<br>Pilih atlet lain, atau gunakan tipe <em>Pindah Club / Pindah Domisili</em> bila tujuannya mutasi.',
                        icon: 'warning',
                        confirmButtonColor: '#fd7e14',
                        confirmButtonText: 'Mengerti',
                    });
                    return;
                }

                if (remaining >= 0) {
                    // Masih aktif tapi sudah di ambang habis (≤ buffer) → peringatan, boleh lanjut
                    resetPerpanjangGuard();
                    Swal.fire({
                        title: 'NIAS Hampir Habis',
                        html: 'NIAS <strong>' + nama + '</strong> masih aktif sampai <strong>' +
                            fmtTanggal(expired) + '</strong> (sisa ±' + remaining + ' hari).<br>' +
                            'Anda tetap dapat mengajukan perpanjangan sekarang.',
                        icon: 'info',
                        confirmButtonColor: '#0d6efd',
                        confirmButtonText: 'Lanjutkan',
                    });
                    return;
                }

                // Sudah habis masa berlaku → normal, tanpa peringatan
                resetPerpanjangGuard();
            }

            function bindNoniasChange() {
                $('#NONIAS').off('change.autofill').on('change.autofill', function () {
                    const selected = $(this).find('option:selected');
                    if (!selected.val()) {
                        resetPerpanjangGuard();
                        return;
                    }

                    const nama = selected.data('nama') || '';
                    const gender = selected.data('gender') || '';
                    const tptlahir = selected.data('tptlahir') || '';
                    const tgllahir = selected.data('tgllahir') || '';

                    const namaSelect = $('#NAMA');
                    if (namaSelect.find("option[value='" + nama + "']").length === 0) {
                        namaSelect.append(new Option(nama, nama, true, true)).trigger('change');
                    } else {
                        namaSelect.val(nama).trigger('change');
                    }

                    const genderMapped = (['PA', 'L'].includes(gender.toUpperCase())) ? 'L' : 'P';
                    $('select[name="GENDER"]').val(genderMapped).trigger('change');
                    $('input[name="TEMPATLAHIR"]').val(tptlahir.toUpperCase());
                    $('input[name="TGLLAHIR"]').val(tgllahir);

                    // Cek masa berlaku — mode perpanjangan (mode mutasi otomatis dilewati)
                    runPerpanjangGuard(selected);
                });
            }

            $('#NAMA').on('select2:open', function () {
                setTimeout(function () {
                    $('.select2-search__field').on('input', function () {
                        this.value = this.value.toUpperCase();
                    });
                }, 100);
            });

            $('input[name="TEMPATLAHIR"]').on('input', function () {
                this.value = this.value.toUpperCase();
            });

            function applyTipe(tipe) {
                // Ganti tipe → reset status blokir perpanjangan dini
                resetPerpanjangGuard();

                const domisiliRequired = (tipe === 'update_domisili' || tipe === 'update_all');
                const clubRequired = (tipe === 'update_club' || tipe === 'update_all');
                const filterByClub = (tipe === 'perpanjangan' || tipe === 'update_domisili');

                // Reinit Select2 dengan matcher baru sesuai tipe
                initNoniasSelect2(filterByClub);
                initNamaSelect2(filterByClub);

                // Reset pilihan
                $('#NONIAS').val('').trigger('change');
                $('#NAMA').val('').trigger('change');

                if (domisiliRequired) {
                    $('#wrapper_domisili').show();
                    $('#JENISDOM, #NAMAKOTADOM').prop('required', true);
                    $('input[name="mutasi_luar_jatim"]').prop('required', true);
                } else {
                    $('#wrapper_domisili').hide();
                    jenisDomFilter = '';
                    $('#JENISDOM').val('');
                    $('#NAMAKOTADOM').val('').trigger('change');
                    $('#JENISDOM, #NAMAKOTADOM').prop('required', false);
                    $('input[name="mutasi_luar_jatim"]').prop('required', false).prop('checked', false);
                    $('#mutasi_tidak').prop('checked', true);
                }

                $('#wrapper_file_kk').toggle(domisiliRequired);
                $('#file_kk').prop('required', domisiliRequired).val('');
                $('#wrapper_file_sk_mutasi').toggle(clubRequired);
                $('#file_sk_mutasi').prop('required', clubRequired).val('');

                // Update label domisili — tambahkan "(KK Terbaru)" saat domisili dipindah
                const domisiliSuffix = domisiliRequired ? ' (KK Terbaru)' : ' (KK)';
                $('#label_jenisdom').html('Jenis Wilayah' + domisiliSuffix + ' <span class="text-danger">*</span>');
                $('#label_kotadom').html('Nama Kota/Kab' + domisiliSuffix + ' <span class="text-danger">*</span>');
            }

            // Load awal — tidak ada yang terpilih, sembunyikan semua conditional field
            applyTipe('');

            $('#tipe_update').on('change', function () {
                applyTipe($(this).val());
            });

            $('form').on('submit', function (e) {
                e.preventDefault();
                const form = this;

                // Validasi tipe update wajib dipilih
                const tipe = $('#tipe_update').val();
                if (!tipe) {
                    $('#tipe_update').addClass('is-invalid').focus();
                    Swal.fire({
                        title: 'Tipe Update Belum Dipilih',
                        text: 'Silakan pilih tipe update terlebih dahulu sebelum melanjutkan.',
                        icon: 'warning',
                        confirmButtonColor: '#0d6efd',
                        confirmButtonText: 'Pilih Sekarang',
                    });
                    return;
                }
                $('#tipe_update').removeClass('is-invalid');

                // Pengaman kedua: jangan proses bila perpanjangan dini masih terblokir
                if (perpanjangBlocked) {
                    Swal.fire({
                        title: 'Perpanjangan Diblokir',
                        html: 'NIAS atlet yang dipilih masih aktif. Pilih atlet lain, atau gunakan tipe ' +
                            '<em>Pindah Club / Pindah Domisili</em> bila tujuannya mutasi.',
                        icon: 'warning',
                        confirmButtonColor: '#fd7e14',
                        confirmButtonText: 'Mengerti',
                    });
                    return;
                }

                Swal.fire({
                    title: 'Konfirmasi Update',
                    text: 'Apakah data yang diisi sudah benar?',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#0d6efd',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Ya, Proses!',
                    cancelButtonText: 'Cek Lagi',
                }).then((result) => {
                    if (result.isConfirmed) {
                        $('#btn_submit').prop('disabled', true).html(
                            '<span class="spinner-border spinner-border-sm me-1"></span>Memproses...'
                        );
                        form.submit();
                    }
                });
            });
        });
    </script>

    @if(session('success'))
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                Swal.fire({
                    title: 'Berhasil!',
                    text: '{{ addslashes(session("success")) }}',
                    icon: 'success',
                    confirmButtonColor: '#0d6efd',
                    confirmButtonText: 'OK',
                });
            });
        </script>
    @endif

    @if(session('error'))
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                Swal.fire({
                    title: 'Gagal!',
                    text: '{{ addslashes(session("error")) }}',
                    icon: 'error',
                    confirmButtonColor: '#d33',
                    confirmButtonText: 'Tutup',
                });
            });
        </script>
    @endif
@endpush