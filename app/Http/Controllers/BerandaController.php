<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Http\Request;

class BerandaController extends Controller
{
    public function __invoke(Request $r)
    {
        $u = $r->user();
        $jam = (int) now()->format('G');
        $salam = 'Selamat '.($jam < 11 ? 'pagi' : ($jam < 15 ? 'siang' : ($jam < 18 ? 'sore' : 'malam'))).', '.$u->name;
        $hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][now()->dayOfWeek].', '.tglp(now());
        $umum = compact('salam', 'hari');

        if ($u->isOps()) {
            $klien = Client::where('is_active', true)->when($u->clientIds(), fn ($q, $i) => $q->whereIn('id', $i))
                ->whereDoesntHave('payrolls', fn ($q) => $q->where(['year' => now()->year, 'month' => now()->month]))->orderBy('name')->get();

            return view('beranda.operasional', $umum + ['belum' => $klien,
                'draf' => $this->draf($u)->get(),
                'usulan' => Proposal::with('client', 'location')->where('user_id', $u->id)->latest()->limit(6)->get()]);
        }

        $kurang = Employee::active()->incomplete()->with('client', 'location')->orderBy('name');
        $kontrak = Client::where('is_active', true)->whereBetween('contract_end', [today(), today()->addDays(60)])->withCount(['employees' => fn ($q) => $q->active()])->get();
        if ($u->role === 'hr') {
            return view('beranda.hr', $umum + ['usulan' => Proposal::with('client', 'location', 'employee.location')->where('status', 'menunggu')->oldest()->get(),
                'kurang' => $kurang->limit(8)->get(), 'jumlahKurang' => Employee::active()->incomplete()->count(), 'kontrak' => $kontrak]);
        }

        $papan = Payroll::with('client')->withCount('items')->withSum('items', 'net')->withCount(['items as perlu' => fn ($q) => $q->whereNotNull('flags')->whereNull('note')])
            ->where(['year' => now()->year, 'month' => now()->month])->orderBy('pay_date')->orderBy('id')->get();
        $habis = Employee::active()->whereBetween('contract_end', [today(), today()->addDays(30)])->selectRaw('client_id, count(*) n')->groupBy('client_id')->with('client')->get();

        return view('beranda.keuangan', $umum + ['papan' => $papan, 'habis' => $habis, 'jumlahKurang' => Employee::active()->incomplete()->count(),
            'belumBuka' => Client::where('is_active', true)->whereNotIn('id', $papan->pluck('client_id'))->orderBy('name')->get(),
            'sandi' => $u->isAdmin() ? User::whereNotNull('reset_requested_at')->get() : collect()]);
    }

    private function draf(User $u)
    {
        return Payroll::with('client')->where('status', 'draf')->when($u->clientIds(), fn ($q, $i) => $q->whereIn('client_id', $i))->orderBy('pay_date');
    }
}
