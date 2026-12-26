<?php

namespace App\Http\Controllers;

use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\Setting;
use App\Support\Arsip;
use App\Support\Slip;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

class SlipController extends Controller
{
    public function index(Request $r)
    {
        $f = $this->saringan($r);

        return view('slip.index', ['f' => $f, 'rows' => $this->penggajian($r, $f)->withCount('items')->withSum('items', 'net')->where('status', '!=', 'draf')->get()]);
    }

    private function items(Payroll $p)
    {
        return $p->items()->with('employee', 'location', 'jobType')->get()->sortBy(['location.name', 'employee.name'])->values();
    }

    public function show(Request $r, Payroll $payroll)
    {
        if (! $payroll->isPaid()) {
            return redirect()->route('slip')->with('gagal', 'Slip bisa dicetak setelah gaji dibayar.');
        }
        $items = $this->items($payroll->load('client'));

        return view('slip.show', ['p' => $payroll, 'items' => $items, 'i' => $items->firstWhere('id', $r->integer('orang')) ?? $items->first(), 'pt' => Setting::get('company_name'), 'rar' => Arsip::rar() !== null]);
    }

    /** Slip satu orang sebagai PDF: dibuka di browser untuk dicetak, atau diunduh. */
    public function pdf(Request $r, Payroll $payroll, PayrollItem $item)
    {
        abort_unless($payroll->isPaid(), 409, 'Slip bisa dicetak setelah gaji dibayar.');
        abort_unless($item->payroll_id === $payroll->id, 404);
        $isi = Slip::pdf(Slip::gaji($item->load('employee', 'location', 'jobType'), $payroll->load('client')), (string) Setting::get('company_name'));

        return response($isi, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => HeaderUtils::makeDisposition($r->has('unduh') ? 'attachment' : 'inline', $n = Slip::namaFile($item->employee), Str::ascii(str_replace('%', '', $n)))]);
    }

    /** Semua slip dalam satu RAR, satu file PDF per orang. */
    public function semua(Request $r, Payroll $payroll)
    {
        abort_unless($payroll->isPaid(), 409, 'Slip bisa dicetak setelah gaji dibayar.');
        $pt = (string) Setting::get('company_name');
        $items = $this->items($payroll->load('client'))->when($r->integer('lokasi'), fn ($c, $l) => $c->where('location_id', $l));

        return Arsip::unduh("Slip gaji {$payroll->client->name} {$payroll->label()}", $items->mapWithKeys(fn ($i) => [Slip::namaFile($i->employee) => fn () => Slip::pdf(Slip::gaji($i, $payroll), $pt)]));
    }
}
