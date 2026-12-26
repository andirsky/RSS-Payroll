<?php

namespace Database\Seeders;

use App\Models\PtkpRate;
use App\Models\Setting;
use App\Models\TaxBracket;
use App\Models\TerRate;
use Illuminate\Database\Seeder;

/**
 * Nilai awal diambil dari "Kertas Kerja PPh 21 Tahun 2026 - REZKY GROUP" (sheet REFERENSI)
 * dan "Perhitungan PPh 21 2023 REA" (sheet Referensi). Semua bisa direvisi dari menu admin.
 */
class TaxReferenceSeeder extends Seeder
{
    /** Batas atas penghasilan bruto sebulan => tarif (%). null = tak terbatas. */
    private const TER = [
        'A' => [
            [5400000, 0], [5650000, 0.25], [5950000, 0.5], [6300000, 0.75], [6750000, 1],
            [7500000, 1.25], [8550000, 1.5], [9650000, 1.75], [10050000, 2], [10350000, 2.25],
            [10700000, 2.5], [11050000, 3], [11600000, 3.5], [12500000, 4], [13750000, 5],
            [15100000, 6], [16950000, 7], [19750000, 8], [24150000, 9], [26450000, 10],
            [28000000, 11], [30050000, 12], [32400000, 13], [35400000, 14], [39100000, 15],
            [43850000, 16], [47800000, 17], [51400000, 18], [56300000, 19], [62200000, 20],
            [68600000, 21], [77500000, 22], [89000000, 23], [103000000, 24], [125000000, 25],
            [157000000, 26], [206000000, 27], [337000000, 28], [454000000, 29], [550000000, 30],
            [695000000, 31], [910000000, 32], [1400000000, 33], [null, 34],
        ],
        'B' => [
            [6200000, 0], [6500000, 0.25], [6850000, 0.5], [7300000, 0.75], [9200000, 1],
            [10750000, 1.5], [11250000, 2], [11600000, 2.5], [12600000, 3], [13600000, 4],
            [14950000, 5], [16400000, 6], [18450000, 7], [21850000, 8], [26000000, 9],
            [27700000, 10], [29350000, 11], [31450000, 12], [33950000, 13], [37100000, 14],
            [41100000, 15], [45800000, 16], [49500000, 17], [53800000, 18], [58500000, 19],
            [64000000, 20], [71000000, 21], [80000000, 22], [93000000, 23], [109000000, 24],
            [129000000, 25], [163000000, 26], [211000000, 27], [374000000, 28], [459000000, 29],
            [555000000, 30], [704000000, 31], [957000000, 32], [1405000000, 33], [null, 34],
        ],
        'C' => [
            [6600000, 0], [6950000, 0.25], [7350000, 0.5], [7800000, 0.75], [8850000, 1],
            [9800000, 1.25], [10950000, 1.5], [11200000, 1.75], [12050000, 2], [12950000, 3],
            [14150000, 4], [15550000, 5], [17050000, 6], [19500000, 7], [22700000, 8],
            [26600000, 9], [28100000, 10], [30100000, 11], [32600000, 12], [35400000, 13],
            [38900000, 14], [43000000, 15], [47400000, 16], [51200000, 17], [55800000, 18],
            [60400000, 19], [66700000, 20], [74500000, 21], [83200000, 22], [95600000, 23],
            [110000000, 24], [134000000, 25], [169000000, 26], [221000000, 27], [390000000, 28],
            [463000000, 29], [561000000, 30], [709000000, 31], [965000000, 32], [1419000000, 33],
            [null, 34],
        ],
    ];

    private const PTKP = [
        ['TK/0', 54000000, 'A'], ['TK/1', 58500000, 'A'], ['TK/2', 63000000, 'B'], ['TK/3', 67500000, 'B'],
        ['K/0', 58500000, 'A'], ['K/1', 63000000, 'B'], ['K/2', 67500000, 'B'], ['K/3', 72000000, 'C'],
    ];

    private const BRACKETS = [
        [0, 60000000, 5], [60000000, 250000000, 15], [250000000, 500000000, 25],
        [500000000, 5000000000, 30], [5000000000, null, 35],
    ];

    public const SETTINGS = [
        ['company_name', 'PT. Rezky Service System', 'Nama perusahaan', 'umum', null],
        ['biaya_jabatan_rate', '5', 'Biaya jabatan (%)', 'pph21', 'Pengurang penghasilan bruto pada perhitungan masa terakhir.'],
        ['biaya_jabatan_max_monthly', '500000', 'Biaya jabatan maksimal per bulan', 'pph21', 'Maksimal setahun = nilai ini x jumlah bulan bekerja.'],
        ['non_npwp_surcharge', '20', 'Tambahan tarif tanpa NPWP (%)', 'pph21', 'Isi 0 untuk menonaktifkan. NIK 16 digit dianggap sebagai NPWP.'],
        ['jp_wage_cap', '10547400', 'Batas upah iuran Jaminan Pensiun', 'bpjs', 'Batas upah JP berubah tiap tahun, sesuaikan dengan pengumuman BPJS Ketenagakerjaan.'],
        ['kes_wage_cap', '12000000', 'Batas upah iuran BPJS Kesehatan', 'bpjs', null],
        ['backup_copy_path', '', 'Folder salinan backup', 'backup', 'Folder kedua untuk salinan backup, mis. D:\BACKUP PAYROLL atau folder Google Drive (G:\My Drive\Backup Payroll). Kosong = tidak disalin.'],
        ['backup_keep_days', '30', 'Lama simpan backup (hari)', 'backup', 'Backup otomatis yang lebih lama dari ini dihapus. 3 backup terakhir selalu disimpan.'],
        ['employee_no_prefix', 'RSS-', 'Awalan ID karyawan', 'karyawan', 'ID karyawan dibuat otomatis: awalan + nomor urut, mis. RSS-00001.'],
        ['employee_no_digits', '5', 'Jumlah digit nomor urut ID karyawan', 'karyawan', null],
        ['reserve_as_expense', '0', 'Cadangan THR & kompensasi dihitung sebagai beban?', 'keuangan', '0 = tidak (basis kas: hanya pindah dana ke rekening cadangan; beban diakui saat THR/kompensasi dibayar). 1 = ya (basis akrual: diakui sebagai beban setiap bulan).'],
        ['bank_notification_email', '', 'Email notifikasi transfer', 'bank', 'Dicantumkan di file transfer Mandiri, BNI, dan BRI.'],
        ['debit_account_mandiri', '', 'Rekening sumber dana Mandiri', 'bank', 'Nomor rekening perusahaan untuk file Mandiri.'],
        ['debit_account_bni', '', 'Rekening sumber dana BNI', 'bank', 'Nomor rekening perusahaan untuk file BNI Direct.'],
    ];

    public function run(): void
    {
        TerRate::query()->delete();
        foreach (self::TER as $category => $rows) {
            $min = 0;
            foreach ($rows as [$max, $rate]) {
                TerRate::create(['category' => $category, 'min_income' => $min, 'max_income' => $max, 'rate' => $rate]);
                $min = $max;
            }
        }

        foreach (self::PTKP as [$status, $amount, $category]) {
            PtkpRate::updateOrCreate(['status' => $status], ['amount' => $amount, 'ter_category' => $category]);
        }

        TaxBracket::query()->delete();
        foreach (self::BRACKETS as [$min, $max, $rate]) {
            TaxBracket::create(['min_income' => $min, 'max_income' => $max, 'rate' => $rate]);
        }

        foreach (self::SETTINGS as [$key, $value, $label, $group, $description]) {
            Setting::firstOrCreate(['key' => $key], compact('value', 'label', 'group', 'description'));
        }
    }
}
