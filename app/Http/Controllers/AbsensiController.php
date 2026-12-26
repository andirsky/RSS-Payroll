<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Evidence;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Services\PayrollCalculator;
use App\Support\Tabel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/** Absensi hanya dibuka, diisi, dilampiri bukti, dan dikirim oleh operasional. Keuangan melihat atau mengembalikan. */
class AbsensiController extends Controller
{
    private const ISIAN = ['izin', 'sakit', 'sakit_surat', 'alpa', 'cuti', 'overtime_hours', 'overtime_amount'];

    private const EXCEL = ['Izin' => 'izin', 'Sakit' => 'sakit', 'Sakit + surat' => 'sakit_surat', 'Alpa' => 'alpa', 'Cuti' => 'cuti', 'Lembur (jam)' => 'overtime_hours', 'Lembur (Rp)' => 'overtime_amount', 'Hari kerja' => 'paid_days'];

    private const HARI_KOSONG = 'Isi dulu hari kerja bulan ini, di atas daftar karyawan.';

    private const TERKIRIM = 'Absensi ini sudah dikirim. Minta keuangan mengembalikannya kalau perlu diubah.';

    public function __construct(private PayrollCalculator $calc) {}

    /** Hanya operasional yang memegang perusahaan ini, dan hanya selama masih draf. */
    private function bolehIsi(Request $r, Payroll $p): void
    {
        abort_unless($r->user()->isOps(), 403, 'Absensi hanya diisi oleh operasional.');
        $this->bolehKlien($r, $p->client_id);
        if (! $p->isDraft()) {
            throw ValidationException::withMessages(['data' => self::TERKIRIM]);
        }
    }

    private function catatanQuery($q)
    {
        return $q->where(fn ($w) => $w->whereRaw('izin + sakit + sakit_surat + alpa + cuti + overtime_hours + overtime_amount > 0'));
    }

    public function index(Request $r)
    {
        $f = $this->saringan($r);
        $k = (string) $r->query('keadaan');
        $rows = $this->penggajian($r, $f)->with('sender')->withCount(['items', 'evidences', 'items as catatan' => fn ($q) => $this->catatanQuery($q)])
            ->when($k === 'draf', fn ($q) => $q->where('status', 'draf'))->when($k === 'terkirim', fn ($q) => $q->where('status', '!=', 'draf'))->get();
        $ids = $r->user()->clientIds();

        return view('absensi.index', ['f' => $f, 'rows' => $rows, 'ops' => $r->user()->isOps(), 'baru' => $r->boolean('baru'),
            'klien' => $r->user()->isOps() ? Client::where('is_active', true)->when($ids, fn ($q) => $q->whereIn('id', $ids))->withCount(['employees' => fn ($q) => $q->active()])->orderBy('name')->get() : collect()]);
    }

    public function store(Request $r)
    {
        abort_unless($r->user()->isOps(), 403, 'Absensi baru hanya dibuka oleh operasional.');
        $d = $r->validate(self::BULAN_TAHUN + ['work_days' => 'required|integer|min:1|max:31', 'pay_date' => 'required|date', 'client_id' => 'required|exists:clients,id']);
        $this->bolehKlien($r, (int) $d['client_id']);
        [$y, $m] = [(int) $d['year'], (int) $d['month']];
        $ada = Payroll::with('client')->where(['client_id' => $d['client_id'], 'year' => $y, 'month' => $m])->first();
        if ($ada) {
            return redirect()->route('absensi.buka', $ada)->with('pesan', "Absensi {$ada->client->name} {$ada->label()} sudah pernah dibuka. Ini isinya.");
        }
        $p = new Payroll(['client_id' => $d['client_id'], 'year' => $y, 'month' => $m, 'pay_date' => $d['pay_date'], 'work_days' => (int) $d['work_days'], 'opened_by' => $r->user()->id, 'status' => 'draf']);
        if ($p->pay_date->lt($p->start())) {
            throw ValidationException::withMessages(['pay_date' => 'Tanggal gajian tidak boleh sebelum bulan absensinya.']);
        }
        if ($p->work_days > $p->end()->day) {
            throw ValidationException::withMessages(['work_days' => $p->label().' hanya '.$p->end()->day.' hari.']);
        }
        if (! Employee::where('client_id', $d['client_id'])->workedBetween($p->start(), $p->end())->exists()) {
            throw ValidationException::withMessages(['client_id' => 'Belum ada karyawan di perusahaan ini pada bulan tersebut.']);
        }
        DB::transaction(function () use ($p) {
            $p->save();
            $this->calc->sync($p);
        });
        ActivityLog::record('Absensi', "Membuka absensi {$p->client->name} {$p->label()}");

        return redirect()->route('absensi.buka', $p)->with('pesan', "Absensi dibuka dengan {$p->work_days} hari kerja untuk semua orang. Isi hanya yang berbeda.");
    }

    public function show(Request $r, Payroll $payroll)
    {
        $this->bolehKlien($r, $payroll->client_id);
        $isi = $r->user()->isOps() && $payroll->isDraft();
        if ($isi) {
            $this->calc->sync($payroll);
        }
        $items = $payroll->items()->with('employee:id,name,number,join_date,leave_date', 'location:id,name', 'jobType:id,name')->get()->sortBy(['location.name', 'employee.name'])->values();
        if ($r->has('unduh')) {
            return $this->tabel($payroll, $items)->jawab($r);
        }

        return view('absensi.show', ['p' => $payroll->load('client', 'sender'), 'items' => $items, 'isi' => $isi, 'ops' => $r->user()->isOps(), 'gaji' => $r->user()->allowed('gaji'),
            'bukti' => $payroll->evidences()->get()->groupBy('employee_id')]);
    }

    public static function tabel(Payroll $p, $items): Tabel
    {
        $t = new Tabel('Absensi '.$p->client->name, $p->label(), [['Nama', 'tebal'], ['Lokasi', 'teks'], ['Jenis tenaga kerja', 'teks'], ['Hari kerja', 'angka'], ['Izin', 'angka'], ['Sakit', 'angka'], ['Sakit + surat', 'angka'], ['Alpa', 'angka'], ['Cuti', 'angka'], ['Lembur (jam)', 'angka'], ['Lembur (Rp)', 'rp']]);
        foreach ($items as $i) {
            $t->baris[] = [$i->employee->name, $i->location->name, $i->jobType->name, $i->paid_days, $i->izin, $i->sakit, $i->sakit_surat, $i->alpa, $i->cuti, $i->overtime_hours, $i->overtime_amount];
        }
        $t->total = ['Total '.$items->count().' orang', '', '', '', ...array_map(fn ($k) => $items->sum($k), ['izin', 'sakit', 'sakit_surat', 'alpa', 'cuti', 'overtime_hours', 'overtime_amount'])];

        return $t;
    }

    /** Simpan draf. Tombol lain (kirim, unggah) juga lewat sini supaya isian yang belum disimpan tidak hilang. */
    public function simpan(Request $r, Payroll $payroll)
    {
        $this->bolehIsi($r, $payroll);
        $this->isi($payroll, json_decode((string) $r->input('data'), true) ?: [], $r->filled('work_days') ? (int) $r->input('work_days') : null);
        if ($r->input('lanjut') === 'kirim' && ! $payroll->work_days) {
            return redirect()->route('absensi.buka', $payroll)->with('gagal', self::HARI_KOSONG);
        }

        return $r->input('lanjut') === 'kirim'
            ? redirect()->route('absensi.buka', $payroll)->with('popup', 'kirim')
            : redirect()->route('absensi')->with('pesan', "Draf absensi {$payroll->client->name} tersimpan. Lanjutkan kapan saja, isian dan buktinya tidak hilang.");
    }

    private function isi(Payroll $p, array $data, ?int $hariKerja = null): void
    {
        $kalender = $p->end()->day;
        if ($hariKerja !== null) {
            if ($hariKerja < 1 || $hariKerja > $kalender) {
                throw ValidationException::withMessages(['data' => "Hari kerja {$p->label()} harus antara 1 dan $kalender."]);
            }
            $p->work_days = $hariKerja;
        }
        $items = $p->items()->with('employee')->get()->keyBy('id');
        $days = $p->baseDays();
        foreach ($items as $id => $i) {
            $v = is_array($data[$id] ?? null) ? $data[$id] : [];
            // Hari kerja mengikuti perusahaan, kecuali operasional menulis angka lain untuk orang ini.
            $ikut = $this->calc->workDays($i->employee, $p);
            $tulis = isset($v['paid_days']) && trim((string) $v['paid_days']) !== '' ? (int) round((float) str_replace(',', '.', (string) $v['paid_days'])) : null;
            if (array_key_exists('paid_days', $v) && $tulis !== $i->paid_days) {
                $i->days_manual = $tulis !== null && $tulis !== $ikut;
                $i->paid_days = max(0, $tulis ?? $ikut);
            }
            if (! $i->days_manual) {
                $i->paid_days = $ikut;
            }
            $i->month_days = $days;
            foreach (self::ISIAN as $k) {
                if (! array_key_exists($k, $v)) {
                    continue;
                }
                $i->$k = $k === 'overtime_amount' ? bersih($v[$k]) : max(0, round((float) str_replace(',', '.', (string) $v[$k]), 1));
            }
            $hari = $i->izin + $i->sakit + $i->sakit_surat + $i->alpa + $i->cuti;
            if ($i->paid_days > $days) {
                throw ValidationException::withMessages(['data' => "Hari kerja {$i->employee->name} melebihi hari kerja perusahaan, yaitu $days hari."]);
            }
            if ($hari > $i->paid_days) {
                throw ValidationException::withMessages(['data' => "Jumlah hari tidak masuk {$i->employee->name} melebihi hari kerjanya, yaitu {$i->paid_days} hari."]);
            }
            if ($i->overtime_hours > 300 || $i->overtime_amount > 100_000_000) {
                throw ValidationException::withMessages(['data' => "Lembur {$i->employee->name} terlalu besar. Periksa lagi isiannya."]);
            }
        }
        DB::transaction(function () use ($items, $p) {
            $items->filter->isDirty()->each->save();
            $p->fill(['saved_at' => now()])->save();
        });
    }

    public function kirim(Request $r, Payroll $payroll)
    {
        $this->bolehIsi($r, $payroll);
        if (! $payroll->work_days) {
            throw ValidationException::withMessages(['data' => self::HARI_KOSONG]);
        }
        $payroll->update(['status' => 'terkirim', 'sent_at' => now(), 'sent_by' => $r->user()->id, 'return_reason' => null]);
        ActivityLog::record('Absensi', "Mengirim absensi {$payroll->client->name} {$payroll->label()} dengan {$payroll->evidences()->count()} bukti PDF");

        return redirect()->route('absensi')->with('pesan', "Absensi {$payroll->client->name} sudah terkirim ke keuangan.");
    }

    public function kembalikan(Request $r, Payroll $payroll)
    {
        abort_unless($r->user()->allowed('gaji'), 403);
        abort_unless(in_array($payroll->status, ['terkirim', 'dihitung', 'siap'], true), 409);
        $d = $r->validate(['alasan' => 'required|string|max:500']);
        $payroll->update(['status' => 'draf', 'return_reason' => $d['alasan'], 'calculated_at' => null]);
        ActivityLog::record('Absensi', "Mengembalikan absensi {$payroll->client->name} {$payroll->label()}. Alasan: {$d['alasan']}");

        return redirect()->route('absensi')->with('pesan', 'Absensi dikembalikan ke operasional.');
    }

    public function templat(Request $r, Payroll $payroll)
    {
        $this->bolehKlien($r, $payroll->client_id);
        $b = new Spreadsheet;
        $s = $b->getActiveSheet()->setTitle('Absensi');
        $s->fromArray(['Nomor', 'Nama', 'Lokasi', ...array_keys(self::EXCEL)], null, 'A1');
        $n = 2;
        foreach ($payroll->items()->with('employee', 'location')->get()->sortBy(['location.name', 'employee.name']) as $i) {
            foreach ([$i->employee->number, $i->employee->name, $i->location->name] as $c => $v) {
                $s->setCellValueExplicit([$c + 1, $n], $v, DataType::TYPE_STRING);
            }
            $c = 4;
            foreach (self::EXCEL as $k) {
                $v = $k === 'paid_days' && ! $i->days_manual ? null : $i->$k;
                $s->setCellValue([$c++, $n], $v ?: null);
            }
            $n++;
        }
        $s->getStyle('A1:K1')->getFont()->setBold(true);
        foreach (range('A', 'K') as $c) {
            $s->getColumnDimension($c)->setAutoSize(true);
        }
        $s->freezePane('C2');

        return Tabel::kirim($b, "Absensi {$payroll->client->name} {$payroll->label()}");
    }

    public function periksaExcel(Request $r, Payroll $payroll)
    {
        $this->bolehIsi($r, $payroll);
        $r->validate(['file' => 'required|file|extensions:xlsx,xls|max:10240']);
        try {
            $reader = IOFactory::createReaderForFile($r->file('file')->getRealPath());
            $reader->setReadDataOnly(true);
            $baris = $reader->load($r->file('file')->getRealPath())->getActiveSheet()->toArray(null, true, false, false);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => 'File tidak bisa dibaca. Pakai templat yang disediakan.']);
        }
        $judul = array_map(fn ($v) => mb_strtolower(trim((string) $v)), array_shift($baris) ?? []);
        $cari = fn ($l) => array_search(mb_strtolower($l), $judul, true);
        if ($cari('Nama') === false) {
            throw ValidationException::withMessages(['file' => 'Kolom Nama tidak ditemukan. Pakai templat yang disediakan.']);
        }
        $items = $payroll->items()->with('employee:id,name,number')->get();
        $hasil = [];
        foreach ($baris as $b) {
            $ambil = fn ($l) => ($i = $cari($l)) === false ? '' : trim((string) ($b[$i] ?? ''));
            $isi = array_filter(array_map($ambil, array_flip(self::EXCEL)), fn ($v) => (float) str_replace(',', '.', $v) > 0);
            if (! $isi) {
                continue;
            }
            $sama = $items->filter(fn ($i) => $ambil('Nomor') !== '' ? $i->employee->number === $ambil('Nomor') : mb_strtolower($i->employee->name) === mb_strtolower($ambil('Nama')));
            $hasil[] = ['nama' => $ambil('Nama'), 'item' => $sama->count() === 1 ? $sama->first()->id : null, 'isi' => $isi];
        }
        if (! $hasil) {
            throw ValidationException::withMessages(['file' => 'Tidak ada angka yang terisi di file ini.']);
        }
        $r->session()->put("absensi.{$payroll->id}", $hasil);

        return view('absensi.periksa', ['p' => $payroll, 'hasil' => $hasil, 'items' => $items->sortBy('employee.name'), 'label' => array_flip(self::EXCEL), 'file' => $r->file('file')->getClientOriginalName()]);
    }

    public function pakaiExcel(Request $r, Payroll $payroll)
    {
        $this->bolehIsi($r, $payroll);
        $hasil = $r->session()->pull("absensi.{$payroll->id}");
        if (! $hasil) {
            return redirect()->route('absensi.buka', $payroll)->with('gagal', 'Unggah file Excelnya sekali lagi.');
        }
        $data = [];
        $lewat = 0;
        foreach ($hasil as $n => $h) {
            $id = $h['item'] ?? (int) $r->input("pilih.$n");
            $id ? $data[$id] = $h['isi'] : $lewat++;
        }
        // Lembur Rp di Excel bisa berupa angka desimal; bulatkan dulu sebelum titiknya dibuang.
        foreach ($data as &$v) {
            if (isset($v['overtime_amount']) && is_numeric($v['overtime_amount'])) {
                $v['overtime_amount'] = (string) round((float) $v['overtime_amount']);
            }
        }
        unset($v);
        $this->isi($payroll, $data);

        return redirect()->route('absensi.buka', $payroll)->with('pesan', count($data).' orang terisi dari Excel.'.($lewat ? " $lewat nama dilewati." : ''));
    }

    public function bukti(Request $r, Payroll $payroll)
    {
        $this->bolehKlien($r, $payroll->client_id);
        $files = $payroll->evidences()->with('employee:id,name', 'user:id,name')->latest('id')->get();

        return view($r->has('popup') ? 'absensi.bukti-popup' : 'absensi.bukti', ['p' => $payroll->load('client'), 'files' => $files, 'pilih' => $files->firstWhere('id', $r->integer('file')) ?? $files->first(), 'isi' => $r->user()->isOps() && $payroll->isDraft(), 'ops' => $r->user()->isOps(),
            'orang' => $payroll->items()->with('employee:id,name')->get()->sortBy('employee.name')->pluck('employee.name', 'employee_id')]);
    }

    public function unggah(Request $r, Payroll $payroll)
    {
        $this->bolehIsi($r, $payroll);
        $d = $r->validate(['file' => 'required|file|mimes:pdf|extensions:pdf|max:10240', 'employee_id' => 'nullable|integer', 'note' => 'nullable|string|max:200']);
        if ($d['employee_id'] ?? null) {
            $payroll->items()->where('employee_id', $d['employee_id'])->firstOrFail();
        }
        $f = $r->file('file');
        $payroll->evidences()->create(['employee_id' => $d['employee_id'] ?? null, 'path' => $f->store("bukti-absensi/{$payroll->id}", 'local'), 'name' => mb_substr($f->getClientOriginalName(), 0, 150), 'size' => $f->getSize(), 'note' => $d['note'] ?? null, 'user_id' => $r->user()->id]);

        return redirect()->route('absensi.bukti', $payroll)->with('pesan', 'Bukti PDF terunggah.');
    }

    public function lihat(Request $r, Evidence $evidence)
    {
        $this->bolehKlien($r, $evidence->payroll->client_id);
        abort_unless(Storage::disk('local')->exists($evidence->path), 404);

        return $r->has('unduh') ? Storage::disk('local')->download($evidence->path, $evidence->name)
            : response()->file(Storage::disk('local')->path($evidence->path), ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function hapus(Request $r, Evidence $evidence)
    {
        $this->bolehIsi($r, $evidence->payroll);
        Storage::disk('local')->delete($evidence->path);
        $evidence->delete();

        return redirect()->route('absensi.bukti', $evidence->payroll_id)->with('pesan', 'Bukti dihapus.');
    }
}
