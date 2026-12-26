<?php

namespace App\Http\Controllers;

use App\Models\Payroll;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

abstract class Controller
{
    /** Rentang tanggal gajian dan nama perusahaan yang diketik di atas tabel. Bawaannya bulan ini. */
    protected function saringan(Request $r, ?string $dari = null, ?string $sampai = null): array
    {
        $tgl = function (?string $v, string $bawaan) {
            try {
                return $v ? Carbon::createFromFormat('Y-m-d', $v)->toDateString() : $bawaan;
            } catch (\Throwable) {
                return $bawaan;
            }
        };

        return [
            'dari' => $tgl($r->query('dari'), $dari ?? today()->startOfMonth()->toDateString()),
            'sampai' => $tgl($r->query('sampai'), $sampai ?? today()->endOfMonth()->toDateString()),
            'perusahaan' => mb_substr(trim((string) $r->query('perusahaan')), 0, 100),
        ];
    }

    /** Penggajian menurut saringan, sekaligus dibatasi pada perusahaan yang boleh dilihat pengguna. */
    protected function penggajian(Request $r, array $f)
    {
        return Payroll::with('client')->whereBetween('pay_date', [$f['dari'].' 00:00:00', $f['sampai'].' 23:59:59'])
            ->when($f['perusahaan'], fn ($q, $n) => $q->whereRelation('client', 'name', 'like', "%$n%"))
            ->when($r->user()->clientIds(), fn ($q, $ids) => $q->whereIn('client_id', $ids))
            ->orderByDesc('pay_date')->orderBy('id');
    }

    protected function bolehKlien(Request $r, int $clientId): void
    {
        abort_unless($r->user()->canSeeClient($clientId), 403);
    }

    /** Aturan isian bulan dan tahun di popup. */
    protected const BULAN_TAHUN = ['month' => 'required|integer|between:1,12', 'year' => 'required|integer|between:2020,2100'];

    protected function rupiah(Request $r, array $keys): void
    {
        $r->merge(collect($keys)->mapWithKeys(fn ($k) => [$k => bersih($r->input($k))])->all());
    }
}
