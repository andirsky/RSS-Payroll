<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\Setting;
use App\Services\BankExportService;
use App\Support\BuktiTransfer;
use App\Support\Tabel;
use Illuminate\Http\Request;

class TransferController extends Controller
{
    public function index(Request $r)
    {
        $f = $this->saringan($r);

        return view('transfer.index', ['f' => $f, 'rows' => $this->penggajian($r, $f)->withCount('items', 'proofs')->withSum('items', 'net')->where('status', '!=', 'draf')->get()]);
    }

    private function siap(Payroll $p): void
    {
        abort_unless(in_array($p->status, ['siap', 'dibayar'], true), 409, 'Hitungan gaji belum selesai diperiksa.');
    }

    public function show(Payroll $payroll)
    {
        if (! in_array($payroll->status, ['siap', 'dibayar'], true)) {
            return redirect()->route('gaji.data', $payroll)->with('gagal', 'Selesaikan hitungan gajinya dulu.');
        }
        $payroll->load('client', 'proofs')->loadCount('items');

        return view('transfer.show', ['p' => $payroll, 'bank' => self::perBank($payroll->items()->toBase()->selectRaw('bank, count(*) as n, sum(net) as jumlah')->groupBy('bank')->get())]);
    }

    public static function perBank($rows)
    {
        return $rows->sortByDesc('n')->map(fn ($b) => (object) ['bank' => $b->bank, 'n' => (int) $b->n, 'jumlah' => (int) $b->jumlah, 'asal' => Setting::get('debit_account_'.strtolower($b->bank))])->values();
    }

    private function penerima(Payroll $p, string $bank)
    {
        abort_unless(isset(BankExportService::BANKS[$bank]), 404);

        return $p->items()->with('payroll.client', 'employee:id,name')->where('bank', $bank)->get()->sortBy('employee.name')->values();
    }

    public function isi(Request $r, Payroll $payroll, string $bank)
    {
        $this->siap($payroll);
        $rows = $this->penerima($payroll, $bank);
        $t = new Tabel("Isi file $bank ".$payroll->client->name, $rows->count().' rekening, Rp'.rp($rows->sum('net')), [['Atas nama', 'tebal'], ['Karyawan', 'teks'], ['Rekening', 'teks'], ['Jumlah', 'rptebal']],
            $rows->map(fn (PayrollItem $i) => [$i->account_name, $i->employee->name, $i->account_number, $i->net])->all(), ['Total', '', '', (int) $rows->sum('net')]);

        return $t->jawab($r) ?? abort(404);
    }

    public function file(BankExportService $bank_, Payroll $payroll, string $bank)
    {
        $this->siap($payroll);
        $payroll->load('client');
        $f = $bank_->export($bank, $this->penerima($payroll, $bank), $payroll->pay_date, "Gaji {$payroll->client->name} {$payroll->label()}");
        ActivityLog::record('Transfer Bank', "Mengunduh file transfer $bank {$payroll->client->name} {$payroll->label()}");

        return response()->streamDownload(fn () => print ($f['content']), $f['filename']);
    }

    public function dibayar(Request $r, Payroll $payroll)
    {
        abort_unless($payroll->status === 'siap', 409);
        BuktiTransfer::bayar($r, $payroll);
        ActivityLog::record('Transfer Bank', "Menandai gaji {$payroll->client->name} {$payroll->label()} sudah dibayar dengan ".count($r->file('files')).' bukti transfer');

        return redirect()->route('transfer.buka', $payroll)->with('pesan', 'Gaji sudah ditandai dibayar dan terkunci. Slip bisa dicetak.');
    }

    public function bukti(Payroll $payroll)
    {
        $payroll->load('client');

        return BuktiTransfer::unduh($payroll, "Bukti transfer {$payroll->client->name} {$payroll->label()}");
    }

    public function bukaKunci(Request $r, Payroll $payroll)
    {
        abort_unless($r->user()->isAdmin(), 403, 'Kunci gaji hanya bisa dibuka admin.');
        abort_unless($payroll->isPaid(), 409);
        $d = $r->validate(['alasan' => 'required|string|min:10|max:500']);
        $payroll->update(['status' => 'dihitung', 'paid_date' => null, 'paid_by' => null]);
        ActivityLog::record('Transfer Bank', "Membuka kunci gaji {$payroll->client->name} {$payroll->label()}. Alasan: {$d['alasan']}");

        return redirect()->route('gaji.hitungan', $payroll)->with('pesan', 'Kunci dibuka. Bukti transfer lama tetap tersimpan.');
    }
}
