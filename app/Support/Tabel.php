<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/**
 * Satu tabel yang bisa tampil di layar, di popup, diunduh Excel, atau dicetak menjadi PDF.
 *
 * Kolom: [judul, jenis, lebar?]. Jenis: teks, tebal, rp, rptebal, angka, persen, tgl, lencana, batang.
 * Isi lencana: [teks, warna]. Isi batang: [nilai, terbesar].
 */
class Tabel
{
    /** @var array<int, array<int, array{0: string, 1: string, 2?: string, 3?: string}>> tombol per baris: [label, url, kelas, atribut] */
    public array $aksi = [];

    /** @var array<int, string> tautan pada kolom pertama yang tebal */
    public array $tautan = [];

    public ?string $catatan = null;

    public string $kosong = 'Belum ada data.';

    public function __construct(public string $judul, public string $sub, public array $kolom, public array $baris = [], public ?array $total = null) {}

    public const KANAN = ['rp', 'rptebal', 'angka', 'persen'];

    public function kanan(int $i): bool
    {
        return in_array($this->kolom[$i][1], self::KANAN, true);
    }

    /** MySQL mengirim hasil jumlah sebagai teks; jadikan angka lagi di kolom angka. */
    private function rapikan(int $i, mixed $v): mixed
    {
        $angka = fn ($x) => is_string($x) && is_numeric($x) ? $x + 0 : $x;

        return match (true) {
            $this->kanan($i) => $angka($v),
            $this->kolom[$i][1] === 'batang' && is_array($v) => [$angka($v[0])] + $v,
            default => $v,
        };
    }

    public function nilai(int $i, mixed $v): string
    {
        $v = $this->rapikan($i, $v);
        if ($v === null || $v === '') {
            return '–';
        }

        return match (true) {
            is_string($v) => $v,
            $this->kolom[$i][1] === 'tgl' || $v instanceof DateTimeInterface => tgl($v),
            $this->kolom[$i][1] === 'lencana' => (string) $v[0],
            $this->kolom[$i][1] === 'batang' => rp($v[0]),
            in_array($this->kolom[$i][1], ['rp', 'rptebal'], true) => rp($v, '–'),
            $this->kolom[$i][1] === 'persen' => angka($v).'%',
            default => $v == 0 ? '–' : angka($v),
        };
    }

    /** Jawaban khusus bila diminta sebagai unduhan atau popup; null berarti tampilkan halaman biasa. */
    public function jawab(Request $r): ?Response
    {
        return match (true) {
            $r->query('unduh') === 'excel' => $this->excel(),
            $r->query('unduh') === 'pdf' => response()->view('partials.cetak-tabel', ['t' => $this]),
            $r->has('popup') => response()->view('partials.popup', ['t' => $this]),
            default => null,
        };
    }

    public function excel(): Response
    {
        $book = new Spreadsheet;
        $s = $book->getActiveSheet()->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $this->judul), 0, 31));
        $s->setCellValueExplicit('A1', $this->judul, DataType::TYPE_STRING);
        $s->setCellValueExplicit('A2', $this->sub, DataType::TYPE_STRING);
        $s->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        foreach ($this->kolom as $c => $k) {
            $s->setCellValue([$c + 1, 4], $k[0]);
            $s->getColumnDimensionByColumn($c + 1)->setAutoSize(true);
        }
        $row = 5;
        foreach ([...$this->baris, ...($this->total ? [$this->total] : [])] as $b) {
            foreach (array_values($b) as $c => $v) {
                $v = $this->rapikan($c, $v);
                if ($v instanceof DateTimeInterface) {
                    $s->setCellValue([$c + 1, $row], Date::PHPToExcel($v->format('Y-m-d')));
                    $s->getStyle([$c + 1, $row])->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                } elseif (is_array($v)) {
                    $this->kolom[$c][1] === 'batang' ? $s->setCellValue([$c + 1, $row], $v[0]) : $s->setCellValueExplicit([$c + 1, $row], (string) $v[0], DataType::TYPE_STRING);
                } elseif (is_int($v) || is_float($v)) {
                    $s->setCellValue([$c + 1, $row], $v);
                    $s->getStyle([$c + 1, $row])->getNumberFormat()->setFormatCode(is_float($v) && floor($v) != $v ? '#,##0.00' : '#,##0');
                } elseif ($v !== null) {
                    $s->setCellValueExplicit([$c + 1, $row], $v, DataType::TYPE_STRING);
                }
            }
            $row++;
        }
        $last = $s->getHighestColumn();
        $s->getStyle("A4:{$last}4")->getFont()->setBold(true);
        $s->getStyle("A4:{$last}4")->getFill()->setFillType('solid')->getStartColor()->setRGB('E9EFF9');
        if ($this->total) {
            $s->getStyle('A'.($row - 1).":$last".($row - 1))->getFont()->setBold(true);
        }
        $s->freezePane('A5');

        return self::kirim($book, $this->judul.' '.$this->sub);
    }

    public static function kirim(Spreadsheet $book, string $nama): Response
    {
        $nama = mb_substr(trim(preg_replace('/[^\pL\pN \-]+/u', ' ', $nama)), 0, 90);

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), $nama.'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
