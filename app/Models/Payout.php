<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** THR atau kompensasi satu perusahaan. */
class Payout extends Model
{
    public const TYPES = ['thr' => 'THR', 'kompensasi' => 'Kompensasi'];

    protected $guarded = ['id'];

    protected $casts = ['from_date' => 'date', 'to_date' => 'date', 'pay_date' => 'date', 'paid_date' => 'date'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayoutItem::class);
    }

    public function isPaid(): bool
    {
        return $this->status === 'dibayar';
    }

    public function label(): string
    {
        return self::TYPES[$this->type];
    }

    public function proofs(): MorphMany
    {
        return $this->morphMany(Proof::class, 'payable');
    }
}
