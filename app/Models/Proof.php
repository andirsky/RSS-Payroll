<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Bukti transfer yang dilampirkan keuangan saat menandai sudah dibayar. */
class Proof extends Model
{
    protected $guarded = ['id'];

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }
}
