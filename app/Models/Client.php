<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    public const RULES = ['cut_izin', 'cut_sakit', 'cut_sakit_surat', 'cut_alpa', 'cut_cuti', 'overtime_divisor', 'jht_emp', 'jp_emp', 'kes_emp', 'jht_com', 'jp_com', 'kes_com', 'jkk_com', 'jkm_com', 'reserve_thr', 'reserve_kompensasi'];

    protected $guarded = ['id'];

    protected $attributes = ['tax_active' => true];

    protected $casts = [
        'contract_start' => 'date', 'contract_end' => 'date', 'is_active' => 'boolean', 'tax_active' => 'boolean',
        'jht_emp' => 'float', 'jp_emp' => 'float', 'kes_emp' => 'float', 'jht_com' => 'float', 'jp_com' => 'float', 'kes_com' => 'float', 'jkk_com' => 'float', 'jkm_com' => 'float',
    ];

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    public function rates(): HasMany
    {
        return $this->hasMany(Rate::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public function payrolls(): HasMany
    {
        return $this->hasMany(Payroll::class);
    }
}
