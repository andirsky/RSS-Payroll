<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayoutItem extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'months' => 'float'];

    public function payout(): BelongsTo
    {
        return $this->belongsTo(Payout::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function toBankTransfer(): array
    {
        return ['account_number' => (string) $this->account_number, 'name' => (string) $this->account_name, 'amount' => (int) $this->amount, 'remark' => strtoupper($this->payout->label()).' '.$this->payout->client->code];
    }
}
