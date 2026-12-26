<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Employee;
use App\Models\JobType;
use App\Models\Payout;
use App\Models\Payroll;
use App\Models\Proposal;
use App\Models\Setting;
use App\Models\User;
use App\Services\PayoutCalculator;
use App\Services\Pph21Calculator;
use Database\Seeders\TaxReferenceSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class AlurTest extends TestCase
{
    use DatabaseTruncation;

    private array $u = [];

    private Client $c;

    private JobType $j;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->seed(TaxReferenceSeeder::class);
        foreach (array_keys(User::ROLES) as $r) {
            $this->u[$r] = User::create(['name' => ucfirst($r), 'email' => "$r@contoh.test", 'password' => 'rahasia-uji-1', 'role' => $r])->fresh();
        }
        $this->j = JobType::firstOrCreate(['name' => 'Security']);
        $this->c = $this->klien('Uji', 'UJI');
        foreach (range(1, 3) as $n) {
            $this->orang($n);
        }
    }

    /** Kesalahan 500 selalu menggagalkan tes, walau tidak diperiksa di tempatnya. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $r = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        $this->assertNotSame(500, $r->baseResponse->getStatusCode(), "$method $uri: ".($r->baseResponse->exception ?? null)?->getMessage());

        return $r;
    }

    private function klien(string $nama, string $kode): Client
    {
        $c = Client::create(['name' => $nama, 'code' => $kode, 'payday' => 28]);
        $l = $c->locations()->create(['name' => 'Pos 1']);
        $l->jobTypes()->attach($this->j);
        $c->rates()->create(['job_type_id' => $this->j->id, 'basic' => 4000000, 'allow_meal' => 500000]);

        return $c;
    }

    private function orang(int $n, array $d = [], ?Client $c = null): Employee
    {
        $c ??= $this->c;

        return Employee::create($d + ['number' => 'RSS-0000'.$n, 'name' => "Orang $n", 'nik' => '999900000000000'.$n, 'client_id' => $c->id, 'location_id' => $c->locations()->first()->id, 'job_type_id' => $this->j->id,
            'join_date' => '2025-01-01', 'contract_start' => '2026-01-01', 'contract_end' => '2026-12-31', 'basic' => 4000000, 'allow_meal' => 500000, 'bank' => 'BRI', 'account_number' => '00000000000000'.$n, 'account_name' => "Orang $n", 'bpjs_tk' => '1', 'bpjs_kes' => '1']);
    }

    private function sebagai(string $r): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->u[$r]);
    }

    private function isian(string $bulan, ?Client $c = null, int $hari = 26): array
    {
        return ['month' => (int) substr($bulan, 5), 'year' => (int) substr($bulan, 0, 4), 'work_days' => $hari, 'pay_date' => "$bulan-28", 'client_id' => ($c ?? $this->c)->id];
    }

    private function buka(string $bulan = '2026-11', ?Client $c = null, int $hari = 26): Payroll
    {
        $this->sebagai('operasional')->post('/absensi', $this->isian($bulan, $c, $hari))->assertSessionHasNoErrors()->assertRedirect();

        return Payroll::latest('id')->first();
    }

    private function hitung(string $bulan = '2026-11'): Payroll
    {
        $p = $this->buka($bulan);
        $this->post("/absensi/{$p->id}/kirim")->assertRedirect('/absensi');
        $this->sebagai('keuangan')->post("/gaji/{$p->id}/hitung")->assertRedirect("/gaji/{$p->id}/hitungan");

        return $p->fresh();
    }

    private function pdf(string $n = 'bukti.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($n, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");
    }

    public function test_hak_akses_tiap_peran(): void
    {
        $this->get('/')->assertRedirect('/masuk');
        $boleh = [
            'operasional' => ['absensi' => 200, 'usulan' => 200, 'karyawan' => 403, 'perusahaan' => 403, 'gaji' => 403, 'transfer' => 403, 'laporan' => 403, 'kompensasi' => 403, 'pengaturan/pengguna' => 403],
            'hr' => ['absensi' => 403, 'usulan' => 403, 'karyawan' => 200, 'perusahaan' => 200, 'gaji' => 403, 'slip' => 403, 'laporan' => 403, 'pengaturan/pajak' => 403],
            'keuangan' => ['absensi' => 200, 'usulan' => 403, 'karyawan' => 200, 'perusahaan' => 200, 'gaji' => 200, 'transfer' => 200, 'thr' => 200, 'laporan' => 200, 'pengaturan/catatan' => 403],
            'admin' => ['absensi' => 200, 'karyawan' => 200, 'gaji' => 200, 'laporan' => 200, 'pengaturan/pengguna' => 200, 'pengaturan/hak-akses' => 200, 'pengaturan/pajak' => 200, 'pengaturan/bpjs' => 200, 'pengaturan/catatan' => 200, 'pengaturan/cadangan' => 200],
        ];
        foreach ($boleh as $r => $hal) {
            foreach (['' => 200] + $hal as $u => $s) {
                $this->assertSame($s, $this->sebagai($r)->get("/$u")->status(), "$r membuka /$u");
            }
        }
    }

    public function test_absensi_hanya_dibuka_dan_diisi_operasional(): void
    {
        foreach (['keuangan', 'admin'] as $r) {
            $this->sebagai($r)->post('/absensi', $this->isian('2026-11'))->assertForbidden();
            $this->sebagai($r)->get('/absensi')->assertDontSee('Buka absensi baru');
        }
        $p = $this->buka();
        $this->assertCount(3, $p->items);
        foreach (['simpan', 'kirim', 'bukti'] as $x) {
            $this->sebagai('keuangan')->post("/absensi/{$p->id}/$x")->assertForbidden();
        }
        $this->sebagai('operasional')->get('/absensi')->assertSee('Buka absensi baru');
        // Dibuka dua kali tidak menjadi dua.
        $this->buka();
        $this->assertSame(1, Payroll::count());
    }

    public function test_operasional_hanya_melihat_perusahaan_yang_dipegang(): void
    {
        $lain = $this->klien('Lain', 'LN');
        $this->orang(9, [], $lain);
        $p = $this->buka('2026-11', $lain);
        $this->u['operasional']->clients()->attach($this->c);
        $this->sebagai('operasional')->get("/absensi/{$p->id}")->assertForbidden();
        $this->post("/absensi/{$p->id}/simpan", ['data' => '{}'])->assertForbidden();
        $this->get('/absensi?dari=2026-11-01&sampai=2026-11-30')->assertOk()->assertDontSee('Lain');
        $this->post('/absensi', $this->isian('2026-10', $lain))->assertForbidden();
    }

    public function test_draf_bukti_kirim_dan_kembalikan(): void
    {
        $p = $this->buka();
        $i = $p->items()->first();
        $this->post("/absensi/{$p->id}/simpan", ['data' => json_encode([$i->id => ['alpa' => '1', 'overtime_hours' => '7,5', 'overtime_amount' => '150.000']])])->assertRedirect('/absensi');
        $i->refresh();
        $this->assertSame([1.0, 7.5, 150000], [(float) $i->alpa, (float) $i->overtime_hours, $i->overtime_amount]);
        $this->assertNotNull($p->fresh()->saved_at);
        $this->post("/absensi/{$p->id}/simpan", ['data' => json_encode([$i->id => ['izin' => '31']])])->assertSessionHasErrors('data');

        $this->post("/absensi/{$p->id}/bukti", ['file' => UploadedFile::fake()->create('foto.jpg', 5)])->assertSessionHasErrors('file');
        $this->post("/absensi/{$p->id}/bukti", ['file' => $this->pdf(), 'employee_id' => $i->employee_id])->assertSessionHasNoErrors();
        $b = $p->evidences()->first();
        $this->get("/bukti/{$b->id}")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->sebagai('hr')->get("/bukti/{$b->id}")->assertForbidden();

        $this->sebagai('operasional')->post("/absensi/{$p->id}/kirim");
        $this->post("/absensi/{$p->id}/simpan", ['data' => '{}'])->assertSessionHasErrors('data');
        $this->delete("/bukti/{$b->id}")->assertSessionHasErrors('data');
        $this->sebagai('keuangan')->post("/absensi/{$p->id}/kembalikan", [])->assertSessionHasErrors('alasan');
        $this->post("/absensi/{$p->id}/kembalikan", ['alasan' => 'Lembur salah'])->assertRedirect('/absensi');
        $this->assertTrue($p->fresh()->isDraft());
        $this->sebagai('operasional')->get("/absensi/{$p->id}")->assertSee('Lembur salah');
        $this->delete("/bukti/{$b->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, $p->evidences()->count());
    }

    public function test_isi_absensi_dari_excel(): void
    {
        $p = $this->buka();
        $x = IOFactory::load($this->simpan($this->get("/absensi/{$p->id}/templat")->streamedContent()));
        $s = $x->getActiveSheet();
        $this->assertSame('RSS-00001', $s->getCell('A2')->getValue());
        $s->setCellValue('G2', 2)->setCellValue('J3', 250000);
        $s->fromArray(['', 'Tidak Dikenal', '', 1], null, 'A5');
        $f = tempnam(sys_get_temp_dir(), 'uji').'.xlsx';
        (new Xlsx($x))->save($f);
        $this->post("/absensi/{$p->id}/excel", ['file' => new UploadedFile($f, 'absensi.xlsx', null, null, true)])->assertOk()->assertSee('1 nama tidak ditemukan');
        $id = $p->items()->orderByDesc('employee_id')->first();
        $this->post("/absensi/{$p->id}/excel/pakai", ['pilih' => [2 => $id->id]])->assertRedirect("/absensi/{$p->id}");
        $i = $p->items()->orderBy('employee_id')->get();
        $this->assertSame([2.0, 250000, 1.0], [(float) $i[0]->alpa, $i[1]->overtime_amount, (float) $i[2]->izin]);
    }

    private function simpan(string $isi): string
    {
        file_put_contents($f = tempnam(sys_get_temp_dir(), 'uji').'.xlsx', $isi);

        return $f;
    }

    public function test_hitungan_gaji_dan_pinjaman(): void
    {
        $p = $this->buka();
        $i = $p->items()->orderBy('employee_id')->first();
        $this->post("/absensi/{$p->id}/simpan", ['data' => json_encode([$i->id => ['alpa' => '1', 'overtime_hours' => '10']])]);
        $this->sebagai('keuangan')->post('/gaji/mulai', $this->isian('2026-11'))->assertSessionHasErrors('client_id');
        $this->sebagai('operasional')->post("/absensi/{$p->id}/kirim");
        $this->sebagai('keuangan')->post('/gaji/mulai', ['pay_date' => '2026-11-27'] + $this->isian('2026-11'))->assertRedirect("/gaji/{$p->id}/data");

        // Pinjaman tidak ada lagi di halaman hitung gaji, hanya di rincian tiap orang.
        $this->get("/gaji/{$p->id}/data")->assertDontSee('injaman');
        $this->post("/gaji/{$p->id}/hitung");
        $i->refresh();
        $lembur = (int) round(10 * 4000000 / 173);
        $kotor = 4500000 - 200000 + $lembur;
        $this->assertSame([$lembur, $kotor], [$i->overtime, $i->gross]);
        $this->assertSame([80000, 40000, 40000], [$i->jht_emp, $i->jp_emp, $i->kes_emp]);
        $this->assertSame($kotor + 9600 + 12000 + 160000, $i->taxable);
        $this->assertSame($kotor - 160000 - $i->pph21, $i->net);
        $this->get("/gaji/{$p->id}/hitungan")->assertOk()->assertDontSee('injaman');
        $this->get("/gaji/rincian/{$i->id}")->assertSee('Pinjaman (Rp)');

        $lama = $i->net;
        $this->post("/gaji/rincian/{$i->id}", ['loan' => '100.000', 'other_cut' => '', 'addition' => '50.000', 'note' => ''])->assertSessionHasNoErrors();
        $j = $i->fresh();
        $this->assertSame([100000, 50000, $lama - 50000 - ($j->pph21 - $i->pph21)], [$j->loan, $j->addition, $j->net]);
        $this->post("/gaji/{$p->id}/hitung");
        $this->assertSame([100000, $j->net], [$i->fresh()->loan, $i->fresh()->net]); // tetap ada setelah hitung ulang
        foreach (['operasional', 'hr'] as $r) {
            $this->sebagai($r)->post("/gaji/rincian/{$i->id}", ['loan' => 1])->assertForbidden();
        }
    }

    public function test_masuk_dan_keluar_di_tengah_bulan_dibayar_menurut_hari(): void
    {
        Employee::find(1)->update(['join_date' => '2026-11-16']);
        Employee::find(2)->update(['leave_date' => '2026-11-10']);
        $p = $this->hitung();
        $i = $p->items()->orderBy('employee_id')->get();
        $this->assertSame([13, 2250000], [$i[0]->paid_days, $i[0]->wage]); // 26 x 15/30
        $this->assertSame([9, (int) round(4500000 / 26 * 9)], [$i[1]->paid_days, $i[1]->wage]); // 26 x 10/30
        $this->assertSame([26, 4500000], [$i[2]->paid_days, $i[2]->wage]);
    }

    public function test_pph21_setahun_sama_dengan_pajak_terutang(): void
    {
        Employee::query()->update(['basic' => 12000000, 'ptkp' => 'TK/0']);
        foreach (range(1, 12) as $b) {
            $p = $this->hitung(sprintf('2026-%02d', $b));
        }
        $e = Employee::first();
        $semua = $e->payrollItems()->get();
        $this->assertCount(12, $semua);
        $pajak = app(Pph21Calculator::class)->annual('TK/0', $semua->sum('taxable'), $semua->sum(fn ($i) => $i->jht_emp + $i->jp_emp), 12, 0, true);
        $this->assertGreaterThan(0, $pajak['pph']);
        $this->assertEqualsWithDelta($pajak['pph'], $semua->sum('pph21'), 1);
    }

    public function test_yang_tidak_biasa_harus_diperiksa_sebelum_transfer(): void
    {
        Employee::find(1)->update(['account_number' => null]);
        $p = $this->buka();
        $i = $p->items()->where('employee_id', 2)->first();
        $this->post("/absensi/{$p->id}/simpan", ['data' => json_encode([$i->id => ['overtime_amount' => '1.500.000']])]);
        $this->post("/absensi/{$p->id}/kirim");
        $this->sebagai('keuangan')->post("/gaji/{$p->id}/hitung");
        $this->post("/gaji/{$p->id}/lanjut")->assertSessionHas('gagal');
        $this->post("/gaji/rincian/{$i->id}", ['loan' => 0, 'other_cut' => 0, 'addition' => 0, 'note' => 'Ada surat perintah']);
        $blok = $p->items()->where('employee_id', 1)->first();
        $this->post("/gaji/rincian/{$blok->id}", ['loan' => 0, 'other_cut' => 0, 'addition' => 0, 'note' => 'Biarkan']);
        $this->post("/gaji/{$p->id}/lanjut")->assertSessionHas('gagal'); // tanpa rekening tidak bisa dilewati
        Employee::find(1)->update(['account_number' => '000000000000001']);
        $this->post("/gaji/{$p->id}/hitung");
        $this->post("/gaji/{$p->id}/lanjut")->assertRedirect("/transfer/{$p->id}");
        $this->assertSame('siap', $p->fresh()->status);
    }

    public function test_dibayar_wajib_dengan_bukti_transfer(): void
    {
        $p = $this->hitung();
        $this->get("/transfer/{$p->id}")->assertRedirect("/gaji/{$p->id}/data");
        $this->post("/transfer/{$p->id}/dibayar", ['paid_date' => '2026-11-28', 'files' => [$this->pdf()]])->assertStatus(409);
        $this->post("/gaji/{$p->id}/lanjut");
        $this->get("/slip/{$p->id}/semua")->assertStatus(409);

        $this->post("/transfer/{$p->id}/dibayar", ['paid_date' => '2026-11-28'])->assertSessionHasErrors('files');
        $this->post("/transfer/{$p->id}/dibayar", ['paid_date' => '2026-11-28', 'files' => [UploadedFile::fake()->create('virus.exe', 3)]])->assertSessionHasErrors('files.0');
        $this->post("/transfer/{$p->id}/dibayar", ['paid_date' => '2026-12-31', 'files' => [$this->pdf()]])->assertSessionHasErrors('paid_date');
        $this->assertSame(['siap', 0], [$p->fresh()->status, $p->proofs()->count()]);

        $this->get("/transfer/{$p->id}/file/BRI")->assertOk();
        $this->get("/transfer/{$p->id}/isi/BRI?unduh=excel")->assertOk();
        $this->post("/transfer/{$p->id}/dibayar", ['paid_date' => '2026-11-28', 'files' => [$this->pdf('BRI.pdf')]])->assertRedirect("/transfer/{$p->id}");
        $this->assertTrue($p->fresh()->isPaid());
        $this->get('/transfer?dari=2026-11-01&sampai=2026-11-30')->assertSee('Unduh bukti (1)');
        $this->get("/transfer/{$p->id}/bukti")->assertOk()->assertDownload('BRI.pdf');
        $this->get("/slip/{$p->id}")->assertOk()->assertSee('Orang 1');
        $this->assertSame(['Orang 1-RSS-00001.pdf', 'Orang 2-RSS-00002.pdf', 'Orang 3-RSS-00003.pdf'], $this->isiArsip($this->get("/slip/{$p->id}/semua")->assertOk()));
        $this->sebagai('operasional')->get("/transfer/{$p->id}/bukti")->assertForbidden();

        // Terkunci: tidak bisa dihitung, diubah, atau dikembalikan.
        $i = $p->items()->first();
        $this->sebagai('keuangan')->post("/gaji/{$p->id}/hitung")->assertStatus(409);
        $this->post("/gaji/rincian/{$i->id}", ['loan' => 1])->assertStatus(409);
        $this->post("/absensi/{$p->id}/kembalikan", ['alasan' => 'coba'])->assertStatus(409);
        $this->post("/transfer/{$p->id}/buka-kunci", ['alasan' => 'Salah hitung lembur'])->assertForbidden();
        $this->sebagai('admin')->post("/transfer/{$p->id}/buka-kunci", ['alasan' => 'x'])->assertSessionHasErrors('alasan');
        $this->post("/transfer/{$p->id}/buka-kunci", ['alasan' => 'Salah hitung lembur'])->assertRedirect("/gaji/{$p->id}/hitungan");

        // Setelah dibuka, bukti baru tetap wajib. Dua bukti diunduh sebagai ZIP.
        $this->post("/gaji/{$p->id}/lanjut");
        $this->post("/transfer/{$p->id}/dibayar", ['paid_date' => '2026-11-29'])->assertSessionHasErrors('files');
        $this->post("/transfer/{$p->id}/dibayar", ['paid_date' => '2026-11-29', 'files' => [$this->pdf('Ulang.pdf')]]);
        $this->get("/transfer/{$p->id}/bukti")->assertOk()->assertDownload('Bukti transfer Uji November 2026.zip');
        $this->assertTrue(ActivityLog::where('description', 'like', '%Salah hitung lembur%')->exists());
    }

    public function test_kompensasi_dihitung_dan_bisa_diubah(): void
    {
        $this->assertSame(1.73, PayoutCalculator::contractMonths(Carbon::parse('2026-11-10'), Carbon::parse('2026-12-31')));
        $this->assertSame(12.0, PayoutCalculator::contractMonths(Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31')));
        Employee::find(2)->update(['contract_start' => '2026-07-01']);
        $this->orang(4, ['contract_end' => '2027-06-30']);
        $this->sebagai('keuangan')->post('/bayar/kompensasi', ['client_id' => $this->c->id, 'from_date' => '2026-12-01', 'to_date' => '2026-12-31', 'pay_date' => '2026-12-31'])->assertSessionHasNoErrors();
        $k = Payout::first();
        $this->assertSame([4500000, 2250000, 4500000], $k->items()->orderBy('employee_id')->pluck('calculated')->all());

        $i = $k->items()->orderBy('employee_id')->first();
        $this->post("/bayar/{$k->id}/simpan", ['data' => json_encode([$i->id => ['amount' => '5.000.000', 'note' => 'Kesepakatan']])])->assertSessionHasNoErrors();
        $this->assertSame([4500000, 5000000, 'Kesepakatan'], [$i->fresh()->calculated, $i->fresh()->amount, $i->fresh()->note]);
        $this->post("/bayar/{$k->id}/hitung");
        $this->assertSame(5000000, $i->fresh()->amount);
        $this->sebagai('operasional')->post("/bayar/{$k->id}/simpan", ['data' => '{}'])->assertForbidden();

        $this->sebagai('keuangan')->get("/bayar/{$k->id}/transfer")->assertSee('11.750.000');
        $this->get("/bayar/{$k->id}/file/BRI")->assertOk();
        Carbon::setTestNow('2026-12-31 10:00');
        $this->post("/bayar/{$k->id}/dibayar", ['paid_date' => '2026-12-31'])->assertSessionHasErrors('files');
        $this->post("/bayar/{$k->id}/dibayar", ['paid_date' => '2026-12-31', 'files' => [$this->pdf()]])->assertSessionHasNoErrors();
        $this->get('/kompensasi')->assertSee('Unduh bukti (1)');
        $this->get("/bayar/{$k->id}/bukti")->assertOk();
        $this->assertCount(3, $this->isiArsip($this->get("/bayar/{$k->id}/slip")->assertOk()));
        $this->post("/bayar/{$k->id}/simpan", ['data' => json_encode([$i->id => ['amount' => '1']])])->assertStatus(409);
        // Kontrak yang sudah dibayar tidak ikut dihitung lagi.
        $this->post('/bayar/kompensasi', ['client_id' => $this->c->id, 'from_date' => '2026-12-01', 'to_date' => '2026-12-31', 'pay_date' => '2026-12-31'])->assertSessionHasErrors('client_id');
    }

    public function test_pajak_kompensasi_ikut_gaji_bulan_yang_sama(): void
    {
        $p = $this->hitung();
        $sebelum = $p->items()->first();
        $this->post('/bayar/kompensasi', ['client_id' => $this->c->id, 'from_date' => '2026-12-01', 'to_date' => '2026-12-31', 'pay_date' => '2026-11-30']);
        $k = Payout::first();
        $this->get("/bayar/{$k->id}")->assertSee('Tekan Hitung ulang di menu Hitung Gaji');
        $this->post("/gaji/{$p->id}/hitung");
        $i = $sebelum->fresh();
        $this->assertSame(4500000, $i->payout_income);
        $this->assertSame($sebelum->taxable + 4500000, $i->taxable);
        $this->assertGreaterThan($sebelum->pph21, $i->pph21);
        $this->assertSame($sebelum->gross, $i->gross);
        $this->get("/bayar/{$k->id}")->assertDontSee('Tekan Hitung ulang di menu');
    }

    public function test_thr_menurut_masa_kerja_dan_tidak_bisa_diubah(): void
    {
        Employee::find(2)->update(['join_date' => '2025-12-20']);
        Employee::find(3)->update(['join_date' => '2026-03-10']);
        $this->sebagai('keuangan')->post('/bayar/thr', ['client_id' => $this->c->id, 'title' => 'Idul Fitri 2026', 'to_date' => '2026-03-20', 'pay_date' => '2026-03-12'])->assertSessionHasNoErrors();
        $k = Payout::first();
        $this->assertSame([4500000, 1125000], $k->items()->orderBy('employee_id')->pluck('amount')->all());
        $this->post("/bayar/{$k->id}/simpan", ['data' => '{}'])->assertForbidden();
        $this->get("/bayar/{$k->id}")->assertOk();
        $this->delete("/bayar/{$k->id}")->assertRedirect('/thr');
        $this->assertSame(0, Payout::count());
    }

    public function test_semua_laporan_bisa_dibuka_dan_diunduh(): void
    {
        $p = $this->hitung();
        $this->post("/gaji/{$p->id}/lanjut");
        $this->post("/transfer/{$p->id}/dibayar", ['paid_date' => '2026-11-28', 'files' => [$this->pdf()]]);
        $this->buka('2026-12');
        $net = (int) $p->items()->sum('net');
        $this->sebagai('keuangan');
        $this->get('/laporan')->assertDontSee('direksi')->assertDontSee('Direksi');
        foreach (['ringkasan', 'jenis', 'perusahaan', 'bank', 'biaya', 'pph21', 'bpjs', 'cadangan'] as $t) {
            foreach (['', '&unduh=excel', '&unduh=pdf'] as $x) {
                $this->get("/laporan/$t?dari=2026-11-01&sampai=2026-11-30$x")->assertOk();
            }
        }
        $this->get('/laporan/bank?dari=2026-11-01&sampai=2026-11-30')->assertSee(rp($net));
        // Desember belum dihitung, jadi memakai angka November dan diberi tahu.
        $this->get('/laporan?dari=2026-12-01&sampai=2026-12-31')->assertSee('Uji memakai angka bulan sebelumnya')->assertSee('3 orang');
        $this->get('/laporan/bank?dari=2026-12-01&sampai=2026-12-31')->assertDontSee(rp($net));
        $this->get("/laporan/jenis?dari=2026-11-01&sampai=2026-11-30&popup=1&id={$this->j->id}")->assertOk()->assertSee('Pos 1 (3)');
        $this->get("/laporan/perusahaan?dari=2026-11-01&sampai=2026-11-30&popup=1&id={$this->c->id}")->assertOk()->assertSee('Security');
        foreach (['absensi', 'karyawan', 'tarif', 'aturan'] as $a) {
            $this->get("/gaji/{$p->id}/lihat/$a?popup=1")->assertOk();
            $this->get("/gaji/{$p->id}/lihat/$a?unduh=excel")->assertOk();
        }
        $this->get("/gaji/{$p->id}/banding")->assertOk();
    }

    public function test_hr_mengelola_perusahaan_dan_karyawan(): void
    {
        $this->sebagai('hr')->post('/perusahaan', ['name' => 'Baru Jaya', 'code' => 'bjy', 'payday' => 25, 'jenis' => [$this->j->id]])->assertSessionHasNoErrors();
        $c = Client::where('code', 'BJY')->firstOrFail();
        $this->post("/perusahaan/{$c->id}/lokasi", ['name' => 'Gerbang', 'jenis' => [$this->j->id]])->assertSessionHasNoErrors();
        $this->post("/perusahaan/{$c->id}/tarif", ['job_type_id' => $this->j->id, 'pay_type' => 'bulanan', 'effective_date' => '2026-12-01', 'basic' => '4.100.000', 'allow_meal' => '200.000'])->assertSessionHasNoErrors();
        $aturan = $c->fresh()->only([...Client::RULES]);
        $this->post("/perusahaan/{$c->id}/aturan", ['cut_alpa' => '175.000', 'jkk_com' => '0,54'] + $aturan)->assertSessionHasNoErrors();
        $this->assertSame([175000, 0.54], [$c->fresh()->cut_alpa, $c->fresh()->jkk_com]);
        foreach (['profil', 'lokasi', 'jenis', 'pajak', 'aturan'] as $t) {
            $this->get("/perusahaan/{$c->id}/$t")->assertOk();
        }

        $d = ['name' => 'Karyawan Uji', 'nik' => '9999 0000 0000 0077', 'client_id' => $c->id, 'location_id' => $c->locations()->first()->id, 'job_type_id' => $this->j->id, 'join_date' => '2026-12-01', 'pay_type' => 'bulanan', 'basic' => '4.100.000', 'ptkp' => 'K/1', 'bank' => 'BNI', 'account_number' => '0000000077'];
        $this->post('/karyawan', ['berkas' => $this->pdf(), 'location_id' => $this->c->locations()->first()->id] + $d)->assertSessionHasErrors('location_id');
        $this->post('/karyawan', ['nik' => '9999000000000001'] + $d)->assertSessionHasErrors('nik');
        $this->post('/karyawan', $d)->assertSessionHasErrors('berkas'); // tanpa PDF tidak bisa disimpan
        $this->post('/karyawan', ['berkas' => UploadedFile::fake()->create('ktp.jpg', 5)] + $d)->assertSessionHasErrors('berkas');
        $this->post('/karyawan', ['berkas' => $this->pdf('KTP.pdf')] + $d)->assertSessionHasNoErrors();
        $e = Employee::where('name', 'Karyawan Uji')->firstOrFail();
        $this->assertSame('RSS-00004', $e->number);
        foreach (['diri', 'pekerjaan', 'bank', 'riwayat'] as $t) {
            $this->get("/karyawan/{$e->id}/$t")->assertOk();
        }
        $this->get("/karyawan/{$e->id}/berkas")->assertOk()->assertHeader('content-type', 'application/pdf');
        $lama = $e->doc_path;
        $this->post("/karyawan/{$e->id}/berkas", ['berkas' => $this->pdf('Baru.pdf')])->assertSessionHasNoErrors();
        $this->assertSame('Baru.pdf', $e->fresh()->doc_name);
        Storage::disk('local')->assertMissing($lama);
        $this->get('/karyawan?data=berkas')->assertSee('Orang 1')->assertDontSee('Karyawan Uji');
        $this->sebagai('operasional')->get("/karyawan/{$e->id}/berkas")->assertForbidden();
        $this->sebagai('keuangan')->post('/karyawan', ['nik' => '9999000000000088'] + $d)->assertForbidden();
        $this->post("/perusahaan/{$c->id}/tarif", [])->assertForbidden();
    }

    public function test_kenaikan_gaji_tidak_mengubah_bulan_lama(): void
    {
        $e = Employee::first();
        $this->sebagai('hr')->post("/karyawan/{$e->id}/gaji", ['client_id' => $e->client_id, 'location_id' => $e->location_id, 'job_type_id' => $e->job_type_id, 'effective_date' => '2026-12-01', 'alasan' => 'Naik', 'pay_type' => 'bulanan', 'basic' => '5.000.000', 'allow_meal' => '500.000'])->assertSessionHasNoErrors();
        $this->assertSame(5000000, $e->fresh()->basic);
        $this->assertSame(4000000, $this->hitung('2026-11')->items()->where('employee_id', $e->id)->value('basic'));
        $this->assertSame(5000000, $this->hitung('2026-12')->items()->where('employee_id', $e->id)->value('basic'));
        $this->sebagai('hr')->post("/karyawan/{$e->id}/keluar", ['leave_date' => '2026-12-15', 'alasan' => 'Mundur'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-15', $e->fresh()->leave_date->toDateString());
    }

    public function test_usulan_operasional_sampai_diterima_hr(): void
    {
        $l2 = $this->c->locations()->create(['name' => 'Pos 2']);
        $l2->jobTypes()->attach($this->j);
        $this->sebagai('operasional')->get('/usulan/ajukan')->assertOk()->assertDontSee('4.000.000')->assertDontSee('9999000000000001');
        $this->post('/usulan', ['type' => 'pindah', 'orang' => 'RSS-00001 Orang 1', 'client_id' => $this->c->id, 'location_id' => $l2->id, 'job_type_id' => $this->j->id, 'effective_date' => '2026-12-21'])->assertSessionHasNoErrors();
        $this->post('/usulan', ['type' => 'keluar', 'orang' => 'RSS-00002 Orang 2', 'effective_date' => '2026-12-22'])->assertSessionHasNoErrors();
        [$a, $b] = Proposal::orderBy('id')->get()->all();
        $this->post("/usulan-karyawan/{$a->id}/selesai")->assertForbidden();
        $this->sebagai('hr')->get('/usulan-karyawan')->assertSee('Orang 1');
        $this->post("/usulan-karyawan/{$a->id}/selesai")->assertSessionHas('pesan');
        $this->post("/usulan-karyawan/{$b->id}/kembali", ['reason' => 'Lengkapi surat'])->assertSessionHasNoErrors();
        $this->assertSame($l2->id, Employee::find(1)->location_id);
        $this->assertNull(Employee::find(2)->leave_date);
        $this->assertSame('dikembalikan', $b->fresh()->status);
    }

    public function test_impor_karyawan(): void
    {
        $k = ['Nama*', 'NIK*', 'Lokasi*', 'Jenis tenaga kerja*', 'Tanggal masuk*', 'Bank', 'Nomor rekening'];
        $x = new Spreadsheet;
        $x->getActiveSheet()->fromArray([$k, ['Impor Satu', "'9999000000000101", 'Pos 1', 'security', '02/12/2026', 'bri', "'000000000101"], ['Impor Dua', '123', 'Pos 9', 'Security', '2026-12-02', '', '']]);
        $f = tempnam(sys_get_temp_dir(), 'uji').'.xlsx';
        (new Xlsx($x))->save($f);
        $this->sebagai('hr')->post('/karyawan/impor', ['client_id' => $this->c->id, 'file' => new UploadedFile($f, 'k.xlsx', null, null, true)])->assertOk()->assertSee('NIK 3 digit');
        $this->post('/karyawan/impor/simpan')->assertRedirect();
        $e = Employee::where('name', 'Impor Satu')->firstOrFail();
        $this->assertSame(['9999000000000101', 'BRI', 4000000, '2026-12-02'], [$e->nik, $e->bank, $e->basic, $e->join_date->toDateString()]);
        $this->assertFalse(Employee::where('name', 'Impor Dua')->exists());
    }

    public function test_masuk_sandi_dan_pengguna(): void
    {
        $this->post('/masuk', ['email' => 'keuangan@contoh.test', 'password' => 'salah'])->assertSessionHasErrors('email');
        $this->post('/masuk', ['email' => 'keuangan@contoh.test', 'password' => 'rahasia-uji-1'])->assertRedirect('/');
        $this->post('/keluar');
        $this->post('/masuk/contoh', ['role' => 'admin'])->assertNotFound(); // hanya di komputer sendiri
        $this->post('/lupa-sandi', ['email' => 'hr@contoh.test'])->assertRedirect('/masuk');
        $this->assertNotNull($this->u['hr']->fresh()->reset_requested_at);

        $r = $this->sebagai('admin')->post('/pengaturan/pengguna', ['name' => 'Baru', 'email' => 'baru@contoh.test', 'role' => 'operasional', 'klien' => [$this->c->id]])->assertSessionHasNoErrors();
        $sandi = session('sandi');
        $b = User::where('email', 'baru@contoh.test')->first();
        $this->assertSame([$this->c->id], $b->clientIds());
        $this->post('/keluar');
        $this->app['auth']->forgetGuards();
        $this->post('/masuk', ['email' => 'baru@contoh.test', 'password' => $sandi]);
        $this->get('/absensi')->assertRedirect('/sandi-baru');
        $this->post('/sandi-baru', ['password' => 'sandiku2026', 'password_confirmation' => 'sandiku2026'])->assertSessionHasNoErrors();
        $this->get('/absensi')->assertOk();

        $this->sebagai('admin')->post("/pengaturan/pengguna/{$b->id}/aktif");
        $this->actingAs($b->fresh())->get('/absensi')->assertRedirect('/masuk');
        $this->sebagai('admin')->post("/pengaturan/pengguna/{$this->u['admin']->id}/aktif")->assertSessionHas('gagal');
    }

    public function test_pengaturan_tersimpan(): void
    {
        $this->sebagai('admin')->post('/pengaturan/bpjs', ['jp_wage_cap' => '11.000.000', 'kes_wage_cap' => '12.000.000'])->assertSessionHasNoErrors();
        $this->assertSame('11000000', (string) Setting::get('jp_wage_cap'));
        $t = \App\Models\TerRate::where('category', 'A')->orderBy('min_income')->skip(1)->first();
        $this->post('/pengaturan/pajak', ['ter' => [$t->id => '0,3'], 'biaya_jabatan_rate' => '5', 'biaya_jabatan_max_monthly' => '500.000'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(0.3, (float) $t->fresh()->rate, 0.0001);
        $this->post('/perusahaan/kami', ['company_name' => 'PT Uji'])->assertSessionHasNoErrors();
        $this->assertSame('PT Uji', Setting::get('company_name'));
        $this->get('/pengaturan/catatan?dari=2026-12-01&sampai=2026-12-31')->assertSee('Mengubah batas upah BPJS');
    }

    /** @return list<string> nama file di dalam RAR (atau ZIP kalau WinRAR tidak ada) */
    private function isiArsip($r): array
    {
        $f = $r->baseResponse->getFile()->getPathname();
        if (str_ends_with($f, '.rar')) {
            $o = shell_exec('"'.\App\Support\Arsip::rar().'" lb "'.$f.'"');
            $n = array_filter(array_map('trim', explode("\n", (string) $o)));
        } else {
            $z = new \ZipArchive;
            $z->open($f);
            $n = array_map(fn ($i) => $z->getNameIndex($i), range(0, $z->numFiles - 1));
        }
        @unlink($f);
        sort($n);

        return array_values($n);
    }

    public function test_hari_kerja_diisi_sekali_untuk_semua_orang(): void
    {
        $this->sebagai('operasional')->post('/absensi', ['work_days' => ''] + $this->isian('2026-11'))->assertSessionHasErrors('work_days');
        $this->post('/absensi', $this->isian('2026-11', null, 31))->assertSessionHasErrors('work_days'); // November 30 hari
        Employee::find(3)->update(['pay_type' => 'harian', 'basic' => 175000, 'allow_meal' => 0]);
        $p = $this->buka('2026-11', null, 25);
        $hari = fn () => $p->items()->orderBy('employee_id')->pluck('paid_days')->all();
        $this->assertSame([25, 25, 25], $hari());

        // Diubah untuk semua, kecuali yang ditulis sendiri.
        $id = $p->items()->orderBy('employee_id')->pluck('id');
        $this->post("/absensi/{$p->id}/simpan", ['work_days' => 24, 'data' => json_encode([$id[0] => ['paid_days' => '20'], $id[1] => ['paid_days' => '24'], $id[2] => ['paid_days' => '24', 'alpa' => '2']])])->assertSessionHasNoErrors();
        $this->assertSame([20, 24, 24], $hari());
        $this->post("/absensi/{$p->id}/simpan", ['work_days' => 26, 'data' => json_encode([$id[0] => ['paid_days' => '20'], $id[1] => ['paid_days' => '24']])])->assertSessionHasNoErrors();
        $this->assertSame([20, 26, 26], $hari());
        $this->post("/absensi/{$p->id}/simpan", ['work_days' => 26, 'data' => json_encode([$id[1] => ['paid_days' => '27']])])->assertSessionHasErrors('data');
        $this->post("/absensi/{$p->id}/simpan", ['work_days' => 40, 'data' => '{}'])->assertSessionHasErrors('data');
        $this->assertSame(26, $p->fresh()->work_days);

        // HR mencatat keluar setelah absensi dibuka: ikut menyesuaikan.
        Employee::find(2)->update(['leave_date' => '2026-11-15']);
        $this->get("/absensi/{$p->id}")->assertOk();
        $this->assertSame([20, 13, 26], $hari());

        $this->post("/absensi/{$p->id}/kirim")->assertRedirect('/absensi');
        $this->sebagai('keuangan')->post("/gaji/{$p->id}/hitung");
        $i = $p->items()->orderBy('employee_id')->get();
        $this->assertSame([(int) round(4500000 / 26 * 20), 2250000], [$i[0]->wage, $i[1]->wage]);
        $this->assertSame([26 * 175000, 2 * 175000], [$i[2]->wage, $i[2]->absence_cut]); // harian: alpa tidak dibayar
    }

    public function test_absensi_lama_tanpa_hari_kerja_harus_diisi_sebelum_dikirim(): void
    {
        $p = $this->buka();
        $p->update(['work_days' => null]);
        $this->get("/absensi/{$p->id}")->assertOk();
        $this->post("/absensi/{$p->id}/kirim")->assertSessionHasErrors('data');
        $this->post("/absensi/{$p->id}/simpan", ['work_days' => 25, 'data' => '{}', 'lanjut' => 'kirim'])->assertSessionHas('popup', 'kirim');
        $this->post("/absensi/{$p->id}/kirim")->assertRedirect('/absensi');
        $this->assertSame([25, 25, 25], $p->items()->pluck('paid_days')->all());
    }

    public function test_perusahaan_tanpa_absensi_tampil_menunggu(): void
    {
        $this->sebagai('keuangan')->get('/gaji?dari=2026-11-01&sampai=2026-11-30')->assertSee('Uji')->assertSee('Menunggu absensi')->assertSee('Belum dibuka');
        $this->post('/gaji/mulai', $this->isian('2026-11'))->assertSessionHasErrors('client_id');
        $p = $this->buka();
        $this->sebagai('keuangan')->get('/gaji?dari=2026-11-01&sampai=2026-11-30')->assertSee('Menunggu absensi')->assertDontSee('Belum dibuka');
        $this->get("/gaji/{$p->id}/data")->assertStatus(409);
        $this->sebagai('operasional')->post("/absensi/{$p->id}/kirim");
        $this->sebagai('keuangan')->get('/gaji?dari=2026-11-01&sampai=2026-11-30')->assertSee('Siap dihitung')->assertDontSee('Menunggu absensi</');
        $this->post('/gaji/mulai', $this->isian('2026-11'))->assertRedirect("/gaji/{$p->id}/data");
    }

    public function test_pajak_dimatikan_untuk_satu_perusahaan(): void
    {
        $lain = $this->klien('Lain', 'LN');
        $this->orang(9, [], $lain);
        Employee::query()->update(['basic' => 12000000]);
        $u = "/perusahaan/{$this->c->id}/pajak";
        $this->sebagai('keuangan')->post($u, ['tax_active' => 0])->assertForbidden();
        $p = $this->hitung();
        $kena = $p->items()->orderBy('employee_id')->first();
        $this->assertGreaterThan(0, $kena->pph21);
        $this->assertArrayHasKey('PPh 21', \App\Support\Slip::gaji($kena->load('employee', 'location', 'jobType'), $p)['potong']);

        $this->sebagai('hr')->get($u)->assertSee('PPh 21 dipotong dari gaji')->assertSee('Orang 1');
        $this->get("$u?unduh=excel")->assertOk();
        $this->post($u, ['tax_active' => 0])->assertSessionHasNoErrors();
        $this->get($u)->assertSee('PPh 21 tidak dipotong')->assertSee('Gaji November 2026 sudah dihitung');
        $this->get('/karyawan/1/bank')->assertSee('Tidak dipotong');

        // Yang sudah dihitung baru berubah setelah Hitung ulang, dan berlaku untuk semua orang sekaligus.
        $this->sebagai('keuangan')->post("/gaji/rincian/{$kena->id}", ['loan' => 0]);
        $this->assertSame($kena->pph21, $kena->fresh()->pph21);
        $this->post("/gaji/{$p->id}/hitung");
        $this->assertSame(0, (int) $p->items()->sum('pph21'));
        $i = $kena->fresh()->load('employee', 'location', 'jobType');
        $this->assertSame($kena->net + $kena->pph21, $i->net);
        $this->assertArrayNotHasKey('PPh 21', \App\Support\Slip::gaji($i, $p->fresh())['potong']);
        $this->sebagai('hr')->get($u)->assertDontSee('sudah dihitung sebelum');
        $this->sebagai('keuangan')->get("/gaji/rincian/{$i->id}")->assertSee('sesuai pengaturan perusahaan');
        $this->get('/laporan/pph21?dari=2026-11-01&sampai=2026-11-30')->assertSee('Tidak dipotong');
        $this->assertSame(0, (int) $this->hitung('2026-12')->items()->sum('pph21')); // hitungan setahun juga

        // Perusahaan lain tetap dipotong.
        $q = $this->buka('2026-11', $lain);
        $this->post("/absensi/{$q->id}/kirim");
        $this->sebagai('keuangan')->post("/gaji/{$q->id}/hitung");
        $this->assertGreaterThan(0, (int) $q->items()->sum('pph21'));

        $this->post('/bayar/kompensasi', ['client_id' => $this->c->id, 'from_date' => '2026-12-01', 'to_date' => '2026-12-31', 'pay_date' => '2026-11-30']);
        $this->get('/bayar/'.Payout::first()->id)->assertOk()->assertDontSee('Tekan Hitung ulang di menu');
    }

    public function test_slip_pdf_per_orang(): void
    {
        $e = Employee::find(1);
        $e->update(['name' => 'Rény "Uji" (A/B)']);
        $p = $this->hitung();
        $this->post("/gaji/{$p->id}/lanjut");
        $this->post("/transfer/{$p->id}/dibayar", ['paid_date' => '2026-11-28', 'files' => [$this->pdf()]]);
        $i = $p->items()->where('employee_id', 1)->first();
        $r = $this->get("/slip/{$p->id}/pdf/{$i->id}")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-1.4', $r->getContent());
        $this->assertSame('Rény Uji (A B)-RSS-00001.pdf', \App\Support\Slip::namaFile($e->fresh()));
        $this->sebagai('operasional')->get("/slip/{$p->id}/semua")->assertForbidden();
    }

    public function test_status_keluar_tampil_di_daftar_sejak_tanggal_keluar(): void
    {
        $this->sebagai('hr');
        $e = Employee::find(1);
        $cari = fn (string $keadaan) => $this->get('/karyawan?cari='.$e->number.($keadaan ? "&keadaan=$keadaan" : ''));

        $e->update(['leave_date' => today()->addDay(), 'leave_reason' => 'Diberhentikan']);
        $cari('aktif')->assertSee('Akan keluar '.tgl(today()->addDay()));
        $cari('keluar')->assertSee('Tidak ada karyawan yang cocok');

        $this->post("/karyawan/{$e->id}/keluar", ['leave_date' => today()->toDateString(), 'alasan' => 'Diberhentikan'])->assertSessionHasNoErrors();
        $cari('')->assertSee('Keluar '.tgl(today()));
        $cari('keluar')->assertSee('Keluar '.tgl(today()));
        $cari('aktif')->assertSee('Tidak ada karyawan yang cocok');
        $this->assertTrue(Employee::workedBetween(today()->startOfMonth(), today()->endOfMonth())->whereKey($e->id)->exists());
    }

    public function test_https_hanya_dipercaya_dari_proxy_yang_terdaftar(): void
    {
        $tujuan = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.9'])->get('http://localhost/karyawan')->headers->get('Location');

        $this->assertSame('https://localhost/masuk', $tujuan('127.0.0.1'));
        $this->assertSame('http://localhost/masuk', $tujuan('10.0.0.5'));

        config(['trustedproxy.proxies' => '10.0.0.0/8, 192.168.1.1']);
        $this->assertSame('https://localhost/masuk', $tujuan('10.0.0.5'));
        $this->assertSame('http://localhost/masuk', $tujuan('198.51.100.7'));
    }

    public function test_cadangan_tanpa_mysqldump_berisi_semua_tabel(): void
    {
        $this->c->update(['address' => "Jalan O'Hara \\ 1\nLantai 2; \"A\""]);
        \App\Services\Cadangan::lewatPhp($file = tempnam(sys_get_temp_dir(), 'cadangan'));
        $sql = file_get_contents($file);
        unlink($file);
        foreach (\Illuminate\Support\Facades\DB::select('show tables') as $t) {
            $this->assertStringContainsString('CREATE TABLE `'.array_values((array) $t)[0].'`', $sql);
        }
        $this->assertStringContainsString("'Jalan O\\'Hara \\\\ 1\\nLantai 2; \\\"A\\\"'", $sql);
        $this->assertStringEndsWith("-- Selesai\n", $sql);
    }
}
