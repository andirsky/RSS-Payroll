<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Payroll extends Model
{
    public const MONTHS = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    protected $guarded = ['id'];

    protected $casts = ['pay_date' => 'date', 'paid_date' => 'date', 'saved_at' => 'datetime', 'sent_at' => 'datetime', 'calculated_at' => 'datetime', 'rules' => 'array'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(Evidence::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function start(): CarbonImmutable
    {
        return CarbonImmutable::create($this->year, $this->month, 1);
    }

    public function end(): CarbonImmutable
    {
        return $this->start()->endOfMonth()->startOfDay();
    }

    /** Pembagi gaji bulanan: hari kerja yang diisi operasional, atau hari kalender untuk absensi lama. */
    public function baseDays(): int
    {
        return $this->work_days ?? $this->end()->day;
    }

    public function label(): string
    {
        return self::MONTHS[$this->month].' '.$this->year;
    }

    public function number(): string
    {
        return sprintf('%s/%d-%02d/1', $this->client->code, $this->year, $this->month);
    }

    public function isDraft(): bool
    {
        return $this->status === 'draf';
    }

    public function isPaid(): bool
    {
        return $this->status === 'dibayar';
    }

    /** Langkah sekarang: 1 absensi, 2 hitung gaji, 3 transfer bank, 4 slip gaji. */
    public function step(): int
    {
        return ['draf' => 1, 'terkirim' => 2, 'dihitung' => 2, 'siap' => 3, 'dibayar' => 4][$this->status];
    }

    public function previous(): ?self
    {
        $p = $this->start()->subMonth();

        return static::where(['client_id' => $this->client_id, 'year' => $p->year, 'month' => $p->month])->first();
    }

    public function proofs(): MorphMany
    {
        return $this->morphMany(Proof::class, 'payable');
    }
}
