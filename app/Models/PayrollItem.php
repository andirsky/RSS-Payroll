<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollItem extends Model
{
    public const DAYS = ['izin' => 'Izin', 'sakit' => 'Sakit', 'sakit_surat' => 'Sakit + surat', 'alpa' => 'Alpa', 'cuti' => 'Cuti'];

    protected $guarded = ['id'];

    protected $casts = ['izin' => 'float', 'sakit' => 'float', 'sakit_surat' => 'float', 'alpa' => 'float', 'cuti' => 'float', 'overtime_hours' => 'float', 'ter_rate' => 'float', 'flags' => 'array', 'days_manual' => 'boolean', 'tax_active' => 'boolean'];

    protected $attributes = ['days_manual' => false, 'tax_active' => true];

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function jobType(): BelongsTo
    {
        return $this->belongsTo(JobType::class);
    }

    public function allowances(): int
    {
        return $this->allow_position + $this->allow_meal + $this->allow_transport + $this->allow_comm + $this->allow_other;
    }

    public function bpjsEmployee(): int
    {
        return $this->jht_emp + $this->jp_emp + $this->kes_emp;
    }

    public function bpjsCompany(): int
    {
        return $this->jht_com + $this->jp_com + $this->kes_com + $this->jkk_com + $this->jkm_com;
    }

    public function hasNote(): bool
    {
        return $this->izin + $this->sakit + $this->sakit_surat + $this->alpa + $this->cuti + $this->overtime_hours + $this->overtime_amount > 0;
    }

    /** Ringkasan absensi, mis. "Izin 1 hari, Lembur Rp300.000". */
    public function attendance(): string
    {
        $r = [];
        foreach (self::DAYS as $k => $l) {
            if ($this->$k > 0) {
                $r[] = $l.' '.angka($this->$k).' hari';
            }
        }
        if ($this->overtime_hours > 0) {
            $r[] = 'Lembur '.angka($this->overtime_hours).' jam';
        }
        if ($this->overtime_amount > 0) {
            $r[] = 'Lembur Rp'.rp($this->overtime_amount);
        }

        return implode(', ', $r);
    }

    public function needsReason(): bool
    {
        return ! empty($this->flags) && blank($this->note);
    }

    public function toBankTransfer(): array
    {
        return ['account_number' => (string) $this->account_number, 'name' => (string) $this->account_name, 'amount' => (int) $this->net, 'remark' => 'GAJI '.$this->payroll->client->code.' '.sprintf('%02d%d', $this->payroll->month, $this->payroll->year)];
    }
}
