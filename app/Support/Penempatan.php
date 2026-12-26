<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Employee;

/** Pilihan perusahaan, lokasi, jenis tenaga kerja, dan tarif yang saling mengikuti di formulir. */
class Penempatan
{
    public static function data(bool $denganTarif, ?array $ids = null): array
    {
        return Client::with(['locations' => fn ($q) => $q->where('is_active', true)->with('jobTypes')->orderBy('name'), 'rates'])
            ->where('is_active', true)->when($ids, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get()
            ->mapWithKeys(fn (Client $c) => [$c->id => [
                'nama' => $c->name,
                'lokasi' => $c->locations->map(fn ($l) => ['id' => $l->id, 'n' => $l->name, 'jenis' => $l->jobTypes->sortBy('name')->map(fn ($j) => ['id' => $j->id, 'n' => $j->name])->values()])->values(),
            ] + ($denganTarif ? ['tarif' => $c->rates->mapWithKeys(fn ($r) => [$r->job_type_id => $r->only(['pay_type', ...Employee::PAY])])] : [])])->all();
    }
}
