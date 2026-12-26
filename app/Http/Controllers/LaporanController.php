<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\JobType;
use App\Models\Payout;
use App\Models\Payroll;
use App\Support\Tabel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Ringkasan, tenaga kerja, biaya, pajak, dan cadangan. Semua tabel bisa diunduh. */
class LaporanController extends Controller
{
    public const TAB = ['ringkasan' => 'Ringkasan', 'jenis' => 'Jenis tenaga kerja', 'perusahaan' => 'Per perusahaan', 'bank' => 'Pengeluaran per bank', 'biaya' => 'Biaya perusahaan', 'pph21' => 'PPh 21', 'bpjs' => 'BPJS', 'cadangan' => 'Cadangan THR dan kompensasi'];

    private const DIHITUNG = ['dihitung', 'siap', 'dibayar'];

    private array $f;

    /** @var list<string> perusahaan yang gajinya belum dihitung, jadi memakai angka bulan lalu */
    private array $perkiraan = [];

    public function __invoke(Request $r, string $tab = 'ringkasan')
    {
        abort_unless(isset(self::TAB[$tab]), 404);
        $this->f = $this->saringan($r, $tab === 'cadangan' ? today()->startOfYear()->toDateString() : null);
        $periode = tgl($this->f['dari']).' sampai '.tgl($this->f['sampai']);

        $isi = match ($tab) {
            'ringkasan' => $this->ringkasan($r, $periode), 'jenis' => $this->jenis($r, $periode), 'perusahaan' => $this->perusahaan($r, $periode), 'bank' => $this->bank($periode),
            'biaya' => $this->biaya($periode), 'pph21' => $this->pph21($periode), 'bpjs' => $this->bpjs($periode), 'cadangan' => $this->cadangan($periode),
        };
        /** @var Tabel $t */
        $t = $isi['t'];
        if ($this->perkiraan) {
            $t->catatan = trim(implode(', ', $this->perkiraan).' memakai angka bulan sebelumnya karena gajinya belum dihitung. '.$t->catatan);
        }

        return $t->jawab($r) ?? view('laporan.'.($tab === 'ringkasan' ? 'ringkasan' : 'tabel'), $isi + ['tab' => $tab, 'f' => $this->f, 'periode' => $periode]);
    }

    private function klien($q)
    {
        return $q->when($this->f['perusahaan'], fn ($x, $n) => $x->whereRelation('client', 'name', 'like', "%$n%"));
    }

    private function dihitung(): Collection
    {
        return $this->klien(Payroll::whereIn('status', self::DIHITUNG)->whereBetween('pay_date', [$this->f['dari'].' 00:00:00', $this->f['sampai'].' 23:59:59']))->pluck('id');
    }

    /** Tenaga kerja dan gaji per perusahaan, lokasi, dan jenis. */
    private function tenaga(): Collection
    {
        $ids = $this->dihitung();
        foreach ($this->klien(Payroll::with('client')->whereIn('status', ['draf', 'terkirim'])->whereBetween('pay_date', [$this->f['dari'].' 00:00:00', $this->f['sampai'].' 23:59:59']))->get() as $p) {
            $lalu = $p->previous();
            if ($lalu && in_array($lalu->status, self::DIHITUNG, true) && ! $ids->contains($lalu->id)) {
                $ids->push($lalu->id);
                $this->perkiraan[] = $p->client->name;
            }
        }

        return DB::table('payroll_items as i')->join('payrolls as p', 'p.id', '=', 'i.payroll_id')->join('clients as c', 'c.id', '=', 'p.client_id')->join('locations as l', 'l.id', '=', 'i.location_id')->join('job_types as j', 'j.id', '=', 'i.job_type_id')
            ->whereIn('i.payroll_id', $ids)->groupBy('p.client_id', 'c.name', 'i.location_id', 'l.name', 'i.job_type_id', 'j.name')
            ->selectRaw('p.client_id, c.name as klien, i.location_id, l.name as lokasi, i.job_type_id, j.name as jenis, count(distinct i.employee_id) as orang, count(*) as slip, sum(i.net) as net, min(i.basic) as gp1, max(i.basic) as gp2')->get();
    }

    private function ringkasan(Request $r, string $periode): array
    {
        $d = $this->tenaga();
        $orang = (int) $d->sum('orang');
        $net = (int) $d->sum('net');
        $grup = fn ($k, $id) => $d->groupBy($k)->map(fn ($g) => (object) ['nama' => $g[0]->$k, 'id' => $g[0]->$id, 'orang' => (int) $g->sum('orang'), 'net' => (int) $g->sum('net')])->sortByDesc('orang')->values();
        $jenis = $grup('jenis', 'job_type_id');
        $klien = $grup('klien', 'client_id');

        $akhir = Carbon::parse($this->f['sampai'])->startOfMonth();
        $tren = $this->klien(Payroll::whereIn('status', self::DIHITUNG))->join('payroll_items as i', 'i.payroll_id', '=', 'payrolls.id')
            ->whereRaw('year * 12 + month between ? and ?', [$akhir->year * 12 + $akhir->month - 5, $akhir->year * 12 + $akhir->month])->groupBy('year', 'month')->orderBy('year')->orderBy('month')
            ->selectRaw('year, month, sum(i.net) as net, count(*) as orang')->toBase()->get();
        $lalu = null;
        if (count($tren) > 1 && substr($this->f['dari'], 0, 7) === substr($this->f['sampai'], 0, 7)) {
            $s = $akhir->copy()->subMonth();
            $lalu = $tren->first(fn ($x) => (int) $x->year === $s->year && (int) $x->month === $s->month);
        }
        $semua = $this->klien(Payroll::with('client')->whereBetween('pay_date', [$this->f['dari'].' 00:00:00', $this->f['sampai'].' 23:59:59']))->get();

        $t = new Tabel('Ringkasan', $periode, [['Bagian', 'teks'], ['Keterangan', 'tebal'], ['Jumlah orang', 'angka'], ['Porsi', 'persen'], ['Total gaji', 'rp'], ['Rata-rata per orang', 'rp']]);
        $slip = max(1, (int) $d->sum('slip'));
        $t->baris[] = ['Semua', 'Seluruh tenaga kerja', $orang, 100.0, $net, (int) round($net / $slip)];
        foreach (['Jenis' => $jenis, 'Perusahaan' => $klien] as $b => $rows) {
            foreach ($rows as $x) {
                $t->baris[] = [$b, $x->nama, $x->orang, round($x->orang / max(1, $orang) * 100, 1), $x->net, (int) round($x->net / max(1, $d->where($b === 'Jenis' ? 'jenis' : 'klien', $x->nama)->sum('slip')))];
            }
        }
        foreach ($tren as $x) {
            $t->baris[] = ['Bulan', Payroll::MONTHS[$x->month].' '.$x->year, (int) $x->orang, null, (int) $x->net, (int) round($x->net / $x->orang)];
        }

        return ['t' => $t, 'orang' => $orang, 'net' => $net, 'rata' => (int) round($net / $slip), 'jenis' => $jenis, 'klien' => $klien, 'tren' => $tren, 'lokasi' => $d->pluck('location_id')->unique()->count(),
            'naik' => $lalu && $lalu->net > 0 ? ($net - $lalu->net) / $lalu->net * 100 : null, 'dibayar' => $semua->where('status', 'dibayar'), 'semua' => $semua->count(), 'perkiraan' => $this->perkiraan];
    }

    private function jenis(Request $r, string $periode): array
    {
        $d = $this->tenaga();
        if ($id = $r->integer('id')) {
            $x = $d->where('job_type_id', $id);
            $t = new Tabel(JobType::findOrFail($id)->name, $x->sum('orang').' orang di '.$x->pluck('client_id')->unique()->count()." perusahaan, $periode", [['Perusahaan', 'tebal'], ['Jumlah', 'angka'], ['Tersebar di lokasi', 'teks'], ['Gaji pokok', 'teks'], ['Rata-rata diterima', 'rp'], ['Total gaji', 'rptebal']]);
            foreach ($x->groupBy('klien')->sortByDesc(fn ($g) => $g->sum('orang')) as $k => $g) {
                $t->baris[] = [$k, (int) $g->sum('orang'), $g->sortByDesc('orang')->map(fn ($l) => $l->lokasi.' ('.$l->orang.')')->join(', '), $this->rentang($g), (int) round($g->sum('net') / $g->sum('slip')), (int) $g->sum('net')];
            }
            $t->total = ['Total', (int) $x->sum('orang'), $x->pluck('location_id')->unique()->count().' lokasi', '', (int) round($x->sum('net') / max(1, $x->sum('slip'))), (int) $x->sum('net')];

            return ['t' => $t];
        }
        $semua = max(1, (int) $d->sum('orang'));
        $grup = $d->groupBy('job_type_id')->sortByDesc(fn ($g) => $g->sum('orang'));
        $maks = (int) $grup->map(fn ($g) => $g->sum('orang'))->max();
        $t = new Tabel('Jenis tenaga kerja', $periode, [['Jenis tenaga kerja', 'tebal'], ['Jumlah orang', 'batang'], ['Porsi', 'persen'], ['Perusahaan', 'angka'], ['Lokasi', 'angka'], ['Gaji pokok (Rp)', 'teks'], ['Rata-rata diterima', 'rp'], ['Total gaji', 'rptebal']]);
        foreach ($grup->values() as $n => $g) {
            $t->baris[] = [$g[0]->jenis, [(int) $g->sum('orang'), $maks], round($g->sum('orang') / $semua * 100, 1), $g->pluck('client_id')->unique()->count(), $g->pluck('location_id')->unique()->count(), $this->rentang($g), (int) round($g->sum('net') / $g->sum('slip')), (int) $g->sum('net')];
            $t->aksi[$n] = [$this->tombol($r, $g[0]->job_type_id)];
        }
        $t->total = ['Total', [(int) $d->sum('orang')], 100.0, $d->pluck('client_id')->unique()->count(), $d->pluck('location_id')->unique()->count(), '', (int) round($d->sum('net') / max(1, $d->sum('slip'))), (int) $d->sum('net')];

        return ['t' => $t, 'ket' => 'Berapa orang tiap jenis, berapa gajinya, dan tersebar di mana.'];
    }

    private function perusahaan(Request $r, string $periode): array
    {
        $d = $this->tenaga();
        if ($id = $r->integer('id')) {
            $c = Client::findOrFail($id);
            $x = $d->where('client_id', $id);
            $lok = $x->pluck('lokasi', 'location_id')->unique();
            $t = new Tabel($c->name, $x->sum('orang').' orang di '.$lok->count().' lokasi, kontrak sampai '.tgl($c->contract_end), [['Jenis tenaga kerja', 'tebal'], ...$lok->map(fn ($l) => [$l, 'angka'])->values()->all(), ['Jumlah', 'angka'], ['Gaji pokok', 'teks'], ['Rata-rata diterima', 'rp'], ['Total gaji', 'rptebal']]);
            foreach ($x->groupBy('jenis')->sortByDesc(fn ($g) => $g->sum('orang')) as $j => $g) {
                $t->baris[] = [$j, ...$lok->keys()->map(fn ($l) => (int) $g->where('location_id', $l)->sum('orang')), (int) $g->sum('orang'), $this->rentang($g), (int) round($g->sum('net') / $g->sum('slip')), (int) $g->sum('net')];
            }
            $t->total = ['Total', ...$lok->keys()->map(fn ($l) => (int) $x->where('location_id', $l)->sum('orang')), (int) $x->sum('orang'), '', (int) round($x->sum('net') / max(1, $x->sum('slip'))), (int) $x->sum('net')];

            return ['t' => $t];
        }
        $jen = $d->groupBy('jenis')->sortByDesc(fn ($g) => $g->sum('orang'))->keys();
        $t = new Tabel('Tenaga kerja per perusahaan', $periode, [['Perusahaan', 'tebal'], ...$jen->map(fn ($j) => [$j, 'angka'])->all(), ['Jumlah orang', 'angka'], ['Total gaji', 'rptebal']]);
        foreach ($d->groupBy('client_id')->sortByDesc(fn ($g) => $g->sum('orang'))->values() as $n => $g) {
            $t->baris[] = [$g[0]->klien, ...$jen->map(fn ($j) => (int) $g->where('jenis', $j)->sum('orang')), (int) $g->sum('orang'), (int) $g->sum('net')];
            $t->aksi[$n] = [$this->tombol($r, $g[0]->client_id)];
        }
        $t->total = ['Total', ...$jen->map(fn ($j) => (int) $d->where('jenis', $j)->sum('orang')), (int) $d->sum('orang'), (int) $d->sum('net')];

        return ['t' => $t, 'ket' => 'Berapa tenaga kerja tiap perusahaan, dan apa saja jenisnya.'];
    }

    private function tombol(Request $r, int $id): array
    {
        $u = $r->fullUrlWithQuery(['id' => $id, 'popup' => 1]);

        return ['Lihat', $u, '', 'data-muat="'.e($u).'"'];
    }

    private function rentang(Collection $g): string
    {
        [$a, $b] = [$g->min('gp1'), $g->max('gp2')];

        return $a === $b ? rp($a) : rp($a).' sampai '.rp($b);
    }

    private function bank(string $periode): array
    {
        $bank = ['Mandiri', 'BRI', 'BNI'];
        $t = new Tabel('Pengeluaran per bank', $periode, [['Perusahaan', 'tebal'], ['Pembayaran', 'teks'], ['Tanggal gajian', 'tgl'], ...array_map(fn ($b) => [$b, 'rp'], $bank), ['Total', 'rptebal']]);
        $rows = collect();
        foreach ([[Payroll::class, 'net'], [Payout::class, 'amount']] as [$m, $k]) {
            foreach ($this->klien($m::with('client')->where('status', 'dibayar')->whereBetween('pay_date', [$this->f['dari'].' 00:00:00', $this->f['sampai'].' 23:59:59']))->get() as $p) {
                $n = $p->items()->toBase()->selectRaw("bank, sum($k) as n")->groupBy('bank')->pluck('n', 'bank');
                $rows->push([$p->client->name, $p instanceof Payroll ? 'Gaji '.$p->label() : $p->label(), $p->pay_date, ...array_map(fn ($b) => (int) ($n[$b] ?? 0), $bank), (int) $n->sum()]);
            }
        }
        $t->baris = $rows->sortBy(fn ($x) => $x[2])->values()->all();
        $t->total = ['Total', '', '', ...array_map(fn ($i) => (int) $rows->sum($i), [3, 4, 5, 6])];
        $t->kosong = 'Belum ada gaji yang dibayar pada rentang tanggal ini.';

        return ['t' => $t, 'ket' => 'Uang yang sudah keluar, menurut tanggal gajian. Termasuk THR dan kompensasi.', 'cocok' => (int) $rows->sum(6)];
    }

    private function item()
    {
        return DB::table('payroll_items as i')->join('payrolls as p', 'p.id', '=', 'i.payroll_id')->join('clients as c', 'c.id', '=', 'p.client_id')->whereIn('i.payroll_id', $this->dihitung());
    }

    private function biaya(string $periode): array
    {
        $rows = $this->item()->join('locations as l', 'l.id', '=', 'i.location_id')->groupBy('c.name', 'l.name')->orderBy('c.name')->orderBy('l.name')
            ->selectRaw('c.name as klien, l.name as lokasi, count(distinct i.employee_id) as orang, sum(i.gross) as gross, sum(i.jht_com + i.jp_com + i.kes_com + i.jkk_com + i.jkm_com) as iuran, sum(i.reserve_thr + i.reserve_kompensasi) as cad')->get();
        $t = new Tabel('Biaya perusahaan', $periode, [['Perusahaan', 'tebal'], ['Lokasi', 'teks'], ['Karyawan', 'angka'], ['Gaji kotor', 'rp'], ['Iuran perusahaan', 'rp'], ['Cadangan', 'rp'], ['Total biaya', 'rptebal']]);
        foreach ($rows as $x) {
            $t->baris[] = [$x->klien, $x->lokasi, (int) $x->orang, (int) $x->gross, (int) $x->iuran, (int) $x->cad, (int) ($x->gross + $x->iuran + $x->cad)];
        }
        $t->total = ['Total', '', (int) $rows->sum('orang'), (int) $rows->sum('gross'), (int) $rows->sum('iuran'), (int) $rows->sum('cad'), (int) ($rows->sum('gross') + $rows->sum('iuran') + $rows->sum('cad'))];
        $t->catatan = 'Iuran perusahaan: JHT, Jaminan Pensiun, BPJS Kesehatan, JKK, dan JKM.';

        return ['t' => $t, 'ket' => 'Rincian biaya tiap perusahaan, bahan untuk tagihan.'];
    }

    private function pph21(string $periode): array
    {
        $rows = $this->item()->join('employees as e', 'e.id', '=', 'i.employee_id')->orderByDesc('i.pph21')->orderBy('e.name')->get(['e.name', 'e.nik', 'c.name as klien', 'p.year', 'p.month', 'i.ptkp', 'i.taxable', 'i.ter_rate', 'i.pph21', 'i.tax_active']);
        $t = new Tabel('PPh 21', $periode, [['Nama', 'tebal'], ['NIK', 'teks'], ['Perusahaan', 'teks'], ['Bulan', 'teks'], ['PTKP', 'teks'], ['Penghasilan bruto', 'rp'], ['Tarif TER', 'teks'], ['PPh 21', 'rptebal']]);
        $layar = ! request()->hasAny(['unduh', 'popup']);
        foreach ($layar ? $rows->take(100) : $rows as $x) {
            $t->baris[] = [$x->name, $layar ? samar($x->nik) : $x->nik, $x->klien, Payroll::MONTHS[$x->month].' '.$x->year, $x->ptkp, (int) $x->taxable, ! $x->tax_active ? 'Tidak dipotong' : ($x->ter_rate === null ? 'Setahun' : angka($x->ter_rate).'%'), (int) $x->pph21];
        }
        $t->total = ['Total '.$rows->count().' data', '', '', '', '', (int) $rows->sum('taxable'), '', (int) $rows->sum('pph21')];
        $t->catatan = $layar && $rows->count() > 100 ? 'Menampilkan 100 terbesar. Semua data ada di unduhan Excel.' : null;

        return ['t' => $t, 'ket' => 'Pajak karyawan per bulan, bahan untuk lapor pajak.'];
    }

    private function bpjs(string $periode): array
    {
        $s = $this->item()->selectRaw('count(distinct i.employee_id) as orang, sum(i.jht_emp) a1, sum(i.jht_com) b1, sum(i.jp_emp) a2, sum(i.jp_com) b2, 0 as a3, sum(i.jkk_com) b3, 0 as a4, sum(i.jkm_com) b4, sum(i.kes_emp) a5, sum(i.kes_com) b5')->first();
        $t = new Tabel('BPJS', $periode, [['Program', 'tebal'], ['Iuran karyawan', 'rp'], ['Iuran perusahaan', 'rp'], ['Total setor', 'rptebal']]);
        $a = $b = 0;
        foreach (['Jaminan Hari Tua', 'Jaminan Pensiun', 'Kecelakaan Kerja (JKK)', 'Kematian (JKM)', 'BPJS Kesehatan'] as $n => $l) {
            [$x, $y] = [(int) $s->{'a'.($n + 1)}, (int) $s->{'b'.($n + 1)}];
            $t->baris[] = [$l, $x, $y, $x + $y];
            $a += $x;
            $b += $y;
        }
        $t->total = ['Total '.rp($s->orang).' orang', $a, $b, $a + $b];

        return ['t' => $t, 'ket' => 'Iuran karyawan dan perusahaan yang harus disetor.'];
    }

    private function cadangan(string $periode): array
    {
        $rows = $this->item()->groupBy('p.year', 'p.month')->orderByDesc('p.year')->orderByDesc('p.month')->selectRaw('p.year, p.month, count(*) as orang, sum(i.reserve_thr) as thr, sum(i.reserve_kompensasi) as kom')->get();
        $t = new Tabel('Cadangan THR dan kompensasi', $periode, [['Bulan', 'tebal'], ['Karyawan', 'angka'], ['THR', 'rp'], ['Kompensasi', 'rp'], ['Jumlah', 'rptebal']]);
        foreach ($rows as $x) {
            $t->baris[] = [Payroll::MONTHS[$x->month].' '.$x->year, (int) $x->orang, (int) $x->thr, (int) $x->kom, (int) ($x->thr + $x->kom)];
        }
        $t->total = ['Total '.$rows->count().' bulan', '', (int) $rows->sum('thr'), (int) $rows->sum('kom'), (int) ($rows->sum('thr') + $rows->sum('kom'))];

        return ['t' => $t, 'ket' => 'Uang yang disisihkan tiap bulan, belum dibayar ke karyawan.'];
    }
}
