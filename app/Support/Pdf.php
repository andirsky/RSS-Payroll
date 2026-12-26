<?php

namespace App\Support;

/** Penulis PDF satu halaman yang sederhana: teks Helvetica, garis, kotak, dan satu gambar. Ukuran dalam titik, dari kiri atas. */
class Pdf
{
    /** Lebar huruf Helvetica dan Helvetica-Bold untuk karakter 32 sampai 126, per 1000 satuan. */
    private const LEBAR = [
        [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584],
        [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584],
    ];

    private string $isi = '';

    private ?array $gambar = null;

    public function __construct(private float $w, private float $h) {}

    private static function win(string $s): string
    {
        return (string) @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
    }

    private static function lebar(string $s, float $ukuran, bool $tebal): float
    {
        $n = 0;
        foreach (unpack('C*', $s) ?: [] as $c) {
            $n += self::LEBAR[(int) $tebal][$c - 32] ?? ($c === 149 ? 350 : 556);
        }

        return $n * $ukuran / 1000;
    }

    private static function warna(string $hex): string
    {
        return implode(' ', array_map(fn ($x) => round(hexdec($x) / 255, 3), str_split($hex, 2)));
    }

    /** Teks yang lebih panjang dari $maks dikecilkan, lalu dipotong kalau masih tidak muat. */
    public function teks(float $x, float $y, string $s, float $ukuran = 9, bool $tebal = false, string $warna = '1B2536', bool $kanan = false, ?float $maks = null): void
    {
        $s = self::win($s);
        while ($maks && $ukuran > 6.5 && self::lebar($s, $ukuran, $tebal) > $maks) {
            $ukuran -= 0.25;
        }
        while ($maks && strlen($s) > 4 && self::lebar($s, $ukuran, $tebal) > $maks) {
            $s = rtrim(substr($s, 0, -4)).'...';
        }
        $x -= $kanan ? self::lebar($s, $ukuran, $tebal) : 0;
        $this->isi .= sprintf("BT /F%d %.2F Tf %s rg %.2F %.2F Td (%s) Tj ET\n", $tebal ? 2 : 1, $ukuran, self::warna($warna), $x, $this->h - $y, strtr($s, ['\\' => '\\\\', '(' => '\(', ')' => '\)', "\r" => ' ', "\n" => ' ']));
    }

    public function kotak(float $x, float $y, float $w, float $h, string $warna): void
    {
        $this->isi .= sprintf("%s rg %.2F %.2F %.2F %.2F re f\n", self::warna($warna), $x, $this->h - $y - $h, $w, $h);
    }

    public function png(string $file, float $x, float $y, float $tinggi): void
    {
        static $jpg = [];
        if (! isset($jpg[$file])) {
            $a = imagecreatefrompng($file);
            [$w, $h] = [imagesx($a), imagesy($a)];
            $skala = min(1, 300 / $h);
            $b = imagecreatetruecolor((int) round($w * $skala), (int) round($h * $skala));
            imagefill($b, 0, 0, imagecolorallocate($b, 255, 255, 255));
            imagecopyresampled($b, $a, 0, 0, 0, 0, imagesx($b), imagesy($b), $w, $h);
            ob_start();
            imagejpeg($b, null, 90);
            $jpg[$file] = [ob_get_clean(), imagesx($b), imagesy($b)];
        }
        $this->gambar = $jpg[$file];
        $this->isi .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /G Do Q\n", $tinggi * $this->gambar[1] / $this->gambar[2], $tinggi, $x, $this->h - $y - $tinggi);
    }

    public function jadi(string $judul): string
    {
        $z = gzcompress($this->isi);
        $font = fn ($n) => "<< /Type /Font /Subtype /Type1 /BaseFont /$n /Encoding /WinAnsiEncoding >>";
        $obj = [
            '<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Contents 4 0 R /Resources << /Font << /F1 5 0 R /F2 6 0 R >>%s >> >>', $this->w, $this->h, $this->gambar ? ' /XObject << /G 8 0 R >>' : ''),
            '<< /Filter /FlateDecode /Length '.strlen($z)." >>\nstream\n$z\nendstream", $font('Helvetica'), $font('Helvetica-Bold'),
            '<< /Title ('.strtr(self::win($judul), ['\\' => '\\\\', '(' => '\(', ')' => '\)']).') >>',
        ];
        if ($this->gambar) {
            [$g, $w, $h] = $this->gambar;
            $obj[] = "<< /Type /XObject /Subtype /Image /Width $w /Height $h /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($g)." >>\nstream\n$g\nendstream";
        }
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $pos = '';
        foreach ($obj as $n => $o) {
            $pos .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($n + 1)." 0 obj\n$o\nendobj\n";
        }
        $n = count($obj) + 1;
        $awal = strlen($pdf);

        return $pdf."xref\n0 $n\n0000000000 65535 f \n{$pos}trailer\n<< /Size $n /Root 1 0 R /Info 7 0 R >>\nstartxref\n$awal\n%%EOF";
    }
}
