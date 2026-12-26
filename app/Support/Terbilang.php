<?php

namespace App\Support;

/**
 * Mengubah angka menjadi kalimat rupiah, mis. 2.700.000 => "dua juta tujuh ratus ribu rupiah".
 */
class Terbilang
{
    private const WORDS = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

    public static function rupiah(float $amount): string
    {
        $amount = (int) round(abs($amount));

        return $amount === 0 ? 'nol rupiah' : trim(self::spell($amount)).' rupiah';
    }

    private static function spell(int $n): string
    {
        return match (true) {
            $n === 0 => '',
            $n < 12 => ' '.self::WORDS[$n],
            $n < 20 => self::spell($n - 10).' belas',
            $n < 100 => self::spell(intdiv($n, 10)).' puluh'.self::spell($n % 10),
            $n < 200 => ' seratus'.self::spell($n - 100),
            $n < 1000 => self::spell(intdiv($n, 100)).' ratus'.self::spell($n % 100),
            $n < 2000 => ' seribu'.self::spell($n - 1000),
            $n < 1000000 => self::spell(intdiv($n, 1000)).' ribu'.self::spell($n % 1000),
            $n < 1000000000 => self::spell(intdiv($n, 1000000)).' juta'.self::spell($n % 1000000),
            default => self::spell(intdiv($n, 1000000000)).' miliar'.self::spell($n % 1000000000),
        };
    }
}
