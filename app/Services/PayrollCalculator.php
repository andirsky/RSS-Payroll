<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\PayoutItem;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Gaji bersih = upah - potongan absensi + lembur + tambahan - BPJS karyawan - PPh 21 - pinjaman - potongan lain.
 * Bruto pajak = upah - potongan absensi + lembur + tambahan + JKK + JKM + BPJS Kesehatan perusahaan, ditambah
 * THR dan kompensasi yang dibayar di bulan yang sama.
 */
class PayrollCalculator
{
    public const BIG_OVERTIME = 1_000_000;

    public const BIG_CHANGE = 20; // persen

    public function __construct(private Pph21Calculator $pph21) {}

    /** Samakan daftar orang di absensi dengan Data Karyawan. Isian yang sudah ada tidak hilang. */
    public function sync(Payroll $payroll): void
    {
        $employees = Employee::with('salaryChanges')->where('client_id', $payroll->client_id)
            ->workedBetween($payroll->start(), $payroll->end())->get()->keyBy('id');
        $items = $payroll->items()->get()->keyBy('employee_id');

        DB::transaction(function () use ($payroll, $employees, $items) {
            $gone = $items->keys()->diff($employees->keys());
            if ($gone->isNotEmpty()) {
                $payroll->items()->whereIn('employee_id', $gone)->delete();
            }
            foreach ($employees as $id => $e) {
                $item = $items[$id] ?? new PayrollItem(['payroll_id' => $payroll->id, 'employee_id' => $id]);
                $item->fill(['location_id' => $e->location_id, 'job_type_id' => $e->job_type_id, 'pay_type' => $e->pay_type, 'month_days' => $payroll->baseDays()]);
                $item->paid_days = $item->days_manual ? min($item->paid_days, $item->month_days) : $this->workDays($e, $payroll);
                if ($item->isDirty()) {
                    $item->save();
                }
            }
        });
    }

    /**
     * Hari kerja satu orang. Bawaannya sama dengan hari kerja perusahaan bulan itu; yang masuk atau keluar
     * di tengah bulan mendapat bagian sebanding, dan bisa diubah operasional.
     */
    public function workDays(Employee $e, Payroll $p): int
    {
        $hadir = $this->calendarDays($e, $p);
        if ($p->work_days === null) {
            return $e->pay_type === 'harian' ? 0 : $hadir;
        }

        return (int) round($p->work_days * $hadir / $p->end()->day);
    }

    private function calendarDays(Employee $e, Payroll $p): int
    {
        $from = $e->join_date->gt($p->start()) ? $e->join_date : $p->start();
        $to = $e->leave_date && $e->leave_date->lt($p->end()) ? $e->leave_date : $p->end();

        return max(0, (int) round($from->startOfDay()->diffInDays($to->startOfDay())) + 1);
    }

    public function calculate(Payroll $payroll): void
    {
        $this->sync($payroll);
        $payroll->load('client');
        $payroll->rules = $payroll->client->only([...Client::RULES, 'tax_active']);
        $items = $payroll->items()->with('employee.salaryChanges')->get();
        $tax = $this->taxHistory($payroll, $items);

        DB::transaction(function () use ($payroll, $items, $tax) {
            foreach ($items as $item) {
                $this->compute($item, $payroll, $tax);
            }
            $this->flag($payroll, $items);
            $items->each->save();
            $payroll->fill(['status' => 'dihitung', 'calculated_at' => now()])->save();
        });
    }

    /** Hitung ulang satu orang setelah pinjaman, potongan, atau tambahannya diubah. */
    public function recalculate(PayrollItem $item): void
    {
        $payroll = $item->payroll;
        $items = new Collection([$item]);
        $item->loadMissing('employee.salaryChanges');
        $this->compute($item, $payroll, $this->taxHistory($payroll, $items));
        $all = $payroll->items()->with('employee')->get()->map(fn ($i) => $i->id === $item->id ? $item : $i);
        $this->flag($payroll, $all);
        $item->save();
    }

    private function compute(PayrollItem $i, Payroll $payroll, array $tax): void
    {
        $e = $i->employee;
        $r = $payroll->rules;
        $pay = $e->payAt($payroll->end());
        $i->fill($pay + ['ptkp' => $e->ptkp, 'bank' => $e->bank, 'account_number' => $e->account_number, 'account_name' => $e->account_name ?: $e->name]);

        $full = array_sum($pay);
        $i->wage = $i->pay_type === 'harian'
            ? round($full * $i->paid_days)
            : ($i->paid_days >= $i->month_days ? $full : round($full / $i->month_days * $i->paid_days));
        $i->absence_cut = 0;
        foreach (array_keys(PayrollItem::DAYS) as $k) {
            // Tenaga harian: hari yang dipotong tidak dibayar, sebesar upah sehari.
            $i->absence_cut += (int) round($i->$k * ($i->pay_type === 'harian' && $r['cut_'.$k] > 0 ? $full : $r['cut_'.$k]));
        }
        $i->overtime = $i->overtime_amount + (int) round($i->overtime_hours * $i->basic / max(1, $r['overtime_divisor']));
        $i->gross = $i->wage - $i->absence_cut + $i->overtime + $i->addition;

        $i->fill($this->iuran($e, $i->pay_type, $i->basic, $r));
        $i->reserve_thr = $i->pay_type === 'bulanan' ? $r['reserve_thr'] : 0;
        $i->reserve_kompensasi = $i->pay_type === 'bulanan' ? $r['reserve_kompensasi'] : 0;

        $npwp = $e->hasNpwp();
        $i->tax_active = $r['tax_active'] ?? true; // diatur per perusahaan
        $i->payout_income = (int) ($tax['payout_month'][$e->id] ?? 0);
        $i->taxable = $i->gross + $i->jkk_com + $i->jkm_com + $i->kes_com + $i->payout_income;
        $last = $payroll->month === 12 || ($e->leave_date && $e->leave_date->between($payroll->start(), $payroll->end()));
        if (! $i->tax_active) {
            $i->ter_rate = null;
            $i->pph21 = 0;
        } elseif ($last) {
            $h = $tax['year'][$e->id] ?? ['taxable' => 0, 'pph' => 0, 'iuran' => 0, 'months' => 0];
            $result = $this->pph21->annual($i->ptkp, $h['taxable'] + $i->taxable - $i->payout_income + ($tax['payout_year'][$e->id] ?? 0),
                $h['iuran'] + $i->jht_emp + $i->jp_emp, $h['months'] + 1, $h['pph'], $npwp);
            $i->ter_rate = null;
            $i->pph21 = (int) round($result['pph']);
        } else {
            $result = $this->pph21->monthly($i->ptkp, $i->taxable, $npwp);
            $i->ter_rate = $result['rate'];
            $i->pph21 = (int) $result['pph'];
        }

        $i->net = $i->gross - $i->bpjsEmployee() - $i->pph21 - $i->loan - $i->other_cut;
    }

    /** @return array<string, int> iuran BPJS karyawan dan perusahaan */
    private function iuran(Employee $e, string $payType, int $basic, array $r): array
    {
        $base = $e->bpjs_base ?? ($payType === 'harian' ? 0 : $basic);
        $tk = $e->tk_active ? $base : 0;
        $jp = min($tk, Setting::number('jp_wage_cap', 10547400));
        $kes = $e->kes_active ? min($base, Setting::number('kes_wage_cap', 12000000)) : 0;

        return collect(['jht_emp' => $tk, 'jht_com' => $tk, 'jkk_com' => $tk, 'jkm_com' => $tk, 'jp_emp' => $jp, 'jp_com' => $jp, 'kes_emp' => $kes, 'kes_com' => $kes])
            ->map(fn ($dasar, $k) => (int) round($dasar * $r[$k] / 100))->all();
    }

    /** Perkiraan PPh 21 sebulan dari gaji sekarang, untuk ditampilkan di data perusahaan. */
    public function taxPreview(Employee $e): array
    {
        $pay = $e->payAt(today());
        $hari = $e->pay_type === 'harian' ? ($e->payrollItems()->latest('id')->value('paid_days') ?: 26) : 1;
        $b = $this->iuran($e, $e->pay_type, $pay['basic'], $e->client->only(Client::RULES));
        $gaji = array_sum($pay) * $hari;
        $iuran = $b['jkk_com'] + $b['jkm_com'] + $b['kes_com'];

        return ['gaji' => $gaji, 'iuran' => $iuran, 'bruto' => $gaji + $iuran, 'hari' => $hari] + $this->pph21->monthly($e->ptkp, $gaji + $iuran, $e->hasNpwp());
    }

    /**
     * Penghasilan dan pajak bulan-bulan sebelumnya di tahun yang sama, untuk perhitungan masa terakhir.
     * Orang yang sama dikenali dari NIK, supaya yang pindah perusahaan tetap dihitung setahun penuh.
     */
    private function taxHistory(Payroll $payroll, Collection $items): array
    {
        $employees = $items->pluck('employee')->keyBy('id');
        $byNik = Employee::whereIn('nik', $employees->pluck('nik')->filter())->pluck('nik', 'id');
        $first = $employees->filter(fn ($e) => filled($e->nik))->mapWithKeys(fn ($e) => [$e->nik => $e->id]);
        $owner = $employees->keys()->mapWithKeys(fn ($id) => [$id => $id])->all();
        foreach ($byNik as $id => $nik) {
            $owner[$id] ??= $first[$nik];
        }
        $ids = array_keys($owner);

        $year = [];
        PayrollItem::query()->join('payrolls', 'payrolls.id', '=', 'payroll_items.payroll_id')
            ->whereIn('employee_id', $ids)->where('year', $payroll->year)->where('month', '<', $payroll->month)
            ->whereIn('status', ['dihitung', 'siap', 'dibayar'])
            ->groupBy('employee_id')
            ->selectRaw('employee_id, sum(taxable - payout_income) as taxable, sum(pph21) as pph, sum(jht_emp + jp_emp) as iuran, count(distinct month) as months')
            ->toBase()->get()
            ->each(function ($r) use (&$year, $owner) {
                $o = $owner[$r->employee_id];
                foreach (['taxable', 'pph', 'iuran', 'months'] as $k) {
                    $year[$o][$k] = ($year[$o][$k] ?? 0) + (float) $r->$k;
                }
            });

        $month = $yearly = [];
        PayoutItem::query()->join('payouts', 'payouts.id', '=', 'payout_items.payout_id')
            ->whereIn('employee_id', $ids)->whereBetween('pay_date', [$payroll->start()->startOfYear(), $payroll->end()])
            ->toBase()->get(['employee_id', 'amount', 'pay_date'])
            ->each(function ($r) use (&$month, &$yearly, $owner, $payroll) {
                $o = $owner[$r->employee_id];
                $yearly[$o] = ($yearly[$o] ?? 0) + $r->amount;
                if (substr($r->pay_date, 0, 10) >= $payroll->start()->toDateString()) {
                    $month[$o] = ($month[$o] ?? 0) + $r->amount;
                }
            });

        return ['year' => $year, 'payout_month' => $month, 'payout_year' => $yearly];
    }

    /** Tandai yang tidak biasa. "blok" harus diperbaiki, selain itu cukup diberi alasan. */
    private function flag(Payroll $payroll, Collection $items): void
    {
        $before = ($prev = $payroll->previous()) ? $prev->items()->get()->keyBy('employee_id') : collect();
        $accounts = $items->filter(fn ($i) => filled($i->account_number))->groupBy(fn ($i) => $i->bank.$i->account_number);

        foreach ($items as $i) {
            $f = [];
            $add = function (string $t, bool $blok = false) use (&$f) {
                $f[] = ['t' => $t, 'blok' => $blok];
            };
            if (blank($i->account_number) || blank($i->bank)) {
                $add('Rekening belum diisi', true);
            }
            if ($i->net <= 0) {
                $add('Gaji diterima nol atau minus', true);
            }
            if ($i->pay_type === 'harian' && $i->paid_days < 1) {
                $add('Hari kerja belum diisi');
            }
            if ($old = $before[$i->employee_id] ?? null) {
                $a = array_sum($old->only(Employee::PAY));
                $b = array_sum($i->only(Employee::PAY));
                if ($a > 0 && abs($b - $a) / $a * 100 >= self::BIG_CHANGE) {
                    $add('Gaji dan tunjangan '.($b > $a ? 'naik ' : 'turun ').round(abs($b - $a) / $a * 100).'% dari bulan lalu');
                }
            }
            if ($i->overtime >= self::BIG_OVERTIME) {
                $add('Lembur Rp'.rp($i->overtime).', jauh di atas biasanya');
            }
            $same = $accounts[$i->bank.$i->account_number] ?? collect();
            if ($same->count() > 1) {
                $add('Rekening sama dengan '.$same->where('employee_id', '!=', $i->employee_id)->map(fn ($x) => $x->employee->name)->join(', '));
            }
            $i->flags = $f ?: null;
        }
    }
}
