<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Employee;
use App\Models\JobType;
use App\Models\Location;
use App\Models\Rate;
use App\Models\SalaryChange;
use App\Models\Setting;
use App\Services\PayrollCalculator;
use App\Support\Tabel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PerusahaanController extends Controller
{
    public const KAMI = ['company_name', 'company_city', 'company_address', 'company_npwp', 'company_bpjs_tk', 'company_bpjs_kes', 'slip_signer', 'slip_signer_title', 'debit_account_mandiri', 'debit_account_bri', 'debit_account_bni', 'bank_notification_email'];

    private function ubah(Request $r): void
    {
        abort_unless($r->user()->editsMaster(), 403);
    }

    public function index(Request $r)
    {
        $q = trim((string) $r->query('cari'));
        $aktif = $r->query('keadaan', '1');
        $rows = Client::withCount(['locations', 'employees' => fn ($x) => $x->active()])
            ->when($q, fn ($x) => $x->where(fn ($w) => $w->where('name', 'like', "%$q%")->orWhere('code', 'like', "%$q%")))
            ->when($aktif !== '', fn ($x) => $x->where('is_active', (bool) $aktif))->orderBy('name')->get();
        $t = new Tabel('Data Perusahaan', $rows->count().' perusahaan', [['Nama perusahaan', 'tebal'], ['Kode', 'teks'], ['Lokasi', 'angka'], ['Karyawan', 'angka'], ['Tanggal gajian', 'teks'], ['Kontrak sampai', 'tgl'], ['Keadaan', 'lencana']]);
        foreach ($rows as $i => $c) {
            $t->baris[] = [$c->name, $c->code, $c->locations_count, $c->employees_count, $c->payday.' tiap bulan', $c->contract_end,
                ! $c->is_active ? ['Tidak aktif'] : ($c->contract_end?->between(today(), today()->addDays(60)) ? ['Kontrak segera habis', 'warn'] : ($c->contract_end?->isPast() ? ['Kontrak sudah lewat', 'bad'] : ['Aktif', 'ok']))];
            $t->tautan[$i] = route('perusahaan.show', $c);
            $t->aksi[$i] = [['Buka', route('perusahaan.show', $c)]];
        }

        return $t->jawab($r) ?? view('perusahaan.index', compact('t', 'q', 'aktif') + ['jenis' => JobType::where('is_active', true)->orderBy('name')->get(), 'ubah' => $r->user()->editsMaster()]);
    }

    private function aturanProfil(?Client $c = null): array
    {
        return ['name' => ['required', 'string', 'max:120', Rule::unique('clients')->ignore($c)], 'code' => ['required', 'regex:/^[A-Za-z0-9]{2,8}$/', Rule::unique('clients')->ignore($c)],
            'npwp' => 'nullable|string|max:40', 'city' => 'nullable|string|max:80', 'address' => 'nullable|string|max:200', 'contact' => 'nullable|string|max:100', 'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:120', 'payday' => 'required|integer|between:1,31', 'contract_start' => 'nullable|date', 'contract_end' => 'nullable|date|after_or_equal:contract_start'];
    }

    public function store(Request $r)
    {
        $this->ubah($r);
        $d = $r->validate($this->aturanProfil() + ['jenis' => 'array', 'jenis.*' => 'exists:job_types,id']);
        $jenis = $d['jenis'] ?? [];
        unset($d['jenis']);
        $d['code'] = strtoupper($d['code']);
        $c = DB::transaction(function () use ($d, $jenis) {
            $c = Client::create($d);
            foreach ($jenis as $j) {
                $c->rates()->create(['job_type_id' => $j]);
            }

            return $c;
        });
        ActivityLog::record('Data Perusahaan', "Menambah perusahaan {$c->name}");

        return redirect()->route('perusahaan.show', [$c, 'lokasi'])->with('pesan', 'Perusahaan tersimpan. Lanjutkan dengan lokasi kerja.');
    }

    public function show(Request $r, PayrollCalculator $calc, Client $client, string $tab = 'profil')
    {
        abort_unless(in_array($tab, ['profil', 'lokasi', 'jenis', 'pajak', 'aturan'], true), 404);
        $client->load(['locations' => fn ($q) => $q->with('jobTypes')->withCount(['employees' => fn ($x) => $x->active()])->orderBy('name'), 'rates.jobType'])->loadCount(['employees' => fn ($q) => $q->active()]);
        $t = $tab === 'pajak' ? $this->tabelPajak($calc, $client) : null;
        if ($t && ($x = $t->jawab($r))) {
            return $x;
        }
        $perJenis = Employee::active()->where('client_id', $client->id)->selectRaw('job_type_id, count(*) n')->groupBy('job_type_id')->pluck('n', 'job_type_id');

        return view('perusahaan.show', ['c' => $client, 'tab' => $tab, 't' => $t, 'ubah' => $r->user()->editsMaster(), 'perJenis' => $perJenis,
            'jenis' => JobType::where('is_active', true)->orderBy('name')->get(),
            'lama' => $tab === 'pajak' ? $client->payrolls()->whereIn('status', ['dihitung', 'siap'])->get()->filter(fn ($p) => ($p->rules['tax_active'] ?? true) !== $client->tax_active) : collect(),
            'terakhir' => $tab === 'profil' ? $client->payrolls()->withCount('items')->withSum('items', 'net')->orderByDesc('pay_date')->limit(4)->get() : collect()]);
    }

    /** Hitungan PPh 21 sebulan untuk semua karyawan aktif perusahaan ini. */
    private function tabelPajak(PayrollCalculator $calc, Client $c): Tabel
    {
        $t = new Tabel("PPh 21 {$c->name}", 'perkiraan sebulan dari gaji sekarang', [['Nama', 'tebal'], ['Lokasi', 'teks'], ['PTKP', 'teks'], ['Gaji dan tunjangan', 'rp'], ['Ditanggung perusahaan', 'rp'], ['Penghasilan bruto', 'rp'], ['Tarif TER', 'teks'], ['PPh 21', 'rptebal']]);
        $jml = [0, 0, 0, 0];
        foreach ($c->employees()->active()->with('salaryChanges', 'location')->orderBy('name')->get() as $n => $e) {
            $x = $calc->taxPreview($e->setRelation('client', $c));
            $pph = $c->tax_active ? (int) $x['pph'] : 0;
            $t->baris[] = [$e->name, $e->location->name, $e->ptkp, $x['gaji'], $x['iuran'], $x['bruto'], $c->tax_active ? angka($x['rate']).'%' : '–', $pph];
            $t->tautan[$n] = route('karyawan.show', [$e, 'bank']);
            foreach ([$x['gaji'], $x['iuran'], $x['bruto'], $pph] as $k => $v) {
                $jml[$k] += $v;
            }
        }
        $t->total = ['Total '.count($t->baris).' orang', '', '', $jml[0], $jml[1], $jml[2], '', $jml[3]];
        $t->kosong = 'Belum ada karyawan aktif.';

        return $t;
    }

    /** Sekali tekan berlaku untuk semua karyawan perusahaan ini. */
    public function pajak(Request $r, Client $client)
    {
        $this->ubah($r);
        $client->update($r->validate(['tax_active' => 'required|boolean']));
        ActivityLog::record('Data Perusahaan', ($client->tax_active ? 'Menyalakan' : 'Mematikan')." potongan PPh 21 {$client->name}");

        return back()->with('pesan', 'PPh 21 '.($client->tax_active ? 'dipotong' : 'tidak dipotong')." untuk semua karyawan {$client->name}, mulai hitungan gaji berikutnya.");
    }

    public function update(Request $r, Client $client)
    {
        $this->ubah($r);
        $d = $r->validate($this->aturanProfil($client));
        $d['code'] = strtoupper($d['code']);
        $client->update($d);
        ActivityLog::record('Data Perusahaan', "Mengubah profil {$client->name}");

        return back()->with('pesan', 'Profil perusahaan tersimpan.');
    }

    public function aktif(Request $r, Client $client)
    {
        $this->ubah($r);
        if ($client->is_active) {
            $n = $client->employees()->active()->count();
            $p = $client->payrolls()->where('status', '!=', 'dibayar')->count();
            if ($n || $p) {
                return back()->with('gagal', "Belum bisa dinonaktifkan: masih ada $n karyawan aktif dan $p gaji yang belum dibayar.");
            }
        }
        $client->update(['is_active' => ! $client->is_active]);
        ActivityLog::record('Data Perusahaan', ($client->is_active ? 'Mengaktifkan ' : 'Menonaktifkan ').$client->name);

        return back()->with('pesan', $client->is_active ? 'Perusahaan aktif lagi.' : 'Perusahaan dinonaktifkan. Riwayat gajinya tetap ada.');
    }

    public function aturan(Request $r, Client $client)
    {
        $this->ubah($r);
        $uang = ['cut_izin', 'cut_sakit', 'cut_sakit_surat', 'cut_alpa', 'cut_cuti', 'reserve_thr', 'reserve_kompensasi'];
        $persen = ['jht_emp', 'jp_emp', 'kes_emp', 'jht_com', 'jp_com', 'kes_com', 'jkk_com', 'jkm_com'];
        $this->rupiah($r, $uang);
        $r->merge(collect($persen)->mapWithKeys(fn ($k) => [$k => str_replace(',', '.', (string) $r->input($k))])->all());
        $d = $r->validate(array_fill_keys($uang, 'required|integer|max:100000000') + array_fill_keys($persen, 'required|numeric|between:0,20') + ['overtime_divisor' => 'required|integer|between:1,744']);
        $client->update($d);
        ActivityLog::record('Data Perusahaan', "Mengubah aturan hitung {$client->name}");

        return back()->with('pesan', 'Aturan tersimpan dan dipakai pada hitungan berikutnya.');
    }

    public function lokasi(Request $r, Client $client)
    {
        $this->ubah($r);
        $id = $r->integer('id');
        $l = $id ? $client->locations()->findOrFail($id) : new Location(['client_id' => $client->id]);
        $d = $r->validate(['name' => ['required', 'string', 'max:100', Rule::unique('locations')->where('client_id', $client->id)->ignore($l->id)], 'city' => 'nullable|string|max:80', 'pic' => 'nullable|string|max:80',
            'jenis' => 'required|array|min:1', 'jenis.*' => 'exists:job_types,id']);
        DB::transaction(function () use ($l, $d, $client) {
            $l->fill(['name' => $d['name'], 'city' => $d['city'] ?? null, 'pic' => $d['pic'] ?? null])->save();
            $l->jobTypes()->sync($d['jenis']);
            foreach ($d['jenis'] as $j) {
                Rate::firstOrCreate(['client_id' => $client->id, 'job_type_id' => $j]);
            }
        });
        ActivityLog::record('Data Perusahaan', "Menyimpan lokasi {$l->name} di {$client->name}");

        return back()->with('pesan', 'Lokasi tersimpan.');
    }

    public function tarif(Request $r, Client $client)
    {
        $this->ubah($r);
        $this->rupiah($r, Employee::PAY);
        $d = $r->validate(['job_type_id' => 'required|exists:job_types,id', 'pay_type' => 'required|in:bulanan,harian', 'effective_date' => 'required|date', 'terapkan' => 'nullable|boolean', 'basic' => 'required|integer|min:1']
            + array_fill_keys(Employee::PAY, 'integer|max:1000000000'));
        $pay = collect($d)->only(Employee::PAY)->all();
        $n = DB::transaction(function () use ($client, $d, $pay, $r) {
            Rate::updateOrCreate(['client_id' => $client->id, 'job_type_id' => $d['job_type_id']], ['pay_type' => $d['pay_type']] + $pay);
            if (! $r->boolean('terapkan')) {
                return 0;
            }
            $all = Employee::active()->where('client_id', $client->id)->where('job_type_id', $d['job_type_id'])->where('pay_type', $d['pay_type'])->get();
            foreach ($all as $e) {
                self::catatGaji($e, $pay, $d['effective_date'], 'Tarif baru '.$client->name, $r->user()->id);
            }

            return $all->count();
        });
        ActivityLog::record('Data Perusahaan', 'Mengubah tarif '.JobType::find($d['job_type_id'])->name." di {$client->name}".($n ? " dan menerapkannya ke $n karyawan" : ''));

        return back()->with('pesan', $n ? "Tarif tersimpan dan berlaku untuk $n karyawan." : 'Tarif tersimpan untuk karyawan baru.');
    }

    /** Gaji lama tetap tersimpan sebagai riwayat; hitungan memakai gaji yang berlaku di bulan itu. */
    public static function catatGaji(Employee $e, array $pay, string $tanggal, ?string $alasan, ?int $user): void
    {
        if (! $e->salaryChanges()->exists()) {
            $e->salaryChanges()->create(['effective_date' => $e->join_date, 'pay' => $e->only(Employee::PAY), 'reason' => 'Gaji awal', 'user_id' => $user]);
        }
        SalaryChange::updateOrCreate(['employee_id' => $e->id, 'effective_date' => $tanggal.' 00:00:00'], ['pay' => $pay, 'reason' => $alasan, 'user_id' => $user]);
        $e->unsetRelation('salaryChanges');
        $e->update($e->salaryChanges()->orderByDesc('effective_date')->first()->pay);
    }

    public function jenis(Request $r)
    {
        $jenis = JobType::orderBy('name')->get();
        $klien = Rate::selectRaw('job_type_id, count(*) n')->groupBy('job_type_id')->pluck('n', 'job_type_id');
        $orang = Employee::active()->selectRaw('job_type_id, count(*) n')->groupBy('job_type_id')->pluck('n', 'job_type_id');

        return view('perusahaan.jenis', compact('jenis', 'klien', 'orang') + ['ubah' => $r->user()->editsMaster()]);
    }

    public function simpanJenis(Request $r)
    {
        $this->ubah($r);
        $j = $r->integer('id') ? JobType::findOrFail($r->integer('id')) : new JobType;
        $d = $r->validate(['name' => ['required', 'string', 'max:80', Rule::unique('job_types')->ignore($j->id)], 'is_active' => 'required|boolean']);
        $j->fill($d)->save();
        ActivityLog::record('Data Perusahaan', "Menyimpan jenis tenaga kerja {$j->name}");

        return back()->with('pesan', 'Jenis tenaga kerja tersimpan.');
    }

    public function kami(Request $r)
    {
        return view('perusahaan.kami', ['s' => collect(self::KAMI)->mapWithKeys(fn ($k) => [$k => Setting::get($k)]), 'ubah' => $r->user()->isAdmin()]);
    }

    public function simpanKami(Request $r)
    {
        abort_unless($r->user()->isAdmin(), 403);
        $d = $r->validate(array_fill_keys(self::KAMI, 'nullable|string|max:200') + ['company_name' => 'required|string|max:120']);
        foreach ($d as $k => $v) {
            Setting::put($k, $v);
        }
        ActivityLog::record('Data Perusahaan', 'Mengubah identitas perusahaan kami');

        return back()->with('pesan', 'Data perusahaan tersimpan.');
    }
}
