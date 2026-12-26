<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Services\PayrollCalculator;
use App\Support\Tabel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GajiController extends Controller
{
    public function __construct(private PayrollCalculator $calc) {}

    public function index(Request $r)
    {
        $f = $this->saringan($r);
        $rows = $this->penggajian($r, $f)->withCount(['items', 'items as perlu' => fn ($q) => $q->whereNotNull('flags')->whereNull('note')])->withSum('items', 'net')->get();

        return view('gaji.index', ['f' => $f, 'rows' => $rows, 'tunggu' => $this->menunggu($f), 'klien' => Client::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'absen' => Payroll::withCount('items', 'evidences')->where('status', '!=', 'draf')->orderByDesc('pay_date')->get()]);
    }

    /** Perusahaan yang absensinya belum dibuka operasional, untuk tiap bulan pada rentang tanggal gajian. */
    private function menunggu(array $f): Collection
    {
        $rows = collect();
        $b = Carbon::parse($f['dari'])->startOfMonth();
        for ($n = 0; $n < 12 && $b->toDateString() <= $f['sampai']; $n++, $b->addMonth()) {
            $kerja = fn ($q) => $q->workedBetween($b->copy(), $b->copy()->endOfMonth());
            $klien = Client::where('is_active', true)->when($f['perusahaan'], fn ($q, $x) => $q->where('name', 'like', "%$x%"))
                ->whereDoesntHave('payrolls', fn ($q) => $q->where(['year' => $b->year, 'month' => $b->month]))->whereHas('employees', $kerja)->withCount(['employees' => $kerja])->orderBy('name')->get();
            foreach ($klien as $c) {
                $gajian = $b->copy()->day(min($c->payday, $b->daysInMonth));
                if ($gajian->toDateString() >= $f['dari'] && $gajian->toDateString() <= $f['sampai']) {
                    $rows->push((object) ['nama' => $c->name, 'bulan' => Payroll::MONTHS[$b->month].' '.$b->year, 'gajian' => $gajian, 'orang' => $c->employees_count]);
                }
            }
        }

        return $rows;
    }

    public function mulai(Request $r)
    {
        $d = $r->validate(self::BULAN_TAHUN + ['client_id' => 'required|exists:clients,id', 'pay_date' => 'required|date']);
        $p = Payroll::where(['client_id' => $d['client_id'], 'year' => $d['year'], 'month' => $d['month']])->first();
        if (! $p || $p->isDraft()) {
            throw ValidationException::withMessages(['client_id' => 'Masih menunggu absensi. Operasional belum mengirimnya untuk bulan itu.']);
        }
        if ($p->isPaid()) {
            throw ValidationException::withMessages(['client_id' => 'Gaji bulan ini sudah dibayar dan terkunci.']);
        }
        if ($d['pay_date'] < $p->start()->toDateString()) {
            throw ValidationException::withMessages(['pay_date' => 'Tanggal gajian tidak boleh sebelum bulan absensinya.']);
        }
        $p->update(['pay_date' => $d['pay_date']]);

        return redirect()->route('gaji.data', $p);
    }

    private function bukaKunci(Payroll $p): void
    {
        abort_if($p->isDraft(), 409, 'Absensi belum dikirim operasional.');
        abort_if($p->isPaid(), 409, 'Gaji sudah dibayar dan terkunci.');
    }

    public function data(Payroll $payroll)
    {
        abort_if($payroll->isDraft(), 409, 'Absensi belum dikirim operasional.');
        $payroll->load('client', 'sender')->loadCount('items', 'evidences');
        $items = $payroll->items()->with('employee', 'location')->get();
        $kurang = $items->filter(fn ($i) => $i->employee->missing())->count();
        $rek = $items->filter(fn ($i) => blank($i->employee->account_number) || blank($i->employee->bank))->count();
        $tarif0 = $items->filter(fn ($i) => ! $i->employee->basic)->count();

        return view('gaji.data', ['p' => $payroll, 'bahan' => [
            'absensi' => ['Absensi', ($payroll->work_days ? $payroll->work_days.' hari kerja, ' : '').$items->count().' orang, '.$items->filter->hasNote()->count().' dengan catatan. Dikirim '.$payroll->sender?->name.' '.tgl($payroll->sent_at), ['Lengkap', 'ok']],
            'bukti' => ['Bukti absensi', $payroll->evidences_count.' file PDF dari operasional', $payroll->evidences_count ? ['Ada', 'ok'] : ['Belum ada', 'warn']],
            'karyawan' => ['Data karyawan', $items->count().' orang di '.$items->pluck('location_id')->unique()->count().' lokasi', $rek ? [$rek.' tanpa rekening', 'bad'] : ($kurang ? [$kurang.' belum lengkap', 'warn'] : ['Lengkap', 'ok'])],
            'tarif' => ['Tarif gaji', $items->pluck('job_type_id')->unique()->count().' jenis tenaga kerja', $tarif0 ? [$tarif0.' tanpa gaji pokok', 'bad'] : ['Lengkap', 'ok']],
            'aturan' => ['Aturan hitung', 'Potongan absensi, lembur, BPJS, dan cadangan '.$payroll->client->name, ['Lengkap', 'ok']],
        ]]);
    }

    public function lihat(Request $r, Payroll $payroll, string $apa)
    {
        $payroll->load('client');
        $q = fn () => $payroll->items()->with('employee.salaryChanges', 'location', 'jobType')->get()->sortBy(['location.name', 'employee.name'])->values();
        $nama = $payroll->client->name;
        $t = match ($apa) {
            'absensi' => AbsensiController::tabel($payroll, $q()),
            'karyawan' => tap(new Tabel("Data karyawan $nama", $payroll->label(), [['Nomor', 'teks'], ['Nama', 'tebal'], ['Lokasi', 'teks'], ['Jenis tenaga kerja', 'teks'], ['NIK', 'teks'], ['PTKP', 'teks'], ['Gaji pokok', 'rp'], ['Tunjangan', 'rp'], ['Bank', 'teks'], ['Rekening', 'teks'], ['Data', 'lencana']]), function ($t) use ($q, $payroll) {
                foreach ($q() as $i) {
                    $e = $i->employee;
                    $g = $e->payAt($payroll->end());
                    $t->baris[] = [$e->number, $e->name, $i->location->name, $i->jobType->name, $e->nik, $e->ptkp, $g['basic'], array_sum($g) - $g['basic'], $e->bank, $e->account_number, $e->missing() ? [implode(', ', $e->missing()), 'bad'] : ['Lengkap', 'ok']];
                }
            }),
            'tarif' => tap(new Tabel("Tarif gaji $nama", 'berlaku '.$payroll->label(), [['Jenis tenaga kerja', 'tebal'], ['Dibayar', 'teks'], ...array_map(fn ($l) => [$l, 'rp'], array_values(Employee::PAY_LABELS)), ['Orang', 'angka']]), function ($t) use ($payroll) {
                $n = $payroll->items()->selectRaw('job_type_id, count(*) n')->groupBy('job_type_id')->pluck('n', 'job_type_id');
                foreach ($payroll->client->rates()->with('jobType')->get()->sortBy('jobType.name') as $x) {
                    $t->baris[] = [$x->jobType->name, ucfirst($x->pay_type), ...array_map(fn ($k) => $x->$k, Employee::PAY), $n[$x->job_type_id] ?? 0];
                }
                $t->catatan = 'Hitungan memakai gaji di data tiap karyawan. Tarif ini adalah nilai awal saat karyawan dimasukkan.';
            }),
            'aturan' => tap(new Tabel("Aturan hitung $nama", $payroll->label(), [['Aturan', 'tebal'], ['Nilai', 'teks']]), function ($t) use ($payroll) {
                $c = $payroll->client;
                $u = fn ($k) => $c->$k ? 'Rp'.rp($c->$k) : 'Tidak dipotong';
                $p = fn ($k) => angka($c->$k, 3).'%';
                $t->baris = [['Potongan izin per hari', $u('cut_izin')], ['Potongan sakit tanpa surat per hari', $u('cut_sakit')], ['Potongan sakit dengan surat per hari', $u('cut_sakit_surat')], ['Potongan alpa per hari', $u('cut_alpa')], ['Potongan cuti per hari', $u('cut_cuti')],
                    ['Lembur per jam', 'Gaji pokok dibagi '.$c->overtime_divisor], ['JHT', 'Karyawan '.$p('jht_emp').', perusahaan '.$p('jht_com')], ['Jaminan Pensiun', 'Karyawan '.$p('jp_emp').', perusahaan '.$p('jp_com')], ['BPJS Kesehatan', 'Karyawan '.$p('kes_emp').', perusahaan '.$p('kes_com')], ['JKK dan JKM', 'Perusahaan '.$p('jkk_com').' dan '.$p('jkm_com')],
                    ['PPh 21', $c->tax_active ? 'Tarif efektif (TER) tiap bulan, dihitung setahun pada Desember atau bulan keluar' : 'Tidak dipotong'], ['Cadangan THR per orang', 'Rp'.rp($c->reserve_thr)], ['Cadangan kompensasi per orang', 'Rp'.rp($c->reserve_kompensasi)]];
            }),
            default => abort(404),
        };

        return $t->jawab($r) ?? abort(404);
    }

    public function hitung(Payroll $payroll)
    {
        $this->bukaKunci($payroll);
        if ($payroll->items()->whereRelation('employee', 'basic', 0)->exists()) {
            return back()->with('gagal', 'Ada karyawan tanpa gaji pokok. Minta HR melengkapinya di Data Karyawan.');
        }
        $this->calc->calculate($payroll);
        ActivityLog::record('Hitung Gaji', "Menghitung gaji {$payroll->client->name} {$payroll->label()}, total Rp".rp($payroll->items()->sum('net')));

        return redirect()->route('gaji.hitungan', $payroll)->with('pesan', 'Gaji selesai dihitung.');
    }

    public static function tabel(Payroll $p, Collection $items): Tabel
    {
        $t = new Tabel('Hitungan gaji '.$p->client->name, $p->label(), [['Nama', 'tebal'], ['Lokasi', 'teks'], ['Gaji + tunjangan', 'rp'], ['Potongan absen', 'rp'], ['Lembur', 'rp'], ['Tambahan', 'rp'], ['BPJS', 'rp'], ['PPh 21', 'rp'], ['Potongan lain', 'rp'], ['Diterima', 'rptebal']]);
        foreach ($items as $i) {
            $t->baris[] = [$i->employee->name, $i->location->name, $i->wage, $i->absence_cut, $i->overtime, $i->addition, $i->bpjsEmployee(), $i->pph21, $i->loan + $i->other_cut, $i->net];
        }
        $s = fn ($k) => (int) $items->sum($k);
        $t->total = ['Total '.$items->count().' orang', '', $s('wage'), $s('absence_cut'), $s('overtime'), $s('addition'), $s(fn ($i) => $i->bpjsEmployee()), $s('pph21'), $s('loan') + $s('other_cut'), $s('net')];

        return $t;
    }

    public function hitungan(Request $r, Payroll $payroll)
    {
        if (! $payroll->calculated_at || in_array($payroll->status, ['draf', 'terkirim'], true)) {
            return redirect()->route('gaji.data', $payroll);
        }
        $payroll->load('client');
        $items = $payroll->items()->with('employee', 'location')->get()->sortBy(['location.name', 'employee.name'])->values();
        $t = self::tabel($payroll, $items);
        if ($x = $t->jawab($r)) {
            return $x;
        }
        foreach ($items as $n => $i) {
            $t->aksi[$n] = [['Rincian', route('gaji.rincian', $i), '', 'data-muat="'.e(route('gaji.rincian', $i)).'"']];
        }

        return view('gaji.hitungan', ['p' => $payroll, 't' => $t, 'items' => $items, 'perlu' => $items->filter->needsReason()->values(), 'beralasan' => $items->filter(fn ($i) => $i->flags && filled($i->note))->count()]);
    }

    public function rincian(PayrollItem $item)
    {
        return view('gaji.rincian', ['i' => $item->load('employee', 'location', 'jobType', 'payroll.client'), 'kunci' => $item->payroll->isPaid()]);
    }

    public function simpanRincian(Request $r, PayrollItem $item)
    {
        $this->bukaKunci($item->payroll);
        abort_unless($item->payroll->rules, 409);
        $this->rupiah($r, ['loan', 'other_cut', 'addition']);
        $d = $r->validate(['loan' => 'integer|max:1000000000', 'other_cut' => 'integer|max:1000000000', 'addition' => 'integer|max:1000000000', 'note' => 'nullable|string|max:250']);
        $item->fill($d);
        DB::transaction(function () use ($item) {
            $this->calc->recalculate($item);
            $item->payroll->update(['status' => 'dihitung']);
        });
        ActivityLog::record('Hitung Gaji', "Mengubah rincian {$item->employee->name}, {$item->payroll->client->name}. ".($item->note ? "Catatan: {$item->note}" : ''));

        return redirect()->route('gaji.hitungan', $item->payroll)->with('pesan', "Rincian {$item->employee->name} tersimpan. Diterima Rp".rp($item->net).'.');
    }

    public function banding(Request $r, Payroll $payroll)
    {
        abort_unless($payroll->calculated_at, 409, 'Gaji belum dihitung.');
        $payroll->load('client');
        $lalu = $payroll->previous();
        $b = $payroll->items()->with('employee')->get()->keyBy('employee_id');
        $a = $lalu ? $lalu->items()->with('employee')->get()->keyBy('employee_id') : collect();
        $t = new Tabel('Perbandingan gaji '.$payroll->client->name, ($lalu?->label() ?? 'belum ada bulan lalu').' dibanding '.$payroll->label(), [['Nama', 'tebal'], [$lalu?->label() ?? 'Bulan lalu', 'rp'], [$payroll->label(), 'rp'], ['Selisih', 'rptebal'], ['Penyebab', 'teks']]);
        foreach ($b->keys()->merge($a->keys())->unique() as $id) {
            $x = $a[$id] ?? null;
            $y = $b[$id] ?? null;
            $s = ($y->net ?? 0) - ($x->net ?? 0);
            if ($s !== 0) {
                $t->baris[] = [($y ?? $x)->employee->name, $x->net ?? null, $y->net ?? null, $s, $this->sebab($x, $y)];
            }
        }
        usort($t->baris, fn ($p, $q) => abs($q[3]) <=> abs($p[3]));
        $t->total = ['Total', (int) $a->sum('net'), (int) $b->sum('net'), (int) ($b->sum('net') - $a->sum('net')), ''];
        $t->catatan = 'Yang tidak berubah tidak ditampilkan.';

        return $t->jawab($r) ?? view('gaji.banding', ['p' => $payroll, 't' => $t, 'lalu' => $lalu, 'baru' => $b->diffKeys($a)->count(), 'keluar' => $a->diffKeys($b)->count(),
            'naik' => $b->filter(fn ($y, $id) => isset($a[$id]) && $a[$id]->basic !== $y->basic)->count()]);
    }

    private function sebab(?PayrollItem $x, ?PayrollItem $y): string
    {
        if (! $x || ! $y) {
            return $y ? 'Karyawan baru'.($y->paid_days < $y->month_days ? ', '.$y->paid_days.' hari' : '') : 'Tidak ada lagi di perusahaan ini';
        }
        $s = [];
        foreach (['basic' => 'Gaji pokok berubah', 'absence_cut' => 'Potongan absensi', 'overtime' => 'Lembur', 'loan' => 'Pinjaman', 'addition' => 'Tambahan', 'other_cut' => 'Potongan lain', 'pph21' => 'PPh 21', 'paid_days' => null] as $k => $l) {
            if ($l && $x->$k !== $y->$k) {
                $s[] = $l;
            }
        }
        if ($x->allowances() !== $y->allowances()) {
            $s[] = 'Tunjangan berubah';
        }

        return $s ? implode(', ', $s) : 'Hari dibayar atau iuran berubah';
    }

    public function lanjut(Payroll $payroll)
    {
        $this->bukaKunci($payroll);
        abort_unless($payroll->status !== 'terkirim', 409);
        $items = $payroll->items()->get();
        if ($items->contains(fn ($i) => $i->needsReason() || collect($i->flags)->contains('blok', true))) {
            return back()->with('gagal', 'Masih ada yang perlu diperiksa sebelum gaji ditransfer.');
        }
        $payroll->update(['status' => 'siap']);
        ActivityLog::record('Hitung Gaji', "Menyelesaikan pemeriksaan gaji {$payroll->client->name} {$payroll->label()}");

        return redirect()->route('transfer.buka', $payroll)->with('pesan', 'Gaji siap ditransfer.');
    }
}
