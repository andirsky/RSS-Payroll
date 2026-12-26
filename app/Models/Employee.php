<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Employee extends Model
{
    public const PAY = ['basic', 'allow_position', 'allow_meal', 'allow_transport', 'allow_comm', 'allow_other'];

    public const PAY_LABELS = ['basic' => 'Gaji pokok', 'allow_position' => 'Tunjangan jabatan', 'allow_meal' => 'Tunjangan makan', 'allow_transport' => 'Tunjangan transport', 'allow_comm' => 'Tunjangan komunikasi', 'allow_other' => 'Tunjangan lain'];

    public const BANKS = ['Mandiri', 'BRI', 'BNI'];

    protected $guarded = ['id'];

    protected $casts = ['birth_date' => 'date', 'join_date' => 'date', 'contract_start' => 'date', 'contract_end' => 'date', 'leave_date' => 'date', 'tk_active' => 'boolean', 'kes_active' => 'boolean'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function jobType(): BelongsTo
    {
        return $this->belongsTo(JobType::class);
    }

    public function salaryChanges(): HasMany
    {
        return $this->hasMany(SalaryChange::class);
    }

    public function payrollItems(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    /** Mulai tanggal keluarnya, karyawan tidak lagi aktif. Gajinya tetap dihitung sampai tanggal itu lewat scopeWorkedBetween. */
    public function scopeActive(Builder $q): void
    {
        $q->where(fn ($w) => $w->whereNull('leave_date')->orWhere('leave_date', '>', today()));
    }

    public function scopeLeft(Builder $q): void
    {
        $q->where('leave_date', '<=', today());
    }

    /** @return array{0: string, 1: string} tulisan dan warna lencana */
    public function status(): array
    {
        return match (true) {
            $this->leave_date === null => ['Aktif', 'ok'],
            $this->leave_date->lte(today()) => ['Keluar '.tgl($this->leave_date), ''],
            default => ['Akan keluar '.tgl($this->leave_date), 'warn'],
        };
    }

    /** Pernah bekerja di rentang tanggal ini. */
    public function scopeWorkedBetween(Builder $q, $from, $to): void
    {
        $q->where('join_date', '<=', $to)->where(fn ($w) => $w->whereNull('leave_date')->orWhere('leave_date', '>=', $from));
    }

    public function scopeIncomplete(Builder $q): void
    {
        $q->where(fn ($w) => $w->whereNull('nik')->orWhereRaw('length(nik) <> 16')->orWhereNull('account_number')->orWhereNull('bank')->orWhereNull('bpjs_tk')->orWhereNull('bpjs_kes'));
    }

    /** @return list<string> */
    public function missing(): array
    {
        return array_values(array_filter([
            blank($this->nik) ? 'NIK belum diisi' : (strlen($this->nik) !== 16 ? 'NIK '.strlen($this->nik).' digit, seharusnya 16' : null),
            blank($this->account_number) || blank($this->bank) ? 'Rekening belum diisi' : null,
            blank($this->bpjs_tk) ? 'Nomor BPJS Ketenagakerjaan belum diisi' : null,
            blank($this->bpjs_kes) ? 'Nomor BPJS Kesehatan belum diisi' : null,
        ]));
    }

    /** NIK 16 digit dianggap NPWP. */
    public function hasNpwp(): bool
    {
        return filled($this->npwp) || strlen((string) $this->nik) === 16;
    }

    public function allowances(): int
    {
        return $this->allow_position + $this->allow_meal + $this->allow_transport + $this->allow_comm + $this->allow_other;
    }

    /**
     * Gaji yang berlaku pada tanggal tertentu, menurut riwayat perubahan gaji.
     *
     * @return array<string, int>
     */
    public function payAt($date): array
    {
        $date = Carbon::parse($date);
        $changes = $this->salaryChanges->sortBy('effective_date')->values();
        $current = $changes->last(fn (SalaryChange $c) => $c->effective_date->lte($date)) ?? $changes->first();

        return $current ? array_replace(array_fill_keys(self::PAY, 0), $current->pay) : $this->only(self::PAY);
    }

    /** Gaji pokok dan tunjangan tetap, dasar THR dan kompensasi. */
    public function fixedPay($date = null): int
    {
        return array_sum($this->payAt($date ?? today()));
    }

    public static function nextNumber(): string
    {
        $last = (int) preg_replace('/\D/', '', (string) static::where('number', 'like', 'RSS-%')->orderByDesc('number')->value('number'));

        return 'RSS-'.str_pad((string) ($last + 1), 5, '0', STR_PAD_LEFT);
    }
}
