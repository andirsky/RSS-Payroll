<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Proposal;
use App\Support\Penempatan;
use App\Support\Tabel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class KaryawanController extends Controller
{
    public const PTKP = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'];

    /** Kolom templat Excel. Yang bertanda * wajib diisi. */
    private const IMPOR = ['Nama*' => 'name', 'NIK*' => 'nik', 'Lokasi*' => 'lokasi', 'Jenis tenaga kerja*' => 'jenis', 'Tanggal masuk*' => 'join_date', 'Kontrak mulai' => 'contract_start', 'Kontrak berakhir' => 'contract_end', 'Jenis kelamin (L/P)' => 'gender',
        'Tempat lahir' => 'birth_place', 'Tanggal lahir' => 'birth_date', 'Telepon' => 'phone', 'Alamat' => 'address', 'Kelurahan' => 'village', 'Kecamatan' => 'district', 'Kota' => 'city', 'Status PTKP' => 'ptkp', 'NPWP' => 'npwp',
        'Bank' => 'bank', 'Nomor rekening' => 'account_number', 'Atas nama' => 'account_name', 'BPJS Ketenagakerjaan' => 'bpjs_tk', 'BPJS Kesehatan' => 'bpjs_kes', 'Gaji pokok' => 'basic', 'Tunjangan jabatan' => 'allow_position',
        'Tunjangan makan' => 'allow_meal', 'Tunjangan transport' => 'allow_transport', 'Tunjangan komunikasi' => 'allow_comm', 'Tunjangan lain' => 'allow_other'];

    private function ubah(Request $r): void
    {
        abort_unless($r->user()->editsMaster(), 403);
    }

    public function index(Request $r)
    {
        $f = ['cari' => mb_substr(trim((string) $r->query('cari')), 0, 60), 'perusahaan' => trim((string) $r->query('perusahaan')), 'keadaan' => $r->query('keadaan', 'semua'), 'data' => $r->query('data', '')];
        $q = Employee::with('client', 'location', 'jobType')
            ->when($f['cari'], fn ($x, $c) => $x->where(fn ($w) => $w->where('name', 'like', "%$c%")->orWhere('nik', 'like', "%$c%")->orWhere('number', 'like', "%$c%")))
            ->when($f['perusahaan'], fn ($x, $n) => $x->whereRelation('client', 'name', 'like', "%$n%"))
            ->when($f['keadaan'] === 'aktif', fn ($x) => $x->active())->when($f['keadaan'] === 'keluar', fn ($x) => $x->left())
            ->when($f['data'] === 'kurang', fn ($x) => $x->incomplete())->when($f['data'] === 'berkas', fn ($x) => $x->whereNull('doc_path'))->orderBy('number');
        if ($r->has('unduh')) {
            $t = new Tabel('Data Karyawan', 'per '.tglp(now()), [['Nomor', 'teks'], ['Nama', 'tebal'], ['NIK', 'teks'], ['Perusahaan', 'teks'], ['Lokasi', 'teks'], ['Jenis tenaga kerja', 'teks'], ['Tanggal masuk', 'tgl'], ['Kontrak berakhir', 'tgl'], ['Status', 'teks'], ['Gaji pokok', 'rp'], ['Tunjangan', 'rp'], ['PTKP', 'teks'], ['Bank', 'teks'], ['Rekening', 'teks'], ['BPJS TK', 'teks'], ['BPJS Kesehatan', 'teks']]);
            foreach ($q->get() as $e) {
                $t->baris[] = [$e->number, $e->name, $e->nik, $e->client->name, $e->location->name, $e->jobType->name, $e->join_date, $e->contract_end, $e->status()[0], $e->basic, $e->allowances(), $e->ptkp, $e->bank, $e->account_number, $e->bpjs_tk, $e->bpjs_kes];
            }

            return $t->jawab($r);
        }

        return view('karyawan.index', ['f' => $f, 'rows' => $q->paginate(20)->withQueryString(), 'aktif' => Employee::active()->count(), 'menunggu' => Proposal::where('status', 'menunggu')->count(), 'ubah' => $r->user()->editsMaster()]);
    }

    public function create(Request $r)
    {
        $this->ubah($r);

        return view('karyawan.tambah', ['tempat' => Penempatan::data(true), 'nomor' => Employee::nextNumber(), 'usulan' => $r->integer('usulan') ? Proposal::where(['status' => 'menunggu', 'type' => 'baru'])->find($r->integer('usulan')) : null]);
    }

    public static function aturanDiri(?Employee $e = null): array
    {
        return ['name' => 'required|string|max:120', 'nik' => ['required', 'digits:16', Rule::unique('employees')->ignore($e)], 'gender' => 'nullable|in:L,P', 'birth_place' => 'nullable|string|max:80', 'birth_date' => 'nullable|date|before_or_equal:today',
            'phone' => 'nullable|string|max:30', 'address' => 'nullable|string|max:200', 'village' => 'nullable|string|max:80', 'district' => 'nullable|string|max:80', 'city' => 'nullable|string|max:80'];
    }

    public static function aturanBank(): array
    {
        return ['bank' => ['nullable', Rule::in(Employee::BANKS)], 'account_number' => 'nullable|regex:/^[0-9]{6,20}$/', 'account_name' => 'nullable|string|max:100', 'ptkp' => ['required', Rule::in(self::PTKP)], 'npwp' => 'nullable|string|max:30',
            'bpjs_tk' => 'nullable|string|max:30', 'bpjs_kes' => 'nullable|string|max:30', 'tk_active' => 'boolean', 'kes_active' => 'boolean', 'bpjs_base' => 'nullable|integer'];
    }

    private const BERKAS = 'required|file|mimes:pdf|extensions:pdf|max:10240';

    private const PESAN_BERKAS = ['berkas.required' => 'Berkas KTP dan lainnya wajib dilampirkan dalam satu file PDF.', 'berkas.mimes' => 'Berkas harus berupa PDF.', 'berkas.extensions' => 'Berkas harus berupa PDF.', 'berkas.max' => 'Ukuran berkas paling besar 10 MB.'];

    private static function simpanBerkas(Employee $e, UploadedFile $f): void
    {
        $lama = $e->doc_path;
        $e->update(['doc_path' => $f->store("berkas-karyawan/{$e->id}", 'local'), 'doc_name' => mb_substr($f->getClientOriginalName(), 0, 150), 'doc_size' => $f->getSize()]);
        if ($lama) {
            Storage::disk('local')->delete($lama);
        }
    }

    /** Lokasi harus milik perusahaannya, dan jenis tenaga kerja harus terdaftar di lokasi itu. */
    public static function periksaTempat(array $d): void
    {
        $l = Location::with('jobTypes')->where('client_id', $d['client_id'])->find($d['location_id']);
        if (! $l) {
            throw ValidationException::withMessages(['location_id' => 'Lokasi ini bukan milik perusahaan tersebut.']);
        }
        if (! $l->jobTypes->contains('id', $d['job_type_id'])) {
            throw ValidationException::withMessages(['job_type_id' => 'Jenis ini belum terdaftar di lokasi tersebut.']);
        }
    }

    private function bersihkan(Request $r): void
    {
        foreach (['nik', 'account_number'] as $k) {
            if ($r->has($k)) {
                $r->merge([$k => preg_replace('/[\s.\-]/', '', (string) $r->input($k)) ?: null]);
            }
        }
        if ($r->has('bpjs_base')) {
            $r->merge(['bpjs_base' => bersih($r->input('bpjs_base')) ?: null]);
        }
    }

    public function store(Request $r)
    {
        $this->ubah($r);
        $this->bersihkan($r);
        $this->rupiah($r, Employee::PAY);
        $d = $r->validate(self::aturanDiri() + self::aturanBank() + ['berkas' => self::BERKAS, 'client_id' => 'required|exists:clients,id', 'location_id' => 'required|exists:locations,id', 'job_type_id' => 'required|exists:job_types,id', 'join_date' => 'required|date',
            'contract_start' => 'nullable|date', 'contract_end' => 'nullable|date|after_or_equal:contract_start', 'pay_type' => 'required|in:bulanan,harian', 'basic' => 'required|integer|min:1', 'usulan' => 'nullable|integer'] + array_fill_keys(Employee::PAY, 'integer|max:1000000000'), self::PESAN_BERKAS);
        self::periksaTempat($d);
        $usulan = $d['usulan'] ?? null;
        unset($d['usulan'], $d['berkas']);
        $e = DB::transaction(function () use ($d, $r, $usulan) {
            $e = self::buat($d, $r->user()->id);
            self::simpanBerkas($e, $r->file('berkas'));
            if ($usulan) {
                Proposal::where(['status' => 'menunggu', 'type' => 'baru'])->whereKey($usulan)->update(['status' => 'selesai', 'employee_id' => $e->id]);
            }

            return $e;
        });
        ActivityLog::record('Data Karyawan', "Menambah karyawan {$e->name} ({$e->number})");

        return redirect()->route('karyawan.show', $e)->with('pesan', "Karyawan tersimpan dengan nomor {$e->number}.");
    }

    public static function buat(array $d, int $user): Employee
    {
        $e = Employee::create(['number' => Employee::nextNumber(), 'account_name' => ($d['account_name'] ?? null) ?: $d['name'], 'contract_start' => ($d['contract_start'] ?? null) ?: (($d['contract_end'] ?? null) ? $d['join_date'] : null)] + $d);
        $e->salaryChanges()->create(['effective_date' => $e->join_date, 'pay' => $e->only(Employee::PAY), 'reason' => 'Gaji awal', 'user_id' => $user]);

        return $e;
    }

    public function show(Request $r, Employee $employee, string $tab = 'diri')
    {
        abort_unless(in_array($tab, ['diri', 'pekerjaan', 'bank', 'riwayat'], true), 404);
        $employee->load('client', 'location', 'jobType', 'salaryChanges.user');
        $riwayat = $tab === 'riwayat' ? $employee->payrollItems()->with('payroll.client')->whereHas('payroll', fn ($q) => $q->whereIn('status', ['dihitung', 'siap', 'dibayar']))->get()->sortByDesc('payroll.pay_date') : collect();
        if ($tab === 'riwayat' && $r->has('unduh')) {
            $t = new Tabel('Riwayat gaji '.$employee->name, $employee->number, [['Bulan', 'tebal'], ['Perusahaan', 'teks'], ['Tanggal gajian', 'tgl'], ['Gaji kotor', 'rp'], ['BPJS', 'rp'], ['PPh 21', 'rp'], ['Pinjaman', 'rp'], ['Diterima', 'rptebal']]);
            foreach ($riwayat as $i) {
                $t->baris[] = [$i->payroll->label(), $i->payroll->client->name, $i->payroll->pay_date, $i->gross, $i->bpjsEmployee(), $i->pph21, $i->loan, $i->net];
            }

            return $t->jawab($r);
        }

        return view('karyawan.show', ['e' => $employee, 'tab' => $tab, 'riwayat' => $riwayat, 'ubah' => $r->user()->editsMaster(), 'gaji' => $r->user()->allowed('gaji'), 'tempat' => $tab === 'pekerjaan' ? Penempatan::data(true) : []]);
    }

    public function berkas(Request $r, Employee $employee)
    {
        abort_unless($employee->doc_path && Storage::disk('local')->exists($employee->doc_path), 404, 'Berkas belum diunggah.');

        return $r->has('unduh') ? Storage::disk('local')->download($employee->doc_path, $employee->doc_name)
            : response()->file(Storage::disk('local')->path($employee->doc_path), ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function unggahBerkas(Request $r, Employee $employee)
    {
        $this->ubah($r);
        $r->validate(['berkas' => self::BERKAS], self::PESAN_BERKAS);
        self::simpanBerkas($employee, $r->file('berkas'));
        ActivityLog::record('Data Karyawan', "Mengunggah berkas {$employee->name}");

        return back()->with('pesan', 'Berkas tersimpan.');
    }

    public function diri(Request $r, Employee $employee)
    {
        $this->ubah($r);
        $this->bersihkan($r);
        $employee->update($r->validate(self::aturanDiri($employee)));
        ActivityLog::record('Data Karyawan', "Mengubah data diri {$employee->name}");

        return back()->with('pesan', 'Data diri tersimpan.');
    }

    public function bank(Request $r, Employee $employee)
    {
        $this->ubah($r);
        $this->bersihkan($r);
        $lama = $employee->account_number;
        $employee->update($r->validate(self::aturanBank()));
        ActivityLog::record('Data Karyawan', "Mengubah bank, pajak, dan BPJS {$employee->name}".($lama !== $employee->account_number ? ', rekening '.samar($lama).' menjadi '.samar($employee->account_number) : ''));

        return back()->with('pesan', 'Data tersimpan.');
    }

    public function gaji(Request $r, Employee $employee)
    {
        $this->ubah($r);
        $this->rupiah($r, Employee::PAY);
        $d = $r->validate(['client_id' => 'required|exists:clients,id', 'location_id' => 'required|exists:locations,id', 'job_type_id' => 'required|exists:job_types,id', 'effective_date' => 'required|date', 'alasan' => 'required|string|max:200',
            'contract_start' => 'nullable|date', 'contract_end' => 'nullable|date|after_or_equal:contract_start', 'pay_type' => 'required|in:bulanan,harian', 'basic' => 'required|integer|min:1'] + array_fill_keys(Employee::PAY, 'integer|max:1000000000'));
        self::periksaTempat($d);
        $pay = collect($d)->only(Employee::PAY)->all();
        DB::transaction(function () use ($employee, $d, $pay, $r) {
            $lama = $employee->basic;
            $employee->update(collect($d)->only(['client_id', 'location_id', 'job_type_id', 'contract_start', 'contract_end', 'pay_type'])->all());
            if ($pay != $employee->only(Employee::PAY)) {
                PerusahaanController::catatGaji($employee, $pay, $d['effective_date'], $d['alasan'], $r->user()->id);
            }
            ActivityLog::record('Data Karyawan', "Mengubah gaji atau penempatan {$employee->name}, gaji pokok ".rp($lama).' menjadi '.rp($pay['basic']).". Alasan: {$d['alasan']}");
        });

        return back()->with('pesan', 'Perubahan tersimpan. Gaji lama tetap ada di riwayat.');
    }

    public function keluar(Request $r, Employee $employee)
    {
        $this->ubah($r);
        $d = $r->validate(['leave_date' => 'required|date|after_or_equal:'.$employee->join_date->toDateString(), 'alasan' => 'required|string|max:200']);
        $employee->update(['leave_date' => $d['leave_date'], 'leave_reason' => $d['alasan']]);
        ActivityLog::record('Data Karyawan', "Mencatat {$employee->name} keluar ".tgl($d['leave_date']).". Alasan: {$d['alasan']}");

        return back()->with('pesan', 'Tercatat keluar '.tgl($d['leave_date']).'. Gaji terakhir dihitung sampai tanggal itu.');
    }

    public function impor()
    {
        $this->ubah(request());

        return view('karyawan.impor', ['klien' => Client::where('is_active', true)->orderBy('name')->pluck('name', 'id')]);
    }

    public function templat()
    {
        $b = new Spreadsheet;
        $s = $b->getActiveSheet()->setTitle('Karyawan');
        $contoh = ['Contoh Nama (hapus baris ini)', '7371000000000000', 'Nama lokasi', 'Security', '2026-01-02', '2026-01-02', '2026-12-31', 'L', 'Makassar', '1995-05-20', '0812', 'Jalan Contoh', '', '', 'Makassar', 'TK/0', '', 'BRI', '000000000000', 'Contoh Nama', '', '', '', '', '', '', '', ''];
        foreach (array_keys(self::IMPOR) as $i => $k) {
            $s->setCellValue([$i + 1, 1], $k);
            $s->setCellValueExplicit([$i + 1, 2], $contoh[$i], DataType::TYPE_STRING);
            $s->getColumnDimensionByColumn($i + 1)->setWidth(max(14, mb_strlen($k) + 3));
        }
        $s->getStyle('A1:AB1')->getFont()->setBold(true);
        $s->getStyle('A1:AB2000')->getNumberFormat()->setFormatCode('@');
        $s->freezePane('B2');

        return Tabel::kirim($b, 'Templat karyawan');
    }

    public function periksaImpor(Request $r)
    {
        $this->ubah($r);
        $r->validate(['client_id' => 'required|exists:clients,id', 'file' => 'required|file|extensions:xlsx,xls|max:10240']);
        $klien = Client::with('locations.jobTypes', 'rates')->find($r->integer('client_id'));
        try {
            $reader = IOFactory::createReaderForFile($r->file('file')->getRealPath());
            $reader->setReadDataOnly(true);
            $baris = $reader->load($r->file('file')->getRealPath())->getActiveSheet()->toArray(null, true, false, false);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => 'File tidak bisa dibaca. Pakai templat yang disediakan.']);
        }
        $judul = array_map(fn ($v) => trim((string) $v), array_shift($baris) ?? []);
        $kolom = [];
        foreach (self::IMPOR as $l => $k) {
            $i = array_search($l, $judul, true);
            if ($i === false && str_ends_with($l, '*')) {
                throw ValidationException::withMessages(['file' => "Kolom \"$l\" tidak ditemukan. Pakai templat yang disediakan."]);
            }
            $kolom[$k] = $i;
        }
        $dipakai = Employee::whereNotNull('nik')->pluck('number', 'nik');
        $hasil = $dilihat = [];
        foreach ($baris as $n => $b) {
            $v = array_map(fn ($i) => $i === false ? null : (trim((string) ($b[$i] ?? '')) ?: null), $kolom);
            if (! array_filter($v) || str_starts_with((string) $v['name'], 'Contoh Nama')) {
                continue;
            }
            $hasil[] = $this->periksaBaris($v, $n + 2, $klien, $dipakai, $dilihat);
        }
        if (! $hasil) {
            throw ValidationException::withMessages(['file' => 'Tidak ada baris yang terisi di file ini.']);
        }
        $r->session()->put('impor', ['klien' => $klien->id, 'baris' => array_values(array_filter(array_map(fn ($h) => $h['salah'] ? null : $h['data'], $hasil)))]);

        return view('karyawan.periksa', ['hasil' => $hasil, 'klien' => $klien, 'file' => $r->file('file')->getClientOriginalName(), 'siap' => collect($hasil)->where('salah', null)->count()]);
    }

    private function periksaBaris(array $v, int $n, Client $klien, $dipakai, array &$dilihat): array
    {
        $salah = [];
        $v['nik'] = preg_replace('/\D/', '', (string) $v['nik']);
        $v['account_number'] = preg_replace('/\D/', '', (string) $v['account_number']) ?: null;
        if (! $v['name']) {
            $salah[] = 'Nama kosong';
        }
        if (strlen($v['nik']) !== 16) {
            $salah[] = 'NIK '.strlen($v['nik']).' digit, seharusnya 16';
        } elseif (isset($dipakai[$v['nik']])) {
            $salah[] = 'NIK sudah dipakai '.$dipakai[$v['nik']];
        } elseif (isset($dilihat[$v['nik']])) {
            $salah[] = 'NIK sama dengan baris '.$dilihat[$v['nik']];
        }
        $dilihat[$v['nik']] ??= $n;
        $lok = $klien->locations->first(fn ($l) => mb_strtolower($l->name) === mb_strtolower((string) $v['lokasi']));
        $jen = $lok?->jobTypes->first(fn ($j) => mb_strtolower($j->name) === mb_strtolower((string) $v['jenis']));
        if (! $lok) {
            $salah[] = 'Lokasi "'.$v['lokasi'].'" tidak ada';
        } elseif (! $jen) {
            $salah[] = 'Jenis "'.$v['jenis'].'" belum terdaftar di lokasi itu';
        }
        foreach (['join_date', 'contract_start', 'contract_end', 'birth_date'] as $k) {
            if ($v[$k] !== null) {
                try {
                    $v[$k] = is_numeric($v[$k]) ? Date::excelToDateTimeObject((float) $v[$k])->format('Y-m-d')
                        : (preg_match('#^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{4})$#', $v[$k], $m) ? Carbon::createStrict((int) $m[3], (int) $m[2], (int) $m[1])->toDateString() : Carbon::parse($v[$k])->toDateString());
                } catch (\Throwable) {
                    $salah[] = 'Tanggal "'.$v[$k].'" tidak terbaca';
                    $v[$k] = null;
                }
            } elseif ($k === 'join_date') {
                $salah[] = 'Tanggal masuk kosong';
            }
        }
        $v['bank'] = $v['bank'] ? collect(Employee::BANKS)->first(fn ($b) => mb_strtolower($b) === mb_strtolower($v['bank'])) ?? ($salah[] = 'Bank harus Mandiri, BRI, atau BNI') : null;
        $v['ptkp'] = $v['ptkp'] ? strtoupper($v['ptkp']) : 'TK/0';
        if (! in_array($v['ptkp'], self::PTKP, true)) {
            $salah[] = 'Status PTKP tidak dikenal';
        }
        $v['gender'] = in_array(strtoupper((string) $v['gender']), ['L', 'P'], true) ? strtoupper($v['gender']) : null;
        $tarif = $jen ? $klien->rates->firstWhere('job_type_id', $jen->id) : null;
        $isi = array_filter(array_map(fn ($k) => $v[$k], Employee::PAY));
        foreach (Employee::PAY as $k) {
            $v[$k] = $isi ? bersih($v[$k]) : ($tarif->$k ?? 0);
        }
        if (! $v['basic'] && $jen) {
            $salah[] = 'Gaji pokok kosong dan tarif jenis ini belum diisi';
        }
        $tampil = ['lokasi' => $v['lokasi'], 'jenis' => $v['jenis']];
        unset($v['lokasi'], $v['jenis']);

        return ['n' => $n, 'data' => $v + ['client_id' => $klien->id, 'location_id' => $lok?->id, 'job_type_id' => $jen?->id, 'pay_type' => $tarif->pay_type ?? 'bulanan'], 'salah' => $salah ? implode('. ', $salah) : null] + $tampil;
    }

    public function simpanImpor(Request $r)
    {
        $this->ubah($r);
        $d = $r->session()->pull('impor');
        if (! $d || ! $d['baris']) {
            return redirect()->route('karyawan.impor')->with('gagal', 'Unggah filenya sekali lagi.');
        }
        DB::transaction(function () use ($d, $r) {
            foreach ($d['baris'] as $b) {
                if (! Employee::where('nik', $b['nik'])->exists()) {
                    self::buat($b, $r->user()->id);
                }
            }
        });
        $n = count($d['baris']);
        ActivityLog::record('Data Karyawan', "Mengimpor $n karyawan ".Client::find($d['klien'])->name);

        return redirect()->route('karyawan', ['perusahaan' => Client::find($d['klien'])->name])->with('pesan', "$n karyawan tersimpan. Berkas PDF tiap orang masih perlu diunggah, saring dengan Belum ada berkas PDF.");
    }
}
