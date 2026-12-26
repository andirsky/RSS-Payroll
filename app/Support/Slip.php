<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\Payout;
use App\Models\PayoutItem;
use App\Models\Payroll;
use App\Models\PayrollItem;

/** Isi slip gaji, THR, dan kompensasi. Dipakai bersama oleh tampilan di layar dan file PDF. */
class Slip
{
    public static function gaji(PayrollItem $i, Payroll $p): array
    {
        $dapat = array_filter(collect(Employee::PAY_LABELS)->mapWithKeys(fn ($l, $k) => [$l => $i->$k])->all());
        if ($i->wage !== array_sum($dapat)) {
            $dapat = [$i->pay_type === 'harian' ? "Upah {$i->paid_days} hari kerja" : "Gaji dan tunjangan {$i->paid_days} dari {$i->month_days} hari" => $i->wage];
        }

        return [
            'judul' => 'Slip gaji '.$p->label(),
            'info' => [['Nama' => $i->employee->name, 'Nomor' => $i->employee->number, 'Jenis tenaga kerja' => $i->jobType->name],
                ['Penempatan' => $p->client->name.', '.$i->location->name, 'Dibayar' => tglp($p->paid_date), 'Rekening' => trim($i->bank.' '.samar($i->account_number))]],
            'dapat' => $dapat + array_filter(['Lembur' => $i->overtime, 'Tambahan' => $i->addition, 'Pengembalian PPh 21' => max(0, -$i->pph21)]),
            'potong' => array_filter(['Absensi' => $i->absence_cut, 'JHT' => $i->jht_emp, 'Jaminan Pensiun' => $i->jp_emp, 'BPJS Kesehatan' => $i->kes_emp, 'PPh 21' => max(0, $i->pph21), 'Pinjaman' => $i->loan, 'Potongan lain' => $i->other_cut]),
            'terima' => ['Gaji diterima', $i->net],
        ];
    }

    public static function bayar(PayoutItem $i, Payout $p): array
    {
        return [
            'judul' => "Slip {$p->label()}, {$p->title}",
            'info' => [['Nama' => $i->employee->name, 'Nomor' => $i->employee->number, 'Jenis tenaga kerja' => $i->employee->jobType->name],
                ['Perusahaan' => $p->client->name, 'Masa hitung' => tgl($i->start_date).' sampai '.tgl($i->end_date), 'Rekening' => trim($i->bank.' '.samar($i->account_number))]],
            'dapat' => null, 'potong' => null,
            'terima' => [$p->label().' diterima', $i->amount],
        ];
    }

    /** Nama karyawan-nomor.pdf */
    public static function namaFile(Employee $e): string
    {
        return trim(preg_replace('/[\\\\\/:*?"<>|\s\x00-\x1F]+/', ' ', $e->name)).'-'.$e->number.'.pdf';
    }

    /** Satu halaman A5 mendatar. */
    public static function pdf(array $s, string $pt): string
    {
        $d = new Pdf(595.28, 419.53);
        [$kiri, $kanan, $tengah] = [36, 559, 297.6];
        $kolom = [[$kiri, $tengah - 14], [$tengah + 14, $kanan]];
        $d->png(public_path('images/logo-rss-mark.png'), $kiri, 26, 34);
        $d->teks(80, 42, $pt, 13, true);
        $d->teks(80, 56, $s['judul'], 9, false, '5A6880');
        $d->kotak($kiri, 68, $kanan - $kiri, 2, '1B4289');

        $daftar = function (array $isi, array $k, float $y) use ($d) {
            foreach ($isi as $l => $v) {
                $d->teks($k[0], $y, $l, 9, false, '5A6880', false, 150);
                $d->teks($k[1], $y, is_int($v) ? rp($v) : (string) $v, 9, false, '1B2536', true, is_int($v) ? null : 165);
                $y += 14.5;
            }

            return $y;
        };
        foreach ($s['info'] as $n => $isi) {
            $daftar($isi, $kolom[$n], 88);
        }
        $y = 140;
        if ($s['dapat'] !== null) {
            $bawah = $y;
            foreach (['Pendapatan' => $s['dapat'], 'Potongan' => $s['potong']] as $l => $isi) {
                $k = $kolom[$l === 'Potongan'];
                $d->teks($k[0], $y + 4, $l, 10, true, '1B4289');
                $b = $daftar($isi, $k, $y + 21);
                $d->kotak($k[0], $b - 8, $k[1] - $k[0], 0.6, 'D5DCE6');
                $d->teks($k[0], $b + 5, 'Jumlah', 9, true);
                $d->teks($k[1], $b + 5, rp(array_sum($isi), '–'), 9, true, '1B2536', true);
                $bawah = max($bawah, $b + 5);
            }
            $y = $bawah + 14;
        }
        $d->kotak($kiri, $y, $kanan - $kiri, 28, '1B4289');
        $d->teks($kiri + 12, $y + 18, $s['terima'][0], 10, true, 'FFFFFF');
        $d->teks($kanan - 12, $y + 19, 'Rp'.rp($s['terima'][1]), 13, true, 'FFFFFF', true);
        $d->teks($kiri, $y + 43, ucfirst(Terbilang::rupiah($s['terima'][1])), 8, false, '5A6880', false, $kanan - $kiri);

        return $d->jadi($s['judul'].' '.$s['info'][0]['Nama']);
    }
}
