<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Kontingen;
use App\Models\LombaUser;
use App\Models\PesertaAtlet;
use App\Models\A3Entry;
use App\Models\PesertaEmail;
use App\Models\MstPeserta;
use App\Models\MstKu;
use App\Models\NolombaAktif;
use App\Models\MstEvent;
use App\Models\MstBiayaExtra;
use App\Models\MstDeposit;
use App\Models\MstDenda;
use App\Models\KwtDaftarDeposit;
use App\Models\Kompetisi;
use App\Mail\FormA3Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class LombaController extends Controller
{
    // ── Helper: get current user (NIAS or Lomba) and its ID key ─
    private function resolveUser(): ?array
    {
        if (session()->has('lomba_user_id')) {
            $lombaUser = LombaUser::find(session('lomba_user_id'));
            if ($lombaUser) {
                return [
                    'user'    => $lombaUser,
                    'id_col'  => 'lomba_user_id',
                    'user_id' => $lombaUser->id,
                ];
            }
        }
        if (auth()->check()) {
            return [
                'user'    => auth()->user(),
                'id_col'  => 'user_id',
                'user_id' => auth()->id(),
            ];
        }
        return null;
    }

    private function buildAsal($kontingen): string
    {
        if ($kontingen->jns_kompetisi === 'C') {
            return strtoupper(trim($kontingen->nama_kontingen));
        } elseif ($kontingen->jns_kompetisi === 'P') {
            return strtoupper(trim($kontingen->provinsi));
        }
        $jenis = trim($kontingen->jenis_wilayah);
        $kota = trim($kontingen->nama_wilayah);
        $sep = (strtoupper($jenis) === 'KAB') ? '. ' : ' ';
        return strtoupper($jenis . $sep . $kota);
    }

    private function buildNamaClub($kontingen): string
    {
        // NAMACLUB = same as ASAL in VB6
        return $this->buildAsal($kontingen);
    }

    private function getJenisDom($kontingen): string
    {
        if ($kontingen->jns_kompetisi === 'P') return 'PROP';
        if ($kontingen->jns_kompetisi === 'C') return strtoupper(trim($kontingen->jenis_wilayah ?? 'KOTA'));
        return strtoupper(trim($kontingen->jenis_wilayah ?? 'KOTA'));
    }

    private function getKotaDom($kontingen): string
    {
        if ($kontingen->jns_kompetisi === 'P') return strtoupper(trim($kontingen->provinsi));
        return strtoupper(trim($kontingen->nama_wilayah ?? $kontingen->provinsi));
    }

    // ── Sync kontingens → MstPeserta ────────────────────────────
    private function syncToMstPeserta($kontingen)
    {
        $asal = $this->buildAsal($kontingen);
        $namaClub = $this->buildNamaClub($kontingen);
        $jenisDom = $this->getJenisDom($kontingen);
        $namaKotaDom = $this->getKotaDom($kontingen);

        MstPeserta::updateOrCreate(
            ['ASAL' => $asal],
            [
                'NAMACLUB'     => $namaClub,
                'JENISDOM'     => $jenisDom,
                'NAMAKOTADOM'  => $namaKotaDom,
                'NAMAPROPDOM'  => strtoupper(trim($kontingen->provinsi)),
                'NAMANEGDOM'   => 'INDONESIA',
                'email'        => $kontingen->email ?? null,
            ]
        );
    }

    // ── KU calculation from birth date ──────────────────────────
    private function calculateKu($tglLahir)
    {
        $kuList = MstKu::all();
        foreach ($kuList as $ku) {
            $lahir = \Carbon\Carbon::parse($tglLahir);
            $mulai = $ku->LAHIRMULAI ? \Carbon\Carbon::parse($ku->LAHIRMULAI) : null;
            $sampai = $ku->LAHIRSAMPAI ? \Carbon\Carbon::parse($ku->LAHIRSAMPAI) : null;
            if ($mulai && $sampai && $lahir->between($mulai, $sampai)) {
                return $ku->KU;
            }
        }
        return null;
    }

    // ── Nomor lomba definitions (mirror VB6 frmA3Panitia) ─────────
    // [kolom prefix di tabel A3, jarak yg tersimpan di A3, template GAYA]
    // Kolom estafet menyimpan jarak TOTAL (ESTMON200 = 4 x 50 m), jadi
    // nama gaya estafet memakai jarak per-leg (jarak / 4).
    public const PERORANGAN_STYLES = [
        ['MON', [50, 100, 200, 400, 800, 1500], '%d m Surface'],
        ['SUB', [50, 100, 200, 400], '%d m Bifin'],
        ['APN', [50], '%d m Apnea'],
        ['IMM', [100, 400, 800], '%d m Immersion'],
    ];
    public const ESTAFET_STYLES = [
        ['ESTMON',  [200, 400, 800], '4 x %d m Estafet Surface'],
        ['ESTSUB',  [200, 400],      '4 x %d m Estafet Bifin'],
        ['ESTMONM', [200, 400],      '4 x %d m Estafet Surface Mix'],
        ['ESTSUBM', [200, 400],      '4 x %d m Estafet Bifin Mix'],
    ];

    private array $kickBifinCache = [];

    // VB6 PublicModule.IsApneaReplacedByKickBifin: untuk KU E/F, "50 m Apnea"
    // ditampilkan sebagai "50 m Kick Bifin" bila tSyaratPrestasi KU tsb punya
    // "50 M KICK BIFIN" tetapi tidak punya "50 M APNEA".
    private function isApneaReplacedByKickBifin(?string $ku): bool
    {
        $ku = strtoupper(trim((string) $ku));
        if (!in_array($ku, ['E', 'F'], true)) {
            return false;
        }
        return $this->kickBifinCache[$ku] ??= (
            DB::table('tSyaratPrestasi')->where('KU', $ku)
                ->whereRaw('UPPER(TRIM(GAYA)) = ?', ['50 M KICK BIFIN'])->exists()
            && !DB::table('tSyaratPrestasi')->where('KU', $ku)
                ->whereRaw('UPPER(TRIM(GAYA)) = ?', ['50 M APNEA'])->exists()
        );
    }

    private function gayaLabel(string $prefix, int $dist, string $template, ?string $ku): string
    {
        if (str_starts_with($prefix, 'EST')) {
            return sprintf($template, intdiv($dist, 4));
        }
        if ($prefix === 'APN' && $this->isApneaReplacedByKickBifin($ku)) {
            return sprintf('%d m Kick Bifin', $dist);
        }
        return sprintf($template, $dist);
    }

    // ── Index ─────────────────────────────────────────────────────
    public function index()
    {
        $resolved = $this->resolveUser();
        $userName = null;
        $userClub = null;
        $userEmail = null;

        if ($resolved) {
            if ($resolved['id_col'] === 'lomba_user_id') {
                $lu = \App\Models\LombaUser::find($resolved['user_id']);
                if ($lu) {
                    $userName = $lu->nama;
                    $userEmail = $lu->email;
                    // Try to get club from kontingen
                    $kontingen = \App\Models\Kontingen::where('lomba_user_id', $lu->id)->first();
                    if ($kontingen) $userClub = $kontingen->nama_kontingen;
                }
            } else {
                $user = auth()->user();
                if ($user) {
                    $userName = $user->nama;
                    $userClub = $user->namaclub;
                    $userEmail = $user->email;
                }
            }
        }

        return view('lomba.index', compact('userName', 'userClub', 'userEmail'));
    }

    // ── Form A1 (Entri Kontingen) ─────────────────────────────────
    public function formA1()
    {
        $resolved = $this->resolveUser();
        if (!$resolved) {
            return redirect()->route('lomba.login')->with('error', 'Silakan login dulu.');
        }
        $kontingen = Kontingen::where($resolved['id_col'], $resolved['user_id'])->first();
        $isKontingenSaved = $kontingen ? true : false;

        // Antar Kota / Antar Provinsi / Antar Club: provinsi + kota/kab se-Indonesia
        $wilayah = \App\Support\Wilayah::kotaPerProvinsi();

        // Antar Club yang domisilinya belum diisi: isi awal dari kota club di NIAS
        $prefillClub = null;
        if ($kontingen && $kontingen->jns_kompetisi === 'C' && !$kontingen->jenis_wilayah && $kontingen->nama_kontingen) {
            $club = DB::table('NIAS')
                ->whereRaw('UPPER(TRIM(NAMACLUB)) = ?', [strtoupper(trim($kontingen->nama_kontingen))])
                ->whereNotNull('NAMAKOTA')->where('NAMAKOTA', '!=', '')
                ->select('JENIS', 'NAMAKOTA')
                ->first();
            if ($club) {
                $jenis = strtoupper(trim($club->JENIS));
                $nama  = strtoupper(trim($club->NAMAKOTA));
                // Provinsi: JAWA TIMUR dulu (NIAS Jatim), lalu provinsi lain yang punya kota itu
                $provs = array_keys($wilayah);
                usort($provs, fn ($x, $y) => ($y === 'JAWA TIMUR') <=> ($x === 'JAWA TIMUR'));
                foreach ($provs as $prov) {
                    if (\App\Support\Wilayah::valid($prov, $jenis, $nama)) {
                        $prefillClub = ['provinsi' => $prov, 'jenis' => $jenis, 'nama' => $nama];
                        break;
                    }
                }
            }
        }

        return view('lomba.form_a1_kontingen', compact('kontingen', 'isKontingenSaved', 'prefillClub', 'wilayah'));
    }

    // ── Form Nama Atlet ───────────────────────────────────────────
    public function formA1NamaAtlet()
    {
        $resolved = $this->resolveUser();
        if (!$resolved) {
            return redirect()->route('lomba.login')->with('error', 'Silakan login dulu.');
        }
        $kontingen = Kontingen::where($resolved['id_col'], $resolved['user_id'])->first();
        if (!$kontingen) {
            return redirect()->route('lomba.form_a1')->with('error', 'Isi data kontingen dulu.');
        }
        $asal = $this->buildAsal($kontingen);
        $atletList = PesertaAtlet::where('ASAL', $asal)->orderBy('NAMAATLET', 'asc')->get();
        $kuList = MstKu::all();
        $kompetisi = Kompetisi::first();

        // NIAS athletes filtered by kompetisi type (including expired, for table display)
        $niasQuery = DB::table('NIAS')
            ->whereNotNull('NAMA')
            ->where('NAMA', '!=', '')
            ->select('NAMA', 'GENDER', 'TGLLAHIR', 'NONIAS', 'EXPIRED', 'NAMACLUB', 'JENISDOM', 'NAMAKOTADOM', 'NAMAPROPDOM');

        if ($kontingen->jns_kompetisi === 'C') {
            $niasQuery->whereRaw('UPPER(TRIM(NAMACLUB)) = ?', [strtoupper(trim($kontingen->nama_kontingen))]);
        } elseif ($kontingen->jns_kompetisi === 'K') {
            $niasQuery->whereRaw('UPPER(TRIM(JENISDOM)) = ?', [strtoupper(trim($kontingen->jenis_wilayah))])
                      ->whereRaw('UPPER(TRIM(NAMAKOTADOM)) = ?', [strtoupper(trim($kontingen->nama_wilayah))]);
        } elseif ($kontingen->jns_kompetisi === 'P') {
            $niasQuery->whereRaw('UPPER(TRIM(NAMAPROPDOM)) = ?', [strtoupper(trim($kontingen->provinsi))]);
        }

        $allNiasAtlets = $niasQuery->distinct()
            ->orderBy('NAMA')
            ->get()
            ->unique('NAMA')
            ->values()
            ->map(function ($a) {
                $a->is_expired = $a->EXPIRED
                    && $a->EXPIRED !== '0000-00-00'
                    && \Carbon\Carbon::parse($a->EXPIRED)->isBefore(\App\Support\Wib::today()); // hari ini menurut WIB
                return $a;
            });

        // Datalist: only active (non-expired) athletes
        $niasAtlets = $allNiasAtlets->reject(fn($a) => $a->is_expired);

        return view('lomba.form_a1_namaatlet', compact('kontingen', 'atletList', 'kuList', 'kompetisi', 'niasAtlets', 'allNiasAtlets'));
    }

    // ── Save Kontingen ────────────────────────────────────────────
    public function saveKontingen(Request $request)
    {
        $resolved = $this->resolveUser();
        if (!$resolved) {
            return redirect()->route('lomba.login')->with('error', 'Silakan login dulu.');
        }
        $request->validate([
            'jnsKompetisi'   => 'required|in:K,P,C',
            'nama_kontingen' => 'required|string',
            'jenis'          => 'required_if:jnsKompetisi,K,C',
            'nama_wilayah'   => 'required_if:jnsKompetisi,K,C',
            'provinsi'       => 'required',
        ]);
        // Antar kota / antar club: kota/kab harus dari daftar resmi dan cocok dengan provinsinya
        if (in_array($request->jnsKompetisi, ['K', 'C'], true)
            && !\App\Support\Wilayah::valid($request->provinsi, (string) $request->jenis, (string) $request->nama_wilayah)) {
            return back()->withInput()->with('error', 'Pilih kota/kabupaten dari daftar, sesuai provinsinya.');
        }
        $kontingen = Kontingen::updateOrCreate(
            [$resolved['id_col'] => $resolved['user_id']],
            [
                'jns_kompetisi'  => $request->jnsKompetisi,
                'nama_kontingen' => strtoupper($request->nama_kontingen),
                'jenis_wilayah'  => strtoupper($request->jenis),
                'nama_wilayah'   => strtoupper($request->nama_wilayah),
                'provinsi'       => strtoupper($request->provinsi),
            ]
        );
        // Sync to MstPeserta for VB6 compatibility
        $this->syncToMstPeserta($kontingen);
        return redirect()->route('lomba.form_a1_namaatlet')
            ->with('success', 'Data Kontingen berhasil disimpan. Sekarang silakan isi daftar atlet.');
    }

    // ── Add Atlet (AJAX or form POST) ────────────────────────────
    public function addAtlet(Request $request)
    {
        $resolved = $this->resolveUser();
        if (!$resolved) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }
        $kontingen = Kontingen::where($resolved['id_col'], $resolved['user_id'])->first();
        if (!$kontingen) {
            return response()->json(['error' => 'Kontingen not found'], 404);
        }
        $request->validate([
            'nama_atlet' => 'required|string|max:50',
            'gender'     => 'required|in:Pa,Pi',
            'tgl_lahir'  => 'required|date',
            'nonias'     => 'nullable|string|max:20',
        ]);
        $asal = $this->buildAsal($kontingen);
        $ku = $this->calculateKu($request->tgl_lahir);
        $sp = '0';
        // If wajib NIAS and no NIAS, set SP=1
        if (Kompetisi::isWajibNias() && empty($request->nonias)) {
            $sp = '1';
        }
        $jenisDom = $this->getJenisDom($kontingen);
        $kotaDom = $this->getKotaDom($kontingen);
        PesertaAtlet::create([
            'NAMAATLET'    => strtoupper(trim($request->nama_atlet)),
            'ASAL'         => $asal,
            'NAMACLUB'     => $this->buildNamaClub($kontingen),
            'JENISDOM'     => $jenisDom,
            'NAMAKOTADOM'  => $kotaDom,
            'NAMAPROPDOM'  => strtoupper(trim($kontingen->provinsi)),
            'GENDER'       => $request->gender,
            'KU'           => $ku,
            'SP'           => $sp,
            'NONIAS'       => $request->nonias ?? '',
            'TGLLAHIR'     => $request->tgl_lahir,
            'created_by'   => $resolved['user_id'],
        ]);
        return redirect()->route('lomba.form_a1_namaatlet')
            ->with('success', 'Atlet ' . $request->nama_atlet . ' berhasil ditambahkan.');
    }

    public function updateAtlet(Request $request, $id)
    {
        $resolved = $this->resolveUser();
        if (!$resolved) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }
        $request->validate([
            'nama_atlet' => 'required|string|max:50',
            'gender'     => 'required|in:Pa,Pi',
            'tgl_lahir'  => 'required|date',
            'nonias'     => 'nullable|string|max:20',
        ]);
        $atlet = PesertaAtlet::findOrFail($id);
        $ku = $this->calculateKu($request->tgl_lahir);
        $sp = '0';
        if (Kompetisi::isWajibNias() && empty($request->nonias)) {
            $sp = '1';
        }
        $atlet->update([
            'NAMAATLET'  => strtoupper(trim($request->nama_atlet)),
            'GENDER'     => $request->gender,
            'KU'         => $ku,
            'SP'         => $sp,
            'NONIAS'     => $request->nonias ?? '',
            'TGLLAHIR'   => $request->tgl_lahir,
            'updated_by' => $resolved['user_id'],
        ]);
        return redirect()->route('lomba.form_a1_namaatlet')
            ->with('success', 'Data atlet berhasil diperbarui.');
    }

    public function deleteAtlet($id)
    {
        $atlet = PesertaAtlet::findOrFail($id);
        A3Entry::where('ASAL', $atlet->ASAL)
            ->where('NAMAATLET', $atlet->NAMAATLET)
            ->delete();
        $atlet->delete();
        return redirect()->back()->with('success', 'Atlet berhasil dihapus.');
    }

    // ── API: Atlet list for Select2 ─────────────────────────────
    public function apiAtletList()
    {
        $resolved = $this->resolveUser();
        if (!$resolved) {
            return response()->json([], 403);
        }
        $kontingen = Kontingen::where($resolved['id_col'], $resolved['user_id'])->first();
        if (!$kontingen) return response()->json([]);
        $asal = $this->buildAsal($kontingen);
        $atlets = PesertaAtlet::where('ASAL', $asal)->orderBy('NAMAATLET')->get();
        return response()->json($atlets->map(function ($a) {
            return [
                'id'       => $a->IDATLET,
                'text'     => $a->NAMAATLET,
                'gender'   => $a->GENDER,
                'ku'       => $a->KU,
                'nias'     => $a->NONIAS,
                'tglLahir' => $a->TGLLAHIR ? $a->TGLLAHIR->format('d/m/Y') : '',
            ];
        }));
    }

    // ── Form A3 Perorangan ─────────────────────────────────────────
    public function formA3Perorangan()
    {
        $resolved = $this->resolveUser();
        if (!$resolved) {
            return redirect()->route('lomba.login')->with('error', 'Silakan login dulu.');
        }
        $kontingen = Kontingen::where($resolved['id_col'], $resolved['user_id'])->first();
        if (!$kontingen) {
            return redirect()->route('lomba.form_a1')->with('error', 'Isi data kontingen dulu.');
        }
        $asal = $this->buildAsal($kontingen);
        $atletList = PesertaAtlet::where('ASAL', $asal)->orderBy('NAMAATLET')->get();
        $activeStyles = NolombaAktif::where('AKTIF', 'A')->where('KATEGORI', 'Perorangan')->get();
        $kuList = MstKu::all();
        $a3Entries = A3Entry::where('ASAL', $asal)->where(function ($q) {
            $q->whereNull('NOMOR')->orWhere('NOMOR', 'Perorangan');
        })->orderBy('NAMAATLET')->get();
        // Build KU → gaya mapping from tSyaratPrestasi (distinct GAYA per KU)
        $syaratRows = DB::table('tSyaratPrestasi')
            ->select('GAYA', 'KU')
            ->distinct()
            ->orderBy('KU')
            ->orderBy('GAYA')
            ->get();
        $gayaByKu = [];
        foreach ($syaratRows as $r) {
            $gayaByKu[$r->KU][] = $r->GAYA;
        }
        // KU yg nomor 50 m Apnea-nya tampil sebagai "50 m Kick Bifin" (VB6)
        $kickBifinKus = array_values(array_filter(['E', 'F'], fn ($ku) => $this->isApneaReplacedByKickBifin($ku)));
        return view('lomba.form_a3_perorangan', compact('kontingen', 'atletList', 'activeStyles', 'kuList', 'a3Entries', 'gayaByKu', 'kickBifinKus'));
    }

    public function saveA3Perorangan(Request $request)
    {
        $resolved = $this->resolveUser();
        if (!$resolved) return redirect()->back()->with('error', 'Unauthorized.');
        $kontingen = Kontingen::where($resolved['id_col'], $resolved['user_id'])->first();
        if (!$kontingen) return redirect()->back()->with('error', 'Kontingen not found.');
        $asal = $this->buildAsal($kontingen);
        $request->validate([
            'atlet_id' => 'required|integer',
            'sp'       => 'in:0,1',
        ]);
        $atlet = PesertaAtlet::findOrFail($request->atlet_id);
        // Collect all style prefix groups that have at least one MM/SS/HS value
        $stylePrefixes = ['MON', 'SUB', 'APN', 'IMM'];
        $distances = [
            'MON' => [50, 100, 200, 400, 800, 1500],
            'SUB' => [50, 100, 200, 400],
            'APN' => [50],
            'IMM' => [100, 400, 800],
        ];
        // Check if entry already exists for this athlete
        $existing = A3Entry::where('ASAL', $asal)
            ->where('NAMAATLET', $atlet->NAMAATLET)
            ->where(function ($q) {
                $q->whereNull('NOMOR')->orWhere('NOMOR', 'Perorangan');
            })
            ->first();
        $data = [
            'GENDER'     => $atlet->GENDER,
            'KU'         => $atlet->KU,
            'NAMAATLET'  => $atlet->NAMAATLET,
            'ASAL'       => $asal,
            'NAMACLUB'   => $this->buildNamaClub($kontingen),
            'JENISDOM'   => strtoupper(trim($kontingen->jenis_wilayah ?? 'KOTA')),
            'NAMAKOTADOM'=> strtoupper(trim($kontingen->nama_wilayah ?? $kontingen->provinsi)),
            'NAMAPROPDOM'=> strtoupper(trim($kontingen->provinsi)),
            'SP'         => $request->input('sp', $atlet->SP ?? '0'),
            'TGLLAHIR'   => $atlet->TGLLAHIR,
            'NOMOR'      => 'Perorangan',
        ];
        $hasAnyTime = false;
        foreach ($stylePrefixes as $prefix) {
            foreach ($distances[$prefix] as $dist) {
                $mmField = $prefix . $dist . 'MM';
                $ssField = $prefix . $dist . 'SS';
                $hsField = $prefix . $dist . 'HS';
                $mm = $request->input($mmField, '');
                $ss = $request->input($ssField, '');
                $hs = $request->input($hsField, '');
                // Salah satu MM/SS/HS diisi -> kolom yang kosong dianggap 0
                if ($mm !== '' || $ss !== '' || $hs !== '') {
                    $mm = $mm !== '' ? $mm : '0';
                    $ss = $ss !== '' ? $ss : '0';
                    $hs = $hs !== '' ? $hs : '0';
                }
                // Pad to 2 digits
                $data[$mmField] = $mm !== '' ? str_pad($mm, 2, '0', STR_PAD_LEFT) : '';
                $data[$ssField] = $ss !== '' ? str_pad($ss, 2, '0', STR_PAD_LEFT) : '';
                $data[$hsField] = $hs !== '' ? str_pad($hs, 2, '0', STR_PAD_LEFT) : '';
                if ($ss !== '') $hasAnyTime = true;
            }
        }
        if (!$hasAnyTime) {
            return redirect()->back()->with('error', 'Isi minimal satu nomor lomba (waktu second/detik).');
        }
        if ($existing) {
            // Merge: only overwrite fields that were actually submitted
            // Keep existing values for styles that weren't submitted
            foreach ($data as $key => $value) {
                if ($request->has($key)) {
                    $existing->$key = $value;
                }
            }
            // Always update the metadata fields
            $existing->GENDER = $data['GENDER'];
            $existing->KU = $data['KU'];
            $existing->SP = $data['SP'];
            $existing->NOMOR = $data['NOMOR'];
            $existing->save();
        } else {
            A3Entry::create($data);
        }
        return redirect()->back()->withInput()->with('success', 'Data A3 Perorangan untuk ' . $atlet->NAMAATLET . ' berhasil disimpan.');
    }

    // ── Form A3 Estafet ────────────────────────────────────────────
    public function formA3Estafet()
    {
        $resolved = $this->resolveUser();
        if (!$resolved) return redirect()->route('lomba.login')->with('error', 'Silakan login dulu.');
        $kontingen = Kontingen::where($resolved['id_col'], $resolved['user_id'])->first();
        if (!$kontingen) return redirect()->route('lomba.form_a1')->with('error', 'Isi data kontingen dulu.');
        $asal = $this->buildAsal($kontingen);
        $activeStyles = NolombaAktif::where('AKTIF', 'A')->where('KATEGORI', 'Estafet')->get();
        $kuList = MstKu::all();
        $a3Entries = A3Entry::where('ASAL', $asal)->where('NOMOR', 'Estafet')->orderBy('NAMAATLET')->get();
        // Build KU → gaya mapping from tSyaratPrestasi for estafet only
        $syaratRows = DB::table('tSyaratPrestasi')
            ->select('GAYA', 'KU')
            ->distinct()
            ->where('GAYA', 'LIKE', '%estafet%')
            ->orderBy('KU')
            ->orderBy('GAYA')
            ->get();
        $gayaByKu = [];
        foreach ($syaratRows as $r) {
            $gayaByKu[$r->KU][] = $r->GAYA;
        }
        return view('lomba.form_a3_estafet', compact('kontingen', 'activeStyles', 'kuList', 'a3Entries', 'gayaByKu'));
    }

    public function saveA3Estafet(Request $request)
    {
        $resolved = $this->resolveUser();
        if (!$resolved) return redirect()->back()->with('error', 'Unauthorized.');
        $kontingen = Kontingen::where($resolved['id_col'], $resolved['user_id'])->first();
        if (!$kontingen) return redirect()->back()->with('error', 'Kontingen not found.');
        $asal = $this->buildAsal($kontingen);

        $request->validate([
            'nama_team' => 'required|string|max:50',
            'ku'        => 'required|string|max:10',
            'gender'    => 'required|in:Pa,Pi,Mix',
            'sp'        => 'in:0,1',
        ]);

        $teamName = strtoupper(trim($request->nama_team));

        // Kolom GENDER hanya 2 huruf. Sama seperti VB6 (FormA3Estafet): tim Mix
        // disimpan GENDER = 'Pa' + GENDERMIX = '1'.
        $isMix = $request->gender === 'Mix';

        // Satu baris A3 = satu tim (nama + KU + gender); tiap gaya = kolom waktunya.
        // Nama tim yang sama boleh dipakai lagi di gaya lain:
        //  - KU & gender sama  -> gaya ditambahkan ke baris yang sudah ada
        //  - KU / gender beda  -> baris baru (tidak menimpa KU/gender tim lama)
        $existing = A3Entry::where('ASAL', $asal)
            ->where('NAMAATLET', $teamName)
            ->where('NOMOR', 'Estafet')
            ->where('KU', strtoupper(trim($request->ku)))
            ->where('GENDER', $isMix ? 'Pa' : $request->gender)
            ->where('GENDERMIX', $isMix ? '1' : '0')
            ->first();
        $data = [
            'GENDER'     => $isMix ? 'Pa' : $request->gender,
            'GENDERMIX'  => $isMix ? '1' : '0',
            'KU'         => strtoupper(trim($request->ku)),
            'NAMAATLET'  => $teamName,
            'ASAL'       => $asal,
            'NAMACLUB'   => $this->buildNamaClub($kontingen),
            'JENISDOM'   => strtoupper(trim($kontingen->jenis_wilayah ?? 'KOTA')),
            'NAMAKOTADOM'=> strtoupper(trim($kontingen->nama_wilayah ?? $kontingen->provinsi)),
            'NAMAPROPDOM'=> strtoupper(trim($kontingen->provinsi)),
            'SP'         => $request->input('sp', '0'),
            'NOMOR'      => 'Estafet',
        ];

        // Collect estafet time fields — only for the submitted prefix/dist
        // Fields are injected by JS as: {prefix}{dist}MM, {prefix}{dist}SS, {prefix}{dist}HS
        $estafetPrefixes = ['ESTMON', 'ESTSUB', 'ESTMONM', 'ESTSUBM'];
        $estafetDistances = [
            'ESTMON'   => [200, 400, 800],
            'ESTSUB'   => [200, 400],
            'ESTMONM'  => [200, 400],
            'ESTSUBM'  => [200, 400],
        ];
        $hasAnyTime = false;
        foreach ($estafetPrefixes as $prefix) {
            foreach ($estafetDistances[$prefix] as $dist) {
                $mmField = $prefix . $dist . 'MM';
                $ssField = $prefix . $dist . 'SS';
                $hsField = $prefix . $dist . 'HS';
                $mm = $request->input($mmField, '');
                $ss = $request->input($ssField, '');
                $hs = $request->input($hsField, '');
                // Salah satu MM/SS/HS diisi -> kolom yang kosong dianggap 0
                if ($mm !== '' || $ss !== '' || $hs !== '') {
                    $mm = $mm !== '' ? $mm : '0';
                    $ss = $ss !== '' ? $ss : '0';
                    $hs = $hs !== '' ? $hs : '0';
                }
                $data[$mmField] = $mm !== '' ? str_pad($mm, 2, '0', STR_PAD_LEFT) : '';
                $data[$ssField] = $ss !== '' ? str_pad($ss, 2, '0', STR_PAD_LEFT) : '';
                $data[$hsField] = $hs !== '' ? str_pad($hs, 2, '0', STR_PAD_LEFT) : '';
                if ($ss !== '') $hasAnyTime = true;
            }
        }
        if (!$hasAnyTime) {
            return redirect()->back()->withInput()->with('error', 'Isi waktu estafet (detik/SS).');
        }

        // Yang tidak boleh: nama tim yang sama 2x di gaya yang sama (baris tim lain
        // dengan nama ini sudah punya waktu di gaya tsb).
        foreach (self::ESTAFET_STYLES as [$prefix, $dists, $template]) {
            foreach ($dists as $dist) {
                if (($data[$prefix . $dist . 'SS'] ?? '') === '') continue;
                $bentrok = A3Entry::where('ASAL', $asal)->where('NOMOR', 'Estafet')
                    ->where('NAMAATLET', $teamName)
                    ->when($existing, fn ($q) => $q->where('IDA3P', '!=', $existing->IDA3P))
                    ->where($prefix . $dist . 'SS', '!=', '')->whereNotNull($prefix . $dist . 'SS')
                    ->first();
                if ($bentrok) {
                    return redirect()->back()->withInput()->with('error', 'Tim ' . $teamName . ' sudah terdaftar di '
                        . sprintf($template, intdiv($dist, 4)) . ' (KU ' . $bentrok->KU . '). Gunakan nama tim lain untuk gaya yang sama.');
                }
            }
        }

        if ($existing) {
            foreach ($data as $key => $value) {
                if ($request->has($key)) {
                    $existing->$key = $value;
                }
            }
            $existing->GENDER = $data['GENDER'];
            $existing->GENDERMIX = $data['GENDERMIX'];
            $existing->KU = $data['KU'];
            $existing->SP = $data['SP'];
            $existing->NOMOR = $data['NOMOR'];
            $existing->save();
        } else {
            A3Entry::create($data);
        }
        return redirect()->back()->withInput()->with('success', 'Data Estafet untuk tim ' . $teamName . ' berhasil disimpan.');
    }

    public function deleteA3Entry(Request $request, $id)
    {
        $entry = A3Entry::findOrFail($id);

        // Hanya boleh menghapus entry milik kontingen sendiri
        $resolved = $this->resolveUser();
        $kontingen = $resolved ? Kontingen::where($resolved['id_col'], $resolved['user_id'])->first() : null;
        if (!$kontingen || $entry->ASAL !== $this->buildAsal($kontingen)) {
            return redirect()->back()->with('error', 'Entry tidak ditemukan.');
        }

        if ($entry->NOMOR !== 'Estafet') {
            $entry->delete();
            return redirect()->back()->with('success', 'Entry A3 berhasil dihapus.');
        }

        // Estafet: gaya yang terisi di baris tim ini ("PREFIX|JARAK" => label)
        $gayaTim = self::gayaEstafetTerisi($entry);
        $pilih = (string) $request->input('gaya', '');

        // Tim dengan lebih dari 1 gaya: wajib memilih gaya mana yang dihapus (atau SEMUA)
        if (count($gayaTim) > 1 && $pilih === '') {
            return redirect()->back()->with('error', 'Tim ' . $entry->NAMAATLET . ' terdaftar di beberapa gaya. Pilih gaya yang akan dihapus.');
        }
        if ($pilih !== '' && $pilih !== 'SEMUA' && !isset($gayaTim[$pilih])) {
            return redirect()->back()->with('error', 'Gaya tidak ditemukan pada tim ini.');
        }
        $hapus = ($pilih === '' || $pilih === 'SEMUA') ? array_keys($gayaTim) : [$pilih];

        foreach ($hapus as $kunci) {
            [$prefix, $dist] = explode('|', $kunci);
            // kosongkan waktu gaya tsb + hapus daftar anggota tim di gaya tsb
            $entry->{$prefix . $dist . 'MM'} = '';
            $entry->{$prefix . $dist . 'SS'} = '';
            $entry->{$prefix . $dist . 'HS'} = '';
            \App\Models\TimEstafet::where('ASAL', $entry->ASAL)->where('NAMATIM', $entry->NAMAATLET)
                ->where('PREFIX', $prefix)->where('JARAK', (int) $dist)->delete();
        }

        // Tidak ada gaya tersisa -> baris tim dihapus
        if (count($hapus) >= count($gayaTim)) {
            $entry->delete();
            return redirect()->back()->with('success', 'Tim ' . $entry->NAMAATLET . ' berhasil dihapus.');
        }
        $entry->save();
        $label = implode(', ', array_map(fn ($k) => $gayaTim[$k], $hapus));
        return redirect()->back()->with('success', $label . ' untuk tim ' . $entry->NAMAATLET . ' berhasil dihapus.');
    }

    /** Gaya estafet yang punya waktu di baris A3 ini: ["PREFIX|JARAK" => "4 x 50 m Estafet Surface"]. */
    public static function gayaEstafetTerisi($entry): array
    {
        $hasil = [];
        foreach (self::ESTAFET_STYLES as [$prefix, $dists, $template]) {
            foreach ($dists as $dist) {
                if (!empty($entry->{$prefix . $dist . 'SS'})) {
                    $hasil[$prefix . '|' . $dist] = sprintf($template, intdiv($dist, 4));
                }
            }
        }
        return $hasil;
    }

    // ── Anggota Tim Estafet ────────────────────────────────────────
    // Tiap tim di tiap nomor estafet: 4 perenang + 2 cadangan, dipilih dari
    // atlet yang sudah terdaftar di nomor perorangan (aturan: App\Support\EstafetAnggota).
    public function anggotaEstafet()
    {
        $resolved = $this->resolveUser();
        if (!$resolved) return redirect()->route('lomba.login')->with('error', 'Silakan login dulu.');
        $kontingen = Kontingen::where($resolved['id_col'], $resolved['user_id'])->first();
        if (!$kontingen) return redirect()->route('lomba.form_a1')->with('error', 'Isi data kontingen dulu.');
        $asal = $this->buildAsal($kontingen);

        $status = \App\Support\EstafetAnggota::status($asal);
        $layak = \App\Support\EstafetAnggota::atletLayak($asal);

        return view('lomba.anggota_estafet', compact('kontingen', 'status', 'layak'));
    }

    public function saveAnggotaEstafet(Request $request)
    {
        $resolved = $this->resolveUser();
        if (!$resolved) return redirect()->back()->with('error', 'Unauthorized.');
        $kontingen = Kontingen::where($resolved['id_col'], $resolved['user_id'])->first();
        if (!$kontingen) return redirect()->back()->with('error', 'Kontingen not found.');
        $asal = $this->buildAsal($kontingen);

        $request->validate([
            'key'       => 'required|string|max:120',
            'anggota'   => 'required|array',
            'anggota.*' => 'nullable|integer',
        ]);

        // Nomor estafet harus milik kontingen ini (dicari dari A3, bukan dari input)
        $nomor = collect(\App\Support\EstafetAnggota::daftarNomor($asal))->firstWhere('key', $request->key);
        if (!$nomor) {
            return redirect()->route('lomba.anggota_estafet')->with('error', 'Nomor estafet tidak ditemukan. Isi dulu waktunya di A3 Estafet.');
        }

        $ids = [];
        for ($i = 1; $i <= \App\Support\EstafetAnggota::JUMLAH_SLOT; $i++) {
            $v = $request->input("anggota.$i");
            $ids[$i] = $v ? (int) $v : null;
        }
        $layak = \App\Support\EstafetAnggota::atletLayak($asal);
        $salah = \App\Support\EstafetAnggota::cek($nomor, $ids, $layak);
        if ($salah) {
            return redirect()->to(route('lomba.anggota_estafet') . '#n' . md5($nomor['key']))
                ->withInput()->with('error', "{$nomor['tim']} — {$nomor['gaya']}: " . implode(' ', $salah))
                ->with('gagal_key', $nomor['key']);
        }

        $data = [
            'NAMACLUB'   => $this->buildNamaClub($kontingen),
            'GAYA'       => $nomor['gaya'],
            'created_by' => $resolved['user_id'],
        ];
        foreach ($ids as $i => $id) {
            $data["IDATLET{$i}"] = $id;
            $data["NAMAATLET{$i}"] = $id ? $layak[$id]['nama'] : null;
        }
        \App\Models\TimEstafet::updateOrCreate(
            ['ASAL' => $asal, 'NAMATIM' => $nomor['tim'], 'PREFIX' => $nomor['prefix'], 'JARAK' => $nomor['jarak']],
            $data
        );

        return redirect()->to(route('lomba.anggota_estafet') . '#n' . md5($nomor['key']))
            ->with('success', "Anggota {$nomor['tim']} — {$nomor['gaya']} berhasil disimpan.");
    }

    public function deleteAnggotaEstafet($id)
    {
        $resolved = $this->resolveUser();
        if (!$resolved) return redirect()->back()->with('error', 'Unauthorized.');
        $kontingen = Kontingen::where($resolved['id_col'], $resolved['user_id'])->first();
        if (!$kontingen) return redirect()->back()->with('error', 'Kontingen not found.');

        // Hanya boleh menghapus milik kontingen sendiri
        \App\Models\TimEstafet::where('id', $id)->where('ASAL', $this->buildAsal($kontingen))->delete();

        return redirect()->route('lomba.anggota_estafet')->with('success', 'Daftar anggota tim dihapus.');
    }

    // ── Proses Form A3 ─────────────────────────────────────────────
    public function prosesFormA3()
    {
        $resolved = $this->resolveUser();
        if (!$resolved) return redirect()->route('lomba.login')->with('error', 'Silakan login dulu.');
        $kontingen = Kontingen::where($resolved['id_col'], $resolved['user_id'])->first();
        if (!$kontingen) return redirect()->route('lomba.form_a1')->with('error', 'Isi data kontingen dulu.');
        $asal = $this->buildAsal($kontingen);
        $a3Count = A3Entry::where('ASAL', $asal)->count();
        $atletCount = PesertaAtlet::where('ASAL', $asal)->count();
        $pesertaEmailCount = PesertaEmail::where('ASAL', $asal)->count();
        $event = MstEvent::first();

        // ── Detail perorangan & estafet ───────────────────────────
        $peroranganStyleDefs = self::PERORANGAN_STYLES;
        $estafetStyleDefs = self::ESTAFET_STYLES;

        $a3Entries = A3Entry::where('ASAL', $asal)->orderBy('NAMAATLET')->get();
        $peroranganDetails = [];
        $estafetDetails = [];

        foreach ($a3Entries as $entry) {
            $category = $entry->NOMOR === 'Estafet' ? 'estafet' : 'perorangan';
            $styleDefs = $category === 'estafet' ? $estafetStyleDefs : $peroranganStyleDefs;
            $gayaList = [];

            foreach ($styleDefs as [$prefix, $dists, $gayaTemplate]) {
                foreach ($dists as $dist) {
                    $ssField = $prefix . $dist . 'SS';
                    $mmField = $prefix . $dist . 'MM';
                    $hsField = $prefix . $dist . 'HS';

                    if (!empty($entry->$ssField)) {
                        $mm = $entry->$mmField ?? '';
                        $ss = $entry->$ssField ?? '';
                        $hs = $entry->$hsField ?? '';
                        $waktu = str_pad($mm, 2, '0', STR_PAD_LEFT) . ':' .
                                 str_pad($ss, 2, '0', STR_PAD_LEFT) . '.' .
                                 str_pad($hs, 2, '0', STR_PAD_LEFT);
                        $gaya = $this->gayaLabel($prefix, $dist, $gayaTemplate, $entry->KU);
                        $gayaList[] = ['gaya' => $gaya, 'waktu' => $waktu];
                    }
                }
            }

            if ($category === 'estafet') {
                $estafetDetails[] = [
                    'nama'   => $entry->NAMAATLET,
                    'gender' => $entry->GENDERMIX === '1' ? 'Mix' : $entry->GENDER,
                    'ku'     => $entry->KU,
                    'sp'     => $entry->SP,
                    'entries' => $gayaList,
                ];
            } else {
                $peroranganDetails[] = [
                    'nama'   => $entry->NAMAATLET,
                    'gender' => $entry->GENDER,
                    'ku'     => $entry->KU,
                    'sp'     => $entry->SP,
                    'entries' => $gayaList,
                ];
            }
        }

        // Anggota tim estafet: ditampilkan, dan harus lengkap & benar sebelum bisa diproses
        $anggotaEstafet = \App\Support\EstafetAnggota::status($asal);
        $masalahEstafet = \App\Support\EstafetAnggota::masalah($asal);

        return view('lomba.proses_form_a3', compact(
            'kontingen', 'a3Count', 'atletCount', 'pesertaEmailCount', 'event',
            'peroranganDetails', 'estafetDetails', 'anggotaEstafet', 'masalahEstafet'
        ));
    }

    public function runProsesFormA3()
    {
        $resolved = $this->resolveUser();
        if (!$resolved) return redirect()->back()->with('error', 'Unauthorized.');
        $kontingen = Kontingen::where($resolved['id_col'], $resolved['user_id'])->first();
        if (!$kontingen) return redirect()->back()->with('error', 'Kontingen not found.');
        $asal = $this->buildAsal($kontingen);
        $event = MstEvent::first();
        if (!$event) return redirect()->back()->with('error', 'Data event belum diisi.');

        // Anggota estafet wajib lengkap, dan semuanya terdaftar di nomor perorangan
        $masalahEstafet = \App\Support\EstafetAnggota::masalah($asal);
        if ($masalahEstafet) {
            return redirect()->route('lomba.proses')->with('error',
                'Form A3 belum bisa diproses: data anggota estafet belum lengkap / belum benar. Perbaiki di tab Anggota Estafet.');
        }

        DB::beginTransaction();
        try {
            // Step 1: Delete existing PesertaEmail for this ASAL
            PesertaEmail::where('ASAL', $asal)->delete();

            // Step 2: Read A3 entries
            $a3Entries = A3Entry::where('ASAL', $asal)->get();
            if ($a3Entries->isEmpty()) {
                return redirect()->back()->with('error', 'Tidak ada data A3 untuk diproses.');
            }

            $insertCount = 0;
            $peroranganStyles = self::PERORANGAN_STYLES;
            $estafetStyles = self::ESTAFET_STYLES;

            foreach ($a3Entries as $entry) {
                $category = $entry->NOMOR === 'Estafet' ? 'estafet' : 'perorangan';
                $styleDefs = $category === 'estafet' ? $estafetStyles : $peroranganStyles;

                foreach ($styleDefs as [$prefix, $dists, $gayaTemplate]) {
                    foreach ($dists as $dist) {
                        $ssField = $prefix . $dist . 'SS';
                        $mmField = $prefix . $dist . 'MM';
                        $hsField = $prefix . $dist . 'HS';

                        if (!empty($entry->$ssField)) {
                            $mm = $entry->$mmField ?? '';
                            $ss = $entry->$ssField ?? '';
                            $hs = $entry->$hsField ?? '';
                            $daftar = str_pad($mm, 2, '0', STR_PAD_LEFT) . ':' . str_pad($ss, 2, '0', STR_PAD_LEFT) . '.' . str_pad($hs, 2, '0', STR_PAD_LEFT);

                            // Estafet: kolom A3 menyimpan jarak total (ESTMON200 = 4 x 50 m).
                            // 50 m Apnea KU E/F bisa menjadi "50 m Kick Bifin".
                            $gayaName = $this->gayaLabel($prefix, $dist, $gayaTemplate, $entry->KU);

                            // VB6 (frmA3Panitia, versi terbaru): 800 m Surface memakai KU
                            // atlet sendiri — penggantian ke 'OPEN' sudah dinonaktifkan.
                            $ku = $entry->KU;

                            PesertaEmail::create([
                                'KDEVENT'       => $event->KDEVENT,
                                'NAMAEVENT'     => $event->NAMAEVENT,
                                'TGLMULAIEVENT' => $event->TGLMULAIEVENT,
                                'TGLAKHIREVENT' => $event->TGLAKHIREVENT,
                                'LOKASI'        => $event->LOKASI,
                                'ASAL'          => $asal,
                                'NAMACLUB'      => $entry->NAMACLUB,
                                'JENISDOM'      => $entry->JENISDOM,
                                'NAMAKOTADOM'   => $entry->NAMAKOTADOM,
                                'NAMAPROPDOM'   => $entry->NAMAPROPDOM,
                                'NAMANEGDOM'    => 'INDONESIA',
                                'GENDER'        => $entry->GENDER,
                                'KU'            => $ku,
                                'NAMAATLET'     => $entry->NAMAATLET,
                                'NONIAS'        => \App\Models\PesertaAtlet::where('NAMAATLET', $entry->NAMAATLET)->where('ASAL', $asal)->value('NONIAS') ?? '',
                                'TGLLAHIR'      => $entry->TGLLAHIR,
                                'NOMOR'         => $category === 'estafet' ? 'Estafet' : 'Perorangan',
                                'SP'            => $entry->SP,
                                'GAYA'          => $gayaName,
                                'MM'            => str_pad($mm, 2, '0', STR_PAD_LEFT),
                                'MMdes'         => ':',
                                'SS'            => str_pad($ss, 2, '0', STR_PAD_LEFT),
                                'SSdes'         => '.',
                                'HS'            => str_pad($hs, 2, '0', STR_PAD_LEFT),
                                'DAFTAR'        => $daftar,
                            ]);
                            $insertCount++;
                        }
                    }
                }
            }

            // Step 3: Update NIAS & TGLLAHIR from Atlet table
            $atlets = PesertaAtlet::where('ASAL', $asal)->get();
            foreach ($atlets as $atlet) {
                PesertaEmail::where('ASAL', $asal)
                    ->where('NAMAATLET', $atlet->NAMAATLET)
                    ->where('GENDER', $atlet->GENDER)
                    ->update([
                        'NONIAS'   => $atlet->NONIAS ?? '',
                        'TGLLAHIR' => $atlet->TGLLAHIR,
                    ]);
            }

            DB::commit();

            // ── Step 4: Generate Excel file ─────────────────────────
            try {
                $spreadsheet = new Spreadsheet();
                $sheet = $spreadsheet->getActiveSheet();

                $headers = [
                    'IDAtlet', 'KDEVENT', 'NAMAEVENT', 'TGLMULAIEVENT', 'TGLAKHIREVENT',
                    'LOKASI', 'ASAL', 'NAMACLUB', 'JENISDOM', 'NAMAKOTADOM', 'NAMAPROPDOM',
                    'NAMANEGDOM', 'GENDER', 'KU', 'NAMAATLET', 'NONISDA', 'TPTLAHIR',
                    'TGLLAHIR', 'NOMOR', 'SP', 'GAYA', 'MM', 'MMdes', 'SS', 'SSdes',
                    'HS', 'DAFTAR', 'CETAKPIAGAMPESERTA',
                ];

                $col = 'A';
                foreach ($headers as $header) {
                    $sheet->setCellValue($col . '1', $header);
                    $col++;
                }

                // Urutan baris mengikuti VB6: NOMOR DESC (Perorangan dulu), GENDER,
                // KU berdasar tgl lahir mulai (MstKU), KU, NAMAATLET, GAYA
                $pesertaEmails = PesertaEmail::where('ASAL', $asal)
                    ->orderBy('NOMOR', 'desc')
                    ->orderBy('GENDER')
                    ->orderByRaw('(SELECT MIN(K.LAHIRMULAI) FROM MstKU K WHERE K.KU = PesertaEmail.KU)')
                    ->orderBy('KU')
                    ->orderBy('NAMAATLET')
                    ->orderBy('GAYA')
                    ->get();
                $rowIdx = 2;
                foreach ($pesertaEmails as $pe) {
                    $tglMulai = $pe->TGLMULAIEVENT ? Date::PHPToExcel(\Carbon\Carbon::parse($pe->TGLMULAIEVENT)) : null;
                    $tglAkhir = $pe->TGLAKHIREVENT ? Date::PHPToExcel(\Carbon\Carbon::parse($pe->TGLAKHIREVENT)) : null;
                    $tglLahir = $pe->TGLLAHIR ? Date::PHPToExcel(\Carbon\Carbon::parse($pe->TGLLAHIR)) : null;

                    $sheet->setCellValue('A' . $rowIdx, $rowIdx - 1);
                    $sheet->setCellValue('B' . $rowIdx, $pe->KDEVENT);
                    $sheet->setCellValue('C' . $rowIdx, $pe->NAMAEVENT);
                    $sheet->setCellValue('D' . $rowIdx, $tglMulai);
                    $sheet->setCellValue('E' . $rowIdx, $tglAkhir);
                    $sheet->setCellValue('F' . $rowIdx, $pe->LOKASI);
                    $sheet->setCellValue('G' . $rowIdx, $pe->ASAL);
                    $sheet->setCellValue('H' . $rowIdx, $pe->NAMACLUB);
                    $sheet->setCellValue('I' . $rowIdx, $pe->JENISDOM);
                    $sheet->setCellValue('J' . $rowIdx, $pe->NAMAKOTADOM);
                    $sheet->setCellValue('K' . $rowIdx, $pe->NAMAPROPDOM);
                    $sheet->setCellValue('L' . $rowIdx, $pe->NAMANEGDOM);
                    $sheet->setCellValue('M' . $rowIdx, $pe->GENDER);
                    $sheet->setCellValue('N' . $rowIdx, $pe->KU);
                    $sheet->setCellValue('O' . $rowIdx, $pe->NAMAATLET);
                    $sheet->setCellValueExplicit('P' . $rowIdx, $pe->NONIAS ?? '', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    $sheet->setCellValue('Q' . $rowIdx, null);
                    $sheet->setCellValue('R' . $rowIdx, $tglLahir);
                    $sheet->setCellValue('S' . $rowIdx, $pe->NOMOR);
                    $sheet->setCellValue('T' . $rowIdx, $pe->SP);
                    $sheet->setCellValue('U' . $rowIdx, $pe->GAYA);
                    $sheet->setCellValue('V' . $rowIdx, $pe->MM);
                    $sheet->setCellValue('W' . $rowIdx, $pe->MMdes);
                    $sheet->setCellValue('X' . $rowIdx, $pe->SS);
                    $sheet->setCellValue('Y' . $rowIdx, $pe->SSdes);
                    $sheet->setCellValue('Z' . $rowIdx, $pe->HS);
                    $sheet->setCellValue('AA' . $rowIdx, $pe->DAFTAR);
                    $sheet->setCellValue('AB' . $rowIdx, 0);
                    $rowIdx++;
                }

                // Apply date format to date columns (D, E, R)
                $lastRow = $rowIdx - 1;
                if ($lastRow >= 2) {
                    $sheet->getStyle('D2:D' . $lastRow)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                    $sheet->getStyle('E2:E' . $lastRow)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                    $sheet->getStyle('R2:R' . $lastRow)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                }

                $namaKontingenClean = preg_replace('/[^A-Za-z0-9\-\s.]/', '', $kontingen->nama_kontingen);
                $excelFilename = 'FORM_A3_Panitia - ' . $namaKontingenClean . '.xlsx';
                $excelDir = storage_path('app/private/lomba_a3');
                $excelPath = $excelDir . '/' . $excelFilename;

                if (!is_dir($excelDir)) {
                    mkdir($excelDir, 0755, true);
                }

                $writer = new Xlsx($spreadsheet);
                $writer->save($excelPath);

                // ── Step 4b: File terpisah berisi anggota tim estafet ──
                $lampiranTambahan = [];
                $anggotaFile = $this->buatExcelAnggotaEstafet($asal, $event, $excelDir, $namaKontingenClean);
                if ($anggotaFile) {
                    $lampiranTambahan[] = $anggotaFile;
                }

                // ── Step 5: Send email (Form A3 + anggota estafet, satu email) ──
                try {
                    Mail::to('it.possijatim@gmail.com')->send(new FormA3Mail(
                        namaKontingen: $kontingen->nama_kontingen,
                        excelPath: $excelPath,
                        excelFilename: $excelFilename,
                        lampiranTambahan: $lampiranTambahan,
                    ));
                } catch (\Exception $emailErr) {
                    \Log::error('Gagal kirim email FORM A3: ' . $emailErr->getMessage());
                }

                return redirect()->route('lomba.proses')
                    ->with('success', "Proses Form A3 selesai! {$insertCount} entry berhasil diproses. File Excel"
                        . ($lampiranTambahan ? ' (Form A3 + Anggota Estafet)' : '') . ' telah dikirim ke panitia.');
            } catch (\Exception $excelErr) {
                \Log::error('Gagal generate Excel FORM A3: ' . $excelErr->getMessage());
                return redirect()->route('lomba.proses')
                    ->with('success', "Proses Form A3 selesai! {$insertCount} entry berhasil diproses. (Gagal generate Excel: " . $excelErr->getMessage() . ")");
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal memproses: ' . $e->getMessage());
        }
    }

    /**
     * File Excel terpisah: anggota tim estafet. Sheet "Anggota" = satu baris per perenang
     * (mudah diolah panitia), sheet "Ringkasan Tim" = satu baris per tim per nomor.
     * Mengembalikan ['path' => ..., 'nama' => ...] atau null bila tidak ada nomor estafet.
     */
    private function buatExcelAnggotaEstafet(string $asal, $event, string $dir, string $namaKontingenClean): ?array
    {
        $status = \App\Support\EstafetAnggota::status($asal);
        if (!$status) {
            return null;
        }

        $book = new Spreadsheet();

        // Sheet 1: satu baris per anggota
        $sh = $book->getActiveSheet();
        $sh->setTitle('Anggota');
        $sh->fromArray(['No', 'KDEVENT', 'NAMAEVENT', 'ASAL', 'NAMACLUB', 'NAMATIM', 'GENDERTIM', 'KUTIM', 'SP', 'GAYA', 'DAFTAR',
            'URUT', 'STATUS', 'NAMAATLET', 'GENDER', 'KU', 'NONISDA', 'TGLLAHIR'], null, 'A1');
        $r = 2;
        foreach ($status as $n) {
            foreach ($n['anggota'] as $i => $a) {
                if (!$a) continue;
                $sh->fromArray([$r - 1, $event->KDEVENT, $event->NAMAEVENT, $asal, $n['tim_row']->NAMACLUB ?? $asal, $n['tim'],
                    $n['gender'], $n['ku'], $n['sp'], $n['gaya'], $n['waktu'], $i,
                    $i <= \App\Support\EstafetAnggota::JUMLAH_INTI ? 'INTI' : 'CADANGAN',
                    $a['nama'], $a['gender'], $a['ku']], null, 'A' . $r);
                $sh->setCellValueExplicit('Q' . $r, (string) ($a['nonias'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                if (!empty($a['tgllahir'])) {
                    $sh->setCellValue('R' . $r, Date::PHPToExcel(\Carbon\Carbon::parse($a['tgllahir'])));
                }
                $r++;
            }
        }
        if ($r > 2) {
            $sh->getStyle('R2:R' . ($r - 1))->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        }

        // Sheet 2: satu baris per tim per nomor
        $s2 = $book->createSheet();
        $s2->setTitle('Ringkasan Tim');
        $head = ['No', 'NAMATIM', 'GENDER', 'KU', 'GAYA', 'DAFTAR'];
        for ($i = 1; $i <= \App\Support\EstafetAnggota::JUMLAH_SLOT; $i++) {
            $head[] = strtoupper(\App\Support\EstafetAnggota::labelSlot($i));
        }
        $s2->fromArray($head, null, 'A1');
        foreach ($status as $k => $n) {
            $baris = [$k + 1, $n['tim'], $n['gender'], $n['ku'], $n['gaya'], $n['waktu']];
            foreach ($n['anggota'] as $a) {
                $baris[] = $a['nama'] ?? '';
            }
            $s2->fromArray($baris, null, 'A' . ($k + 2));
        }

        foreach ([$sh, $s2] as $sheet) {
            $sheet->getStyle('A1:' . $sheet->getHighestColumn() . '1')->getFont()->setBold(true);
            foreach (range(1, \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn())) as $c) {
                $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
            }
        }
        $book->setActiveSheetIndex(0);

        $nama = 'FORM_A3_Anggota_Estafet - ' . $namaKontingenClean . '.xlsx';
        (new Xlsx($book))->save($dir . '/' . $nama);

        return ['path' => $dir . '/' . $nama, 'nama' => $nama];
    }

    // ── Shared biaya calculation ────────────────────────────────────
    private function calculateAndSaveBiaya($kontingen, $asal): array
    {
        // Mengikuti VB6 frmDisplayDaftarDeposit.cmdProses:
        //  - 1 baris rKwtDaftarDeposit untuk Perorangan (NOURUT 1) dan
        //    1 baris untuk Estafet (NOURUT 2), masing-masing dg JMLATLET
        //    (atlet / regu unik) dan JMLNOLOMBA (jml nomor yg diikuti).
        //  - RPTOTDAFTAR = JMLNOLOMBA x RPTARIF (tarif per gaya / per team-gaya).
        //  - Deposit (MstDeposit, berdasar jml atlet perorangan) dan biaya
        //    lain-lain (MstBiayaExtra x jml atlet) hanya di baris Perorangan,
        //    agar tidak dihitung ganda bagi kontingen yg ikut estafet.
        $allExtraFees = MstBiayaExtra::all();

        // 1. Delete existing records
        KwtDaftarDeposit::where('ASAL', $asal)->delete();

        // 2. Read PesertaEmail for this ASAL
        $entries = PesertaEmail::where('ASAL', $asal)->orderBy('NAMAATLET')->get();
        $isEmpty = $entries->isEmpty();

        $isEstafet = fn ($e) => stripos((string) $e->GAYA, 'estafet') !== false;
        $perorangan = $entries->reject($isEstafet);
        $estafet = $entries->filter($isEstafet);

        // Atlet perorangan dibedakan nama+gender (KU 'OPEN' = atlet yg sama);
        // regu estafet dibedakan nama regu+KU+gender (nama regu sering kembar antar KU).
        $jmlAtlet = $perorangan->map(fn ($e) => strtoupper(trim($e->NAMAATLET)) . '|' . trim($e->GENDER))->unique()->count();
        $jmlRegu = $estafet->map(fn ($e) => strtoupper(trim($e->NAMAATLET)) . '|' . trim($e->KU) . '|' . trim($e->GENDER))->unique()->count();
        $jmlPerorangan = $perorangan->count();
        $jmlEstafet = $estafet->count();
        $totalNolomba = $jmlPerorangan + $jmlEstafet;

        $rpTarifPerorangan = (int) \App\Models\AppSetting::get('lomba_tarif_perorangan', '40000');
        $rpTarifEstafet = (int) \App\Models\AppSetting::get('lomba_tarif_estafet', '200000');

        $rpTotDaftar = 0;
        $rpDeposit = 0;
        $rpLain = 0;
        $rpTotal = 0;

        if (!$isEmpty) {
            $base = [
                'TGLLUNAS'    => now(),
                'ASAL'        => $asal,
                'NAMACLUB'    => $this->buildNamaClub($kontingen),
                'JENISDOM'    => $this->getJenisDom($kontingen),
                'NAMAKOTADOM' => $this->getKotaDom($kontingen),
                'NAMAPROPDOM' => strtoupper(trim($kontingen->provinsi)),
                'NAMANEGDOM'  => 'INDONESIA',
                'NOKWT'       => 'KWT-' . strtoupper(substr($asal, 0, 3)) . \App\Support\Wib::now()->format('ym'),
            ];

            if ($jmlPerorangan > 0) {
                $daftar = $jmlPerorangan * $rpTarifPerorangan;

                $deposit = MstDeposit::where('JMLATLETMULAI', '<=', $jmlAtlet)
                    ->where('JMLATLETSAMPAI', '>=', $jmlAtlet)
                    ->first();
                $rpDeposit = $deposit ? (int) $deposit->RPDEPOSIT : 0;

                $rpLain = (int) $allExtraFees->sum('RPBIAYAEXTRA') * $jmlAtlet;

                KwtDaftarDeposit::create($base + [
                    'NOURUT'        => '1',
                    'NOMOR'         => 'Perorangan',
                    'KDTARIF'       => 'G',
                    'RPTARIF'       => $rpTarifPerorangan,
                    'JMLATLET'      => $jmlAtlet,
                    'JMLNOLOMBA'    => $jmlPerorangan,
                    'RPTOTDAFTAR'   => $daftar,
                    'RPDEPOSIT'     => $rpDeposit,
                    'RPTOTDAFTDEPO' => $daftar + $rpDeposit,
                    'RPLAIN'        => $rpLain,
                    'RPTOTAL'       => $daftar + $rpDeposit + $rpLain,
                ]);
                $rpTotDaftar += $daftar;
            }

            if ($jmlEstafet > 0) {
                $daftar = $jmlEstafet * $rpTarifEstafet;

                KwtDaftarDeposit::create($base + [
                    'NOURUT'        => '2',
                    'NOMOR'         => 'Estafet',
                    'KDTARIF'       => 'T',
                    'RPTARIF'       => $rpTarifEstafet,
                    'JMLATLET'      => $jmlRegu,
                    'JMLNOLOMBA'    => $jmlEstafet,
                    'RPTOTDAFTAR'   => $daftar,
                    'RPDEPOSIT'     => 0,
                    'RPTOTDAFTDEPO' => $daftar,
                    'RPLAIN'        => 0,
                    'RPTOTAL'       => $daftar,
                ]);
                $rpTotDaftar += $daftar;
            }

            $rpTotal = $rpTotDaftar + $rpDeposit + $rpLain;
        }

        return compact(
            'jmlAtlet', 'jmlRegu', 'totalNolomba', 'jmlPerorangan', 'jmlEstafet',
            'rpTotDaftar', 'rpDeposit', 'rpLain', 'rpTotal', 'isEmpty'
        );
    }

    // ── Hitung Biaya (GET — auto-calculate) ──────────────────────────
    public function hitungBiaya()
    {
        $resolved = $this->resolveUser();
        if (!$resolved) return redirect()->route('lomba.login')->with('error', 'Silakan login dulu.');
        $kontingen = Kontingen::where($resolved['id_col'], $resolved['user_id'])->first();
        if (!$kontingen) return redirect()->route('lomba.form_a1')->with('error', 'Isi data kontingen dulu.');
        $asal = $this->buildAsal($kontingen);

        // Auto-calculate before showing the view
        try {
            $result = $this->calculateAndSaveBiaya($kontingen, $asal);
        } catch (\Exception $e) {
            // If calculation fails (e.g. no data), just show empty state
        }

        $feeRecords = KwtDaftarDeposit::where('ASAL', $asal)->orderBy('NOURUT')->get();
        $extraFees = MstBiayaExtra::all();
        $pesertaEmailCount = PesertaEmail::where('ASAL', $asal)->count();
        $deposits = MstDeposit::orderBy('JMLATLETMULAI')->get();
        $lombaTarifPerorangan = (int) \App\Models\AppSetting::get('lomba_tarif_perorangan', '40000');
        $lombaTarifEstafet = (int) \App\Models\AppSetting::get('lomba_tarif_estafet', '200000');
        return view('lomba.hitung_biaya', compact('kontingen', 'feeRecords', 'extraFees', 'pesertaEmailCount', 'deposits', 'lombaTarifPerorangan', 'lombaTarifEstafet'));
    }

    public function runHitungBiaya()
    {
        $resolved = $this->resolveUser();
        if (!$resolved) return redirect()->back()->with('error', 'Unauthorized.');
        $kontingen = Kontingen::where($resolved['id_col'], $resolved['user_id'])->first();
        if (!$kontingen) return redirect()->back()->with('error', 'Kontingen not found.');
        $asal = $this->buildAsal($kontingen);

        try {
            $result = $this->calculateAndSaveBiaya($kontingen, $asal);

            if ($result['isEmpty']) {
                return redirect()->back()->with('error', 'Belum ada data di PesertaEmail. Jalankan Proses Form A3 dulu.');
            }

            $rpTarifPerorangan = (int) \App\Models\AppSetting::get('lomba_tarif_perorangan', '40000');
            $rpTarifEstafet = (int) \App\Models\AppSetting::get('lomba_tarif_estafet', '200000');

            return redirect()->route('lomba.biaya')
                ->with('success', "Perhitungan biaya selesai! Jml Atlet: {$result['jmlAtlet']}, Regu Estafet: {$result['jmlRegu']}, Perorangan: {$result['jmlPerorangan']} x Rp " . number_format($rpTarifPerorangan, 0, ',', '.') . ", Estafet: {$result['jmlEstafet']} x Rp " . number_format($rpTarifEstafet, 0, ',', '.') . ", Total: Rp " . number_format($result['rpTotal'], 0, ',', '.'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal menghitung biaya: ' . $e->getMessage());
        }
    }
}
