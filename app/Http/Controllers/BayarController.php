<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Payout;
use App\Models\Payroll;
use App\Models\Setting;
use App\Services\BankExportService;
use App\Services\PayoutCalculator;
use App\Support\Arsip;
use App\Support\BuktiTransfer;
use App\Support\Slip;
use App\Support\Tabel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** THR dan kompensasi: dihitung, ditransfer, lalu dicetak slipnya, terpisah dari gaji bulanan. */
class BayarController extends Controller
{
    public function __construct(private PayoutCalculator $calc) {}

    public function thr(Request $r)
    {
        return $this->daftar($r, 'thr');
    }

    public function kompensasi(Request $r)
    {
        return $this->daftar($r, 'kompensasi');
    }

    private function daftar(Request $r, string $type)
    {
        $f = $this->saringan($r, today()->subMonths(3)->startOfMonth()->toDateString(), today()->addMonths(3)->endOfMonth()->toDateString());

        return view('bayar.index', ['type' => $type, 'f' => $f, 'klien' => Client::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'rows' => Payout::with('client')->withCount('items', 'proofs')->withSum('items', 'amount')->where('type', $type)->whereBetween('pay_date', [$f['dari'].' 00:00:00', $f['sampai'].' 23:59:59'])
                ->when($f['perusahaan'], fn ($q, $n) => $q->whereRelation('client', 'name', 'like', "%$n%"))->orderByDesc('pay_date')->get()]);
    }

    public function store(Request $r, string $type)
    {
        $d = $r->validate(['client_id' => 'required|exists:clients,id', 'to_date' => 'required|date', 'pay_date' => 'required|date'] + ($type === 'thr' ? ['title' => 'required|string|max:80'] : ['from_date' => 'required|date|before_or_equal:to_date']));
        $p = DB::transaction(function () use ($d, $type) {
            $p = Payout::create($d + ['type' => $type, 'title' => 'Kontrak berakhir '.tgl($d['from_date'] ?? null).' sampai '.tgl($d['to_date']), 'status' => 'dihitung']);
            if (! $this->calc->fill($p)) {
                throw ValidationException::withMessages(['client_id' => $type === 'thr' ? 'Tidak ada karyawan yang berhak menerima THR.' : 'Tidak ada kontrak yang berakhir pada rentang tanggal ini, atau semuanya sudah dihitung.']);
            }

            return $p;
        });
        ActivityLog::record($p->label(), "Menghitung {$p->label()} {$p->client->name}, {$p->title}");

        return redirect()->route('bayar.buka', $p)->with('pesan', $p->label().' selesai dihitung.');
    }

    public function show(Request $r, Payout $payout)
    {
        $payout->load('client', 'items.employee.jobType');
        $items = $payout->items->sortBy('employee.name')->values();
        if ($r->has('unduh')) {
            $t = new Tabel($payout->label().' '.$payout->client->name, $payout->title, [['Nama', 'tebal'], ['Jenis tenaga kerja', 'teks'], ['Mulai', 'tgl'], ['Sampai', 'tgl'], ['Bulan', 'angka'], ['Upah tetap', 'rp'], ['Hasil hitung', 'rp'], ['Dibayar', 'rptebal'], ['Catatan', 'teks']]);
            foreach ($items as $i) {
                $t->baris[] = [$i->employee->name, $i->employee->jobType->name, $i->start_date, $i->end_date, $i->months, $i->base, $i->calculated, $i->amount, $i->note];
            }
            $t->total = ['Total '.$items->count().' orang', '', '', '', '', '', (int) $items->sum('calculated'), (int) $items->sum('amount'), ''];

            return $t->jawab($r);
        }

        return view('bayar.show', ['p' => $payout, 'items' => $items, 'cadangan' => $this->cadangan($payout), 'pajak' => $this->pajak($payout)]);
    }

    /** PPh 21 atas THR/kompensasi dipotong di gaji bulan pembayarannya. Ingatkan kalau gaji itu sudah lebih dulu dihitung. */
    private function pajak(Payout $p): ?string
    {
        $g = Payroll::where(['client_id' => $p->client_id, 'year' => $p->pay_date->year, 'month' => $p->pay_date->month])->first();
        if (! $g || ! $g->calculated_at || $p->isPaid()) {
            return null;
        }
        if (! $p->client->tax_active) {
            return null;
        }
        if ($g->isPaid()) {
            return "Gaji {$g->label()} sudah dibayar, jadi PPh 21 atas {$p->label()} ini belum terpotong. Bayarkan di bulan berikutnya, atau minta admin membuka kunci gajinya lalu hitung ulang.";
        }
        $beda = $g->items()->join('payout_items as o', fn ($j) => $j->on('o.employee_id', '=', 'payroll_items.employee_id')->where('o.payout_id', $p->id))->where('o.amount', '>', 0)->whereColumn('payout_income', '<', 'o.amount')->exists();

        return $beda ? "Gaji {$g->label()} dihitung sebelum {$p->label()} ini. Tekan Hitung ulang di menu Hitung Gaji supaya PPh 21-nya ikut terpotong." : null;
    }

    /** Cadangan yang sudah disisihkan tiap bulan untuk orang-orang ini, selama masa hitungannya. */
    private function cadangan(Payout $p): int
    {
        $k = 'reserve_'.$p->type;

        return (int) DB::table('payroll_items as i')->join('payrolls as p', 'p.id', '=', 'i.payroll_id')->join('payout_items as o', fn ($j) => $j->on('o.employee_id', '=', 'i.employee_id')->where('o.payout_id', $p->id))
            ->whereIn('p.status', ['dihitung', 'siap', 'dibayar'])->whereColumn('p.pay_date', '>=', 'o.start_date')->whereColumn('p.pay_date', '<=', 'o.end_date')
            ->when($p->type === 'thr', fn ($q) => $q->where('p.pay_date', '>', $p->to_date->subYear()))->sum("i.$k");
    }

    private function bukaKunci(Payout $p): void
    {
        abort_if($p->isPaid(), 409, 'Sudah dibayar dan terkunci.');
    }

    /** Jumlah kompensasi boleh diubah manual; hasil hitungnya tetap tersimpan sebagai pembanding. */
    public function simpan(Request $r, Payout $payout)
    {
        $this->bukaKunci($payout);
        abort_unless($payout->type === 'kompensasi', 403);
        $data = json_decode((string) $r->input('data'), true) ?: [];
        $ubah = 0;
        DB::transaction(function () use ($payout, $data, &$ubah) {
            foreach ($payout->items()->with('employee:id,name')->get() as $i) {
                if (! isset($data[$i->id])) {
                    continue;
                }
                $i->amount = min(1_000_000_000, bersih($data[$i->id]['amount'] ?? $i->amount));
                $i->note = mb_substr(trim((string) ($data[$i->id]['note'] ?? '')), 0, 200) ?: null;
                if ($i->isDirty('amount')) {
                    ActivityLog::record('Kompensasi', "Mengubah kompensasi {$i->employee->name} dari Rp".rp($i->getOriginal('amount')).' menjadi Rp'.rp($i->amount).($i->note ? ". Catatan: {$i->note}" : ''));
                    $ubah++;
                }
                $i->isDirty() && $i->save();
            }
        });

        return $r->input('lanjut') ? redirect()->route('bayar.transfer', $payout) : back()->with('pesan', $ubah ? "$ubah jumlah kompensasi diubah." : 'Tersimpan.');
    }

    public function hitung(Payout $payout)
    {
        $this->bukaKunci($payout);
        $this->calc->fill($payout);

        return back()->with('pesan', 'Dihitung ulang dari Data Karyawan. Jumlah yang Anda ubah sendiri tetap dipakai.');
    }

    public function hapus(Payout $payout)
    {
        $this->bukaKunci($payout);
        ActivityLog::record($payout->label(), "Membatalkan hitungan {$payout->label()} {$payout->client->name}, {$payout->title}");
        $payout->delete();

        return redirect()->route($payout->type)->with('pesan', 'Hitungan dibatalkan.');
    }

    public function transfer(Payout $payout)
    {
        $payout->load('client', 'proofs')->loadCount('items');
        if ($n = $payout->items()->where('amount', '>', 0)->where(fn ($q) => $q->whereNull('bank')->orWhereNull('account_number'))->count()) {
            return redirect()->route('bayar.buka', $payout)->with('gagal', "$n orang belum punya rekening. Lengkapi di Data Karyawan, lalu tekan Hitung ulang.");
        }

        return view('bayar.transfer', ['p' => $payout, 'bank' => TransferController::perBank($payout->items()->where('amount', '>', 0)->toBase()->selectRaw('bank, count(*) as n, sum(amount) as jumlah')->groupBy('bank')->get())]);
    }

    public function file(BankExportService $export, Payout $payout, string $bank)
    {
        abort_unless(isset(BankExportService::BANKS[$bank]), 404);
        $payout->load('client');
        $rows = $payout->items()->with('payout.client')->where('bank', $bank)->where('amount', '>', 0)->orderBy('account_name')->get();
        $f = $export->export($bank, $rows, $payout->pay_date, "{$payout->label()} {$payout->client->name} ".tgl($payout->pay_date));
        ActivityLog::record($payout->label(), "Mengunduh file transfer $bank {$payout->label()} {$payout->client->name}");

        return response()->streamDownload(fn () => print ($f['content']), $f['filename']);
    }

    public function dibayar(Request $r, Payout $payout)
    {
        $this->bukaKunci($payout);
        abort_unless($payout->items()->where('amount', '>', 0)->exists(), 409);
        BuktiTransfer::bayar($r, $payout);
        ActivityLog::record($payout->label(), "Menandai {$payout->label()} {$payout->client->name} sudah dibayar");

        return redirect()->route('bayar.transfer', $payout)->with('pesan', $payout->label().' sudah ditandai dibayar dan terkunci.');
    }

    public function bukti(Payout $payout)
    {
        $payout->load('client');

        return BuktiTransfer::unduh($payout, "Bukti transfer {$payout->label()} {$payout->client->name}");
    }

    public function slip(Payout $payout)
    {
        abort_unless($payout->isPaid(), 409, 'Slip bisa dicetak setelah dibayar.');

        $pt = (string) Setting::get('company_name');
        $payout->load('client');
        $items = $payout->items()->with('employee.jobType')->where('amount', '>', 0)->get();

        return Arsip::unduh("Slip {$payout->label()} {$payout->client->name}", $items->mapWithKeys(fn ($i) => [Slip::namaFile($i->employee) => fn () => Slip::pdf(Slip::bayar($i, $payout), $pt)]));
    }
}
