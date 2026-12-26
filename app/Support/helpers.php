<?php

use App\Models\Payroll;

/** 1234567 menjadi "1.234.567". */
function rp(int|float|string|null $v, string $zero = '0'): string
{
    $v = (float) $v;

    return $v == 0 ? $zero : number_format($v, 0, ',', '.');
}

/** Angka dengan desimal seperlunya: 1.5 menjadi "1,5". */
function angka(int|float|string|null $v, int $dec = 2): string
{
    $s = number_format((float) $v, $dec, ',', '.');

    return str_contains($s, ',') ? rtrim(rtrim($s, '0'), ',') : $s;
}

/** 28 Nov 2026 */
function tgl($d, string $kosong = '–'): string
{
    if (! $d) {
        return $kosong;
    }
    $d = Illuminate\Support\Carbon::parse($d);

    return $d->day.' '.['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'][$d->month].' '.$d->year;
}

/** 28 November 2026 */
function tglp($d): string
{
    $d = Illuminate\Support\Carbon::parse($d);

    return $d->day.' '.Payroll::MONTHS[$d->month].' '.$d->year;
}

function waktu($d, string $kosong = '–'): string
{
    return $d ? tgl($d).', '.Illuminate\Support\Carbon::parse($d)->format('H.i') : $kosong;
}

/** Sebagian nomor disamarkan: 7371 •••• 0001 */
function samar(?string $v): string
{
    return blank($v) ? '–' : (strlen($v) <= 4 ? $v : '•••• '.substr($v, -4));
}

/** Rupiah yang diketik "1.250.000" menjadi 1250000. */
function bersih(mixed $v): int
{
    return (int) preg_replace('/\D/', '', (string) $v);
}

/** JSON yang aman ditaruh di dalam atribut HTML maupun skrip. */
function data_json(mixed $v): Illuminate\Support\HtmlString
{
    return new Illuminate\Support\HtmlString(json_encode($v, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR));
}

function ukuran(int $byte): string
{
    return $byte >= 104858 ? angka($byte / 1048576, 1).' MB' : max(1, (int) round($byte / 1024)).' KB';
}
