<?php

namespace Database\Seeders;

use App\Models\JobType;
use App\Models\Setting;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public const JENIS = ['Cleaning service', 'Security', 'Teknisi', 'Driver', 'Admin', 'Pengawas', 'Pramubakti', 'Tenaga pengganti'];

    public function run(): void
    {
        $this->call(TaxReferenceSeeder::class);
        foreach (['company_name' => 'PT Rezky Services System', 'company_city' => 'Makassar'] as $k => $v) {
            Setting::put($k, $v);
        }
        foreach (self::JENIS as $j) {
            JobType::firstOrCreate(['name' => $j]);
        }
        if (config('payroll.akun_contoh')) {
            $this->call(ContohSeeder::class);
        }
    }
}
