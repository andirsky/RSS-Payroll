<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Employee;
use App\Models\JobType;
use App\Models\Payout;
use App\Models\Payroll;
use App\Models\Proposal;
use App\Models\Setting;
use App\Models\User;
use App\Services\PayoutCalculator;
use App\Services\PayrollCalculator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Data contoh karangan untuk mencoba aplikasi. Tidak ada orang, NIK, atau rekening yang nyata. */
class ContohSeeder extends Seeder
{
    /** nama => [kode, kota, tanggal gajian, lokasi, [jumlah orang per jenis], pengali upah, keadaan Desember 2026] */
    private const KLIEN = [
        'Mal Panorama' => ['MLPN', 'Makassar', 23, ['Gedung Utama', 'Parkir', 'Bongkar'], [128, 110, 10, 6, 8, 14, 10], 1.02, 'dibayar'],
        'Gudang Sentosa' => ['GDST', 'Maros', 28, ['Gudang 1', 'Gudang 2', 'Gudang 3', 'Gudang 4'], [96, 148, 60, 42, 36, 22, 8], 1.0, 'siap'],
        'RS Harapan Medika' => ['RSHM', 'Makassar', 28, ['Gedung A', 'Gedung B'], [6, 4, 1, 1, 1, 1, 1], 1.03, 'terkirim'],
        'Pabrik Karya Timur' => ['PBKT', 'Gowa', 30, ['Produksi', 'Gudang', 'Kantor'], [112, 104, 36, 28, 16, 16, 6], 1.04, 'siap'],
        'Kampus Nusantara' => ['KMPN', 'Makassar', 29, ['Rektorat', 'Teknik', 'Ekonomi', 'Asrama', 'Pustaka'], [124, 76, 4, 8, 10, 12, 18], 0.96, 'dihitung'],
        'Hotel Bahari' => ['HTLB', 'Makassar', 31, ['Gedung Hotel', 'Pantai'], [98, 44, 6, 12, 6, 8, 16], 0.98, 'draf'],
    ];

    /** jenis => [gaji pokok, jabatan, makan, transport, komunikasi] */
    private const UPAH = [[3700000, 0, 250000, 150000, 0], [3900000, 0, 300000, 200000, 0], [4500000, 0, 300000, 250000, 50000], [4000000, 0, 300000, 200000, 100000], [4200000, 0, 300000, 150000, 50000], [5200000, 750000, 350000, 250000, 150000], [3650000, 0, 250000, 100000, 0]];

    private const DEPAN = ['Andi', 'Budi', 'Citra', 'Dedi', 'Eko', 'Fitri', 'Gilang', 'Hendra', 'Indah', 'Joko', 'Kartika', 'Lukman', 'Maya', 'Nurul', 'Oki', 'Putri', 'Rahmat', 'Sinta', 'Taufik', 'Umar', 'Vina', 'Wahyu', 'Yanti', 'Zainal', 'Agus', 'Bayu', 'Dian', 'Erna', 'Fajar', 'Hasan', 'Irfan', 'Lina', 'Mira', 'Nanda', 'Reza', 'Siti', 'Tono', 'Yusri', 'Rina', 'Arman'];

    private const BELAKANG = ['Saputra', 'Lestari', 'Wijaya', 'Hidayat', 'Permata', 'Nugroho', 'Syam', 'Ramadhan', 'Kurniawan', 'Amalia', 'Santoso', 'Mahendra', 'Safitri', 'Gunawan', 'Iskandar', 'Pratama', 'Anggraini', 'Maulana', 'Setiawan', 'Yusuf', 'Rahayu', 'Firmansyah', 'Halim', 'Utami', 'Baso', 'Arifin', 'Daeng', 'Malik', 'Salim', 'Wulandari', 'Hamzah', 'Kadir', 'Prasetyo', 'Susanti', 'Tahir', 'Basri', 'Ilyas', 'Purnama', 'Latif', 'Sari'];

    private array $user = [];

    private int $n = 0;

    public function run(PayrollCalculator $calc, PayoutCalculator $payout): void
    {
        if (Client::exists()) {
            $this->command?->warn('Data contoh dilewati karena sudah ada perusahaan.');

            return;
        }
        mt_srand(2026);
        $this->akun();
        foreach (['mandiri' => '9990001112223', 'bri' => '999000111222333', 'bni' => '9990001112'] as $b => $no) {
            Setting::put("debit_account_$b", $no);
        }
        Setting::put('bank_notification_email', 'keuangan@contoh.test');
        DB::transaction(function () {
            foreach (self::KLIEN as $nama => $k) {
                $this->perusahaan($nama, $k);
            }
            $this->khusus();
        });
        $ops = $this->user['Rahmat Hidayat'];
        Client::where('code', '!=', 'HTLB')->get()->each(fn ($c) => $ops->clients()->attach($c));
        $ops->clients()->attach(Client::where('code', 'HTLB')->first());
        $this->user['Yusuf Malik']->clients()->attach(Client::whereIn('code', ['GDST', 'PBKT'])->get());

        for ($bulan = 1; $bulan <= 12; $bulan++) {
            if ($bulan === 3) {
                $this->thr($payout);
            }
            foreach (Client::orderBy('id')->get() as $c) {
                $this->bulan($calc, $c, $bulan);
            }
            $this->command?->info('  '.Payroll::MONTHS[$bulan].' 2026 selesai');
        }
        $this->usulan();
        Carbon::setTestNow();
    }

    /** Sandi acak dibuat di komputer ini dan hanya ditulis ke file lokal. */
    private function akun(): void
    {
        $isi = "Akun contoh Payroll RSS (hanya untuk mencoba di komputer ini)\r\n\r\n";
        foreach (['Sari Permata' => ['keuangan', 'keuangan'], 'Wulan Anggraini' => ['hr', 'hr'], 'Rahmat Hidayat' => ['operasional', 'rahmat'], 'Yusuf Malik' => ['operasional', 'yusuf'], 'Dimas Nugroho' => ['admin', 'admin']] as $nama => [$peran, $email]) {
            $sandi = Str::password(12, true, true, false);
            $this->user[$nama] = User::create(['name' => $nama, 'email' => "$email@contoh.test", 'password' => $sandi, 'role' => $peran]);
            $isi .= str_pad(User::ROLES[$peran], 14).str_pad("$email@contoh.test", 28)."$sandi\r\n";
        }
        if (! app()->environment('testing')) {
            Storage::disk('local')->put('akun-contoh.txt', $isi);
        }
    }

    private function perusahaan(string $nama, array $k): void
    {
        [$kode, $kota, $gajian, $lokasi, $orang, $kali] = $k;
        $jenis = JobType::orderBy('id')->get();
        $c = Client::create(['name' => $nama, 'code' => $kode, 'city' => $kota, 'address' => 'Jalan Contoh No. '.mt_rand(1, 99), 'contact' => 'Bagian Umum', 'phone' => '0411000'.mt_rand(100, 999), 'payday' => $gajian, 'contract_start' => '2025-01-01', 'contract_end' => '2027-12-31', 'created_at' => '2025-01-01', 'updated_at' => '2025-01-01']);
        $lok = array_map(fn ($l) => $c->locations()->create(['name' => $l, 'city' => $kota, 'pic' => 'Koordinator '.$l]), $lokasi);
        $kunci = Employee::PAY;
        foreach ($orang as $j => $jumlah) {
            $upah = array_map(fn ($v) => (int) (round($v * $kali / 10000) * 10000), self::UPAH[$j]);
            $bayar = array_combine($kunci, [...$upah, 0]);
            $c->rates()->create(['job_type_id' => $jenis[$j]->id, 'pay_type' => 'bulanan'] + $bayar);
            foreach ($lok as $l) {
                $l->jobTypes()->attach($jenis[$j]);
            }
            // Beberapa orang tambahan yang sudah keluar di tengah tahun.
            $keluar = $jumlah >= 40 ? 2 : 0;
            for ($i = 0; $i < $jumlah + $keluar; $i++) {
                $this->karyawan($c, $lok[$i % count($lok)]->id, $jenis[$j]->id, $bayar, $i >= $jumlah);
            }
        }
        $c->rates()->create(['job_type_id' => $jenis[7]->id, 'pay_type' => 'harian', 'basic' => 175000]);
        $lok[0]->jobTypes()->attach($jenis[7]);
    }

    private function karyawan(Client $c, int $lokasi, int $jenis, array $bayar, bool $keluar): void
    {
        $n = ++$this->n;
        $rs = $c->code === 'RSHM';
        // 1600 pasangan nama depan dan belakang, tiap orang satu pasangan.
        $a = ($n * 7) % 40;
        $b = (intdiv($n, 40) * 11 + $n * 3) % 40;
        $nama = self::DEPAN[$a].' '.self::BELAKANG[$b];
        $masuk = $rs || mt_rand(1, 100) <= 90 ? Carbon::create(2025, mt_rand(1, 12), 1) : Carbon::create(2026, mt_rand(2, 10), mt_rand(1, 25));
        if ($keluar) {
            $masuk = Carbon::create(2025, 3, 1);
        }
        $bank = Employee::BANKS[[0, 0, 0, 0, 0, 1, 1, 1, 2, 2][mt_rand(0, 9)]];
        $kontrak = $rs ? Carbon::create(2026, 1, 1) : $masuk->copy();
        $e = Employee::create([
            'number' => 'RSS-'.str_pad((string) $n, 5, '0', STR_PAD_LEFT), 'name' => $nama, 'nik' => '99990000'.str_pad((string) $n, 8, '0', STR_PAD_LEFT), 'gender' => $n % 3 ? 'L' : 'P',
            'birth_place' => 'Makassar', 'birth_date' => Carbon::create(mt_rand(1975, 2004), mt_rand(1, 12), mt_rand(1, 28)), 'phone' => '0800'.str_pad((string) $n, 8, '0', STR_PAD_LEFT), 'address' => 'Jalan Contoh No. '.($n % 200 + 1), 'city' => $c->city,
            'client_id' => $c->id, 'location_id' => $lokasi, 'job_type_id' => $jenis, 'join_date' => $masuk, 'contract_start' => $kontrak, 'contract_end' => $rs ? '2026-12-31' : ($c->code === 'PBKT' && $n % 14 === 0 ? '2026-12-31' : '2027-12-31'),
            'leave_date' => $keluar ? Carbon::create(2026, mt_rand(4, 11), mt_rand(5, 25)) : null, 'leave_reason' => $keluar ? 'Mengundurkan diri' : null,
            'bank' => $bank, 'account_number' => '0000'.str_pad((string) $n, $bank === 'BRI' ? 11 : ($bank === 'BNI' ? 6 : 9), '0', STR_PAD_LEFT), 'account_name' => $nama, 'bpjs_tk' => '0000'.str_pad((string) $n, 7, '0', STR_PAD_LEFT), 'bpjs_kes' => '00000'.str_pad((string) $n, 8, '0', STR_PAD_LEFT),
            'ptkp' => ['TK/0', 'TK/0', 'TK/0', 'K/0', 'K/1', 'K/1', 'K/2', 'K/3', 'TK/1', 'K/0'][$n % 10],
        ] + $bayar);
        $e->salaryChanges()->create(['effective_date' => $masuk, 'pay' => $bayar, 'reason' => 'Gaji awal', 'user_id' => $this->user['Wulan Anggraini']->id]);
    }

    /** Keadaan yang perlu dicoba: gaji naik, rekening kosong, NIK kurang, kontrak pendek, tenaga harian. */
    private function khusus(): void
    {
        $orang = fn ($kode, $no) => Employee::whereRelation('client', 'code', $kode)->whereNull('leave_date')->where('join_date', '<', '2026-01-01')->orderBy('id')->skip($no)->first();
        foreach ([['RSHM', 4, 1.25], ['KMPN', 20, 1.3], ['KMPN', 45, 1.05]] as [$k, $no, $kali]) {
            $e = $orang($k, $no);
            $lama = $e->only(Employee::PAY);
            $baru = ['basic' => (int) (round($e->basic * $kali / 10000) * 10000), 'allow_position' => $kali > 1.2 ? 400000 : 0] + $lama;
            $e->salaryChanges()->create(['effective_date' => '2026-12-01', 'pay' => $baru, 'reason' => $kali > 1.2 ? 'Naik menjadi kepala regu' : 'Penyesuaian tahunan', 'user_id' => $this->user['Wulan Anggraini']->id]);
            $e->update($baru);
        }
        $orang('KMPN', 60)->update(['nik' => '999900000001']);
        $orang('KMPN', 80)->update(['bpjs_kes' => null]);
        $e = Employee::whereRelation('client', 'code', 'KMPN')->orderByDesc('id')->first();
        $e->update(['join_date' => '2026-12-07', 'contract_start' => '2026-12-07', 'bank' => null, 'account_number' => null]);
        $orang('RSHM', 8)->update(['join_date' => '2026-11-10', 'contract_start' => '2026-11-10']);
        // Tenaga pengganti dibayar harian.
        $c = Client::where('code', 'HTLB')->first();
        $this->karyawan($c, $c->locations()->first()->id, JobType::where('name', 'Tenaga pengganti')->value('id'), ['basic' => 175000] + array_fill_keys(Employee::PAY, 0), false);
        Employee::latest('id')->first()->update(['pay_type' => 'harian', 'join_date' => '2026-12-01', 'contract_start' => null, 'contract_end' => null, 'tk_active' => false, 'kes_active' => false]);
    }

    private function bulan(PayrollCalculator $calc, Client $c, int $bulan): void
    {
        $akhir = Carbon::create(2026, $bulan, 1)->endOfMonth();
        $gajian = Carbon::create(2026, $bulan, min($c->payday, $akhir->day), 9);
        $status = $bulan === 12 ? self::KLIEN[$c->name][6] : 'dibayar';
        $kirim = $bulan === 12 ? Carbon::create(2026, 12, 21, 15, mt_rand(5, 55)) : $gajian->copy()->subDays(4);
        Carbon::setTestNow($kirim);
        $ops = in_array($c->code, ['GDST', 'PBKT'], true) ? $this->user['Yusuf Malik'] : $this->user['Rahmat Hidayat'];
        $fin = $this->user['Sari Permata'];

        $p = Payroll::create(['client_id' => $c->id, 'year' => 2026, 'month' => $bulan, 'pay_date' => $gajian->toDateString(), 'work_days' => 26, 'status' => 'draf', 'opened_by' => $ops->id, 'saved_at' => $kirim]);
        $calc->sync($p);
        $sakit = null;
        foreach ($p->items()->orderBy('id')->get() as $no => $i) {
            $x = mt_rand(1, 1000);
            match (true) {
                $x <= 25 => $i->izin = mt_rand(1, 2), $x <= 40 => $i->sakit = 1, $x <= 60 => [$i->sakit_surat = mt_rand(1, 3), $sakit = $i],
                $x <= 68 => $i->alpa = 1, $x <= 95 => $i->cuti = mt_rand(1, 3), $x <= 190 => $i->overtime_hours = mt_rand(2, 14), $x <= 205 => $i->overtime_amount = mt_rand(2, 8) * 50000, default => null,
            };
            if ($i->pay_type === 'harian') {
                $i->fill(['paid_days' => 12, 'days_manual' => true]);
            }
            if ($bulan === 12 && $c->code === 'RSHM') {
                $i->fill(['izin' => $no === 1 ? 1 : 0, 'sakit' => 0, 'sakit_surat' => $no === 3 ? 2 : 0, 'alpa' => $no === 9 ? 1 : 0, 'cuti' => 0, 'overtime_hours' => $no === 6 ? 10 : 0, 'overtime_amount' => $no === 11 ? 1500000 : 0]);
                $sakit = $no === 3 ? $i : $sakit;
            }
            if ($bulan === 12 && $c->code === 'KMPN' && $no === 30) {
                $i->fill(['izin' => 0, 'overtime_hours' => 0, 'overtime_amount' => 1200000]);
            }
            if ($bulan === 12 && $status === 'draf' && $no > 60) {
                $i->fill(array_fill_keys(['izin', 'sakit', 'sakit_surat', 'alpa', 'cuti', 'overtime_hours', 'overtime_amount'], 0)); // baru terisi sebagian
            }
            $i->isDirty() && $i->save();
        }
        $this->bukti($p, $ops, "Rekap absensi {$c->name} {$p->label()}", null, 'Rekap bertanda tangan');
        if ($sakit && $status !== 'draf') {
            $this->bukti($p, $ops, 'Surat dokter '.$sakit->employee->name, $sakit->employee_id, 'Surat keterangan dokter');
        }
        if ($status === 'draf') {
            return;
        }
        $p->update(['status' => 'terkirim', 'sent_at' => $kirim, 'sent_by' => $ops->id]);
        $this->catat($ops, 'Absensi', "Mengirim absensi {$c->name} {$p->label()}", $kirim);
        if ($status === 'terkirim') {
            return;
        }
        $p->items()->where('pay_type', 'bulanan')->orderBy('id')->get()->filter(fn ($i) => $i->employee_id % 53 === 0)->each->update(['loan' => 250000]);
        Carbon::setTestNow($t = $kirim->copy()->addDay());
        $calc->calculate($p);
        $this->catat($fin, 'Hitung Gaji', "Menghitung gaji {$c->name} {$p->label()}", $t);
        if ($status === 'dihitung') {
            return;
        }
        $p->items()->whereNotNull('flags')->update(['note' => 'Sudah dicek ke perusahaan']);
        $p->update(['status' => 'siap']);
        if ($status === 'siap') {
            return;
        }
        Carbon::setTestNow($gajian);
        $this->buktiTransfer($p, $fin, "Bukti transfer {$c->name} {$p->label()}");
        $p->update(['status' => 'dibayar', 'paid_date' => $gajian->toDateString(), 'paid_by' => $fin->id]);
        $this->catat($fin, 'Transfer Bank', "Menandai gaji {$c->name} {$p->label()} sudah dibayar dengan 1 bukti transfer", $gajian);
    }

    private function thr(PayoutCalculator $payout): void
    {
        Carbon::setTestNow($t = Carbon::create(2026, 3, 12, 9));
        foreach (Client::orderBy('id')->get() as $c) {
            $p = Payout::create(['type' => 'thr', 'client_id' => $c->id, 'title' => 'Idul Fitri 2026', 'to_date' => '2026-03-20', 'pay_date' => '2026-03-12', 'status' => 'dihitung']);
            $payout->fill($p);
            $this->buktiTransfer($p, $this->user['Sari Permata'], "Bukti transfer THR {$c->name}");
            $p->update(['status' => 'dibayar', 'paid_date' => '2026-03-12', 'paid_by' => $this->user['Sari Permata']->id]);
            $this->catat($this->user['Sari Permata'], 'THR', "Menandai THR {$c->name} sudah dibayar", $t);
        }
    }

    private function usulan(): void
    {
        $t = Carbon::create(2026, 12, 24, 10);
        Carbon::setTestNow($t);
        $c = Client::where('code', 'MLPN')->first();
        $l = $c->locations()->orderBy('id')->get();
        $e = $c->employees()->active()->orderBy('id')->skip(12)->first();
        $u = $this->user['Rahmat Hidayat']->id;
        Proposal::create(['type' => 'baru', 'client_id' => $c->id, 'location_id' => $l[1]->id, 'job_type_id' => JobType::where('name', 'Security')->value('id'), 'name' => 'Bagas Contoh', 'effective_date' => '2027-01-02', 'phone' => '080000000001', 'note' => 'Menggantikan petugas parkir yang pindah', 'user_id' => $u]);
        Proposal::create(['type' => 'pindah', 'client_id' => $c->id, 'location_id' => $l[2]->id, 'employee_id' => $e->id, 'job_type_id' => $e->job_type_id, 'name' => $e->name, 'effective_date' => '2027-01-01', 'note' => 'Permintaan perusahaan', 'user_id' => $u]);
    }

    private function catat(User $u, string $menu, string $isi, Carbon $waktu): void
    {
        DB::table('activity_logs')->insert(['user_id' => $u->id, 'menu' => $menu, 'description' => $isi, 'created_at' => $waktu]);
    }

    private function bukti(Payroll $p, User $u, string $judul, ?int $orang, string $ket): void
    {
        $path = "bukti-absensi/{$p->id}/".Str::random(20).'.pdf';
        Storage::disk('local')->put($path, $pdf = self::pdf($judul));
        $p->evidences()->create(['employee_id' => $orang, 'path' => $path, 'name' => "$judul.pdf", 'size' => strlen($pdf), 'note' => $ket, 'user_id' => $u->id]);
    }

    private function buktiTransfer(Payroll|Payout $p, User $u, string $judul): void
    {
        $path = 'bukti-transfer/'.Str::lower(class_basename($p))."-{$p->id}/".Str::random(20).'.pdf';
        Storage::disk('local')->put($path, $pdf = self::pdf($judul));
        $p->proofs()->create(['path' => $path, 'name' => "$judul.pdf", 'size' => strlen($pdf), 'user_id' => $u->id]);
    }

    /** PDF satu halaman yang jelas bertuliskan contoh. */
    public static function pdf(string $judul): string
    {
        $aman = str_replace(['\\', '(', ')'], ['\\\\', '\(', '\)'], Str::ascii($judul));
        $isi = "BT /F1 34 Tf 60 740 Td (CONTOH) Tj /F1 16 Tf 0 -44 Td ($aman) Tj /F1 11 Tf 0 -28 Td (Berkas contoh untuk mencoba aplikasi. Bukan dokumen asli.) Tj ET";
        $obj = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>', '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>', '<< /Length '.strlen($isi)." >>\nstream\n$isi\nendstream", '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
        $pdf = "%PDF-1.4\n";
        $pos = [];
        foreach ($obj as $n => $o) {
            $pos[] = strlen($pdf);
            $pdf .= ($n + 1)." 0 obj\n$o\nendobj\n";
        }
        $x = strlen($pdf);

        return $pdf."xref\n0 6\n0000000000 65535 f \n".implode('', array_map(fn ($p) => sprintf("%010d 00000 n \n", $p), $pos))."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n$x\n%%EOF";
    }
}
