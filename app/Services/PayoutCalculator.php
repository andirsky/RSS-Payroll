<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Payout;
use App\Models\PayoutItem;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** THR dan kompensasi PKWT. Karyawan harian tidak ikut. */
class PayoutCalculator
{
    /** Isi ulang daftar penerima. Jumlah yang sudah diubah manual tetap dipertahankan. */
    public function fill(Payout $payout): int
    {
        $people = $payout->type === 'thr' ? $this->thr($payout) : $this->kompensasi($payout);
        $old = $payout->items()->get()->keyBy('employee_id');

        DB::transaction(function () use ($payout, $people, $old) {
            $payout->items()->whereNotIn('employee_id', array_column($people, 'employee_id'))->delete();
            foreach ($people as $p) {
                $item = $old[$p['employee_id']] ?? new PayoutItem(['payout_id' => $payout->id]);
                $edited = $item->exists && $item->amount !== $item->calculated;
                $item->fill($p);
                $item->amount = $edited ? $item->amount : $p['calculated'];
                $item->save();
            }
        });

        return count($people);
    }

    private function thr(Payout $payout): array
    {
        $date = $payout->to_date;
        $rows = [];
        foreach ($this->employees($payout)->where('join_date', '<=', $date)
            ->where(fn ($q) => $q->whereNull('leave_date')->orWhere('leave_date', '>=', $date))->get() as $e) {
            $months = (int) floor($e->join_date->diffInMonths($date));
            if ($months >= 1) {
                $rows[] = $this->row($e, $e->join_date, $date, min(12, $months));
            }
        }

        return $rows;
    }

    private function kompensasi(Payout $payout): array
    {
        $rows = [];
        $paid = PayoutItem::whereHas('payout', fn ($q) => $q->where('type', 'kompensasi')->where('client_id', $payout->client_id)->whereKeyNot($payout->id))
            ->get(['employee_id', 'start_date'])->map(fn ($i) => $i->employee_id.$i->start_date->toDateString())->flip();
        foreach ($this->employees($payout)->whereNotNull('contract_start')->get() as $e) {
            $end = $e->leave_date && (! $e->contract_end || $e->leave_date->lt($e->contract_end)) ? $e->leave_date : $e->contract_end;
            if (! $end || $end->lt($payout->from_date) || $end->gt($payout->to_date) || isset($paid[$e->id.$e->contract_start->toDateString()])) {
                continue;
            }
            $months = self::contractMonths($e->contract_start, $end);
            if ($months >= 1) {
                $rows[] = $this->row($e, $e->contract_start, $end, $months);
            }
        }

        return $rows;
    }

    /** Masa kontrak dalam bulan; sisa hari dibagi 30. 10 Nov sampai 31 Des = 1 bulan 22 hari = 1,73. */
    public static function contractMonths(CarbonInterface $start, CarbonInterface $end): float
    {
        $stop = $end->toImmutable()->addDay();
        $whole = (int) floor($start->diffInMonths($stop));
        $days = (int) round($start->toImmutable()->addMonthsNoOverflow($whole)->diffInDays($stop));

        return round($whole + $days / 30, 2);
    }

    private function row(Employee $e, CarbonInterface $start, CarbonInterface $end, float $months): array
    {
        $base = $e->fixedPay($end);

        return ['employee_id' => $e->id, 'start_date' => $start, 'end_date' => $end, 'months' => $months, 'base' => $base,
            'calculated' => (int) round($base * $months / 12), 'bank' => $e->bank, 'account_number' => $e->account_number, 'account_name' => $e->account_name ?: $e->name];
    }

    private function employees(Payout $payout)
    {
        return Employee::with('salaryChanges')->where('client_id', $payout->client_id)->where('pay_type', 'bulanan')->orderBy('name');
    }
}
