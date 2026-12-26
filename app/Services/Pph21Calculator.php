<?php

namespace App\Services;

use App\Models\PtkpRate;
use App\Models\Setting;
use App\Models\TaxBracket;
use App\Models\TerRate;

/**
 * PPh 21 pegawai tetap sesuai PP 58/2023 & PMK 168/2023:
 * - Masa Januari s.d. November (bukan masa terakhir): bruto sebulan x tarif TER.
 * - Masa terakhir (Desember / bulan keluar): PPh setahun Pasal 17 dikurangi PPh yang sudah dipotong.
 */
class Pph21Calculator
{
    /** @var array<string, PtkpRate> */
    private array $ptkp = [];

    /** @var array<string, list<TerRate>>|null */
    private ?array $ter = null;

    private $brackets = null;

    public function terCategory(string $ptkpStatus): string
    {
        return $this->ptkpRate($ptkpStatus)->ter_category;
    }

    /** Tarif TER dalam persen untuk bruto sebulan. */
    public function terRate(string $category, float $grossMonthly): float
    {
        if ($grossMonthly <= 0) {
            return 0;
        }

        $this->ter ??= TerRate::orderByDesc('min_income')->get(['category', 'min_income', 'rate'])->groupBy('category')->map->all()->all();
        foreach ($this->ter[$category] ?? [] as $row) {
            if ($row->min_income < $grossMonthly) {
                return (float) $row->rate;
            }
        }

        return 0;
    }

    /**
     * @return array{category: string, rate: float, pph: float}
     */
    public function monthly(string $ptkpStatus, float $grossMonthly, bool $hasNpwp): array
    {
        $category = $this->terCategory($ptkpStatus);
        $rate = $this->terRate($category, $grossMonthly);
        $pph = floor($grossMonthly * $rate / 100);

        return ['category' => $category, 'rate' => $rate, 'pph' => $this->applyNpwpSurcharge($pph, $hasNpwp)];
    }

    /**
     * Perhitungan masa terakhir.
     *
     * @return array{gross: float, position_cost: float, contributions: float, net: float, ptkp: float, pkp: float, annual_pph: float, withheld: float, pph: float}
     */
    public function annual(
        string $ptkpStatus,
        float $grossYearly,
        float $employeeContributionsYearly,
        int $monthsWorked,
        float $pphAlreadyWithheld,
        bool $hasNpwp,
    ): array {
        $positionCost = min(
            $grossYearly * Setting::number('biaya_jabatan_rate', 5) / 100,
            Setting::number('biaya_jabatan_max_monthly', 500000) * max($monthsWorked, 1),
        );
        $net = $grossYearly - $positionCost - $employeeContributionsYearly;
        $ptkp = (float) $this->ptkpRate($ptkpStatus)->amount;
        $pkp = max(0, floor(($net - $ptkp) / 1000) * 1000);
        $annualPph = $this->applyNpwpSurcharge($this->progressive($pkp), $hasNpwp);

        return [
            'gross' => $grossYearly,
            'position_cost' => $positionCost,
            'contributions' => $employeeContributionsYearly,
            'net' => $net,
            'ptkp' => $ptkp,
            'pkp' => $pkp,
            'annual_pph' => $annualPph,
            'withheld' => $pphAlreadyWithheld,
            // Bisa negatif = lebih potong, dikembalikan ke karyawan.
            'pph' => $annualPph - $pphAlreadyWithheld,
        ];
    }

    /** Tarif progresif Pasal 17. */
    public function progressive(float $pkp): float
    {
        $tax = 0;
        foreach (($this->brackets ??= TaxBracket::orderBy('min_income')->get()) as $bracket) {
            if ($pkp <= $bracket->min_income) {
                break;
            }
            $upper = $bracket->max_income === null ? $pkp : min($pkp, (float) $bracket->max_income);
            $tax += ($upper - $bracket->min_income) * $bracket->rate / 100;
        }

        return floor($tax);
    }

    private function applyNpwpSurcharge(float $pph, bool $hasNpwp): float
    {
        if ($hasNpwp || $pph <= 0) {
            return $pph;
        }

        return floor($pph * (100 + Setting::number('non_npwp_surcharge', 20)) / 100);
    }

    private function ptkpRate(string $status): PtkpRate
    {
        return $this->ptkp[$status] ??= PtkpRate::where('status', $status)->firstOrFail();
    }
}
