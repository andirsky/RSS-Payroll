@php
    $T = ['profil' => 'Profil', 'lokasi' => 'Lokasi kerja', 'jenis' => 'Jenis tenaga kerja', 'pajak' => 'Pajak', 'aturan' => 'Aturan hitung'];
    $pay = App\Models\Employee::PAY_LABELS;
    $pct = fn ($k) => angka($c->$k, 3).'%';
    $pot = fn ($k) => $c->$k ? 'Rp'.rp($c->$k) : 'Tidak dipotong';
    $lokasiPer = fn ($j) => $c->locations->filter(fn ($l) => $l->jobTypes->contains('id', $j))->pluck('name')->join(', ') ?: '–';
@endphp
<x-hal :judul="$c->name" :sub="'Kode '.$c->code.', '.$c->locations->count().' lokasi, '.$c->employees_count.' karyawan'" aktif="Data Perusahaan" :jejak="['Master Data', 'Data Perusahaan' => route('perusahaan'), $c->name]">
<x-slot:aksi>@if ($ubah)
    @if ($tab === 'profil')<form method="post" action="{{ route('perusahaan.aktif', $c) }}" data-tanya="{{ $c->is_active ? 'Nonaktifkan '.$c->name.'?' : 'Aktifkan lagi '.$c->name.'?' }}">@csrf<button class="btn {{ $c->is_active ? 'bahaya' : '' }}">{{ $c->is_active ? 'Nonaktifkan' : 'Aktifkan lagi' }}</button></form><button class="btn utama" data-buka="profil">Ubah profil</button>
    @elseif ($tab === 'lokasi')<button class="btn utama" data-buka="lokasi" data-isi='{{ data_json(['id' => '', 'name' => '', 'city' => $c->city, 'pic' => '', 'jenis' => []]) }}'>Tambah lokasi</button>
    @elseif ($tab === 'jenis')<button class="btn utama" data-buka="tarif" data-isi='{{ data_json(['job_type_id' => '', 'pay_type' => 'bulanan'] + array_fill_keys(array_keys($pay), 0)) }}'>Tambah jenis</button>
    @elseif ($tab === 'aturan')<button class="btn utama" data-buka="aturan">Ubah aturan</button>@endif
@endif @if ($tab === 'pajak')<a class="btn" href="?unduh=excel">Unduh Excel</a>@endif</x-slot:aksi>
<x-tab :isi="collect($T)->mapWithKeys(fn ($l, $k) => [$l => route('perusahaan.show', [$c, $k])])->all()" :aktif="$T[$tab]" />
@if ($tab === 'profil')
    <div class="dua">
        <div class="kartu"><h3>Data perusahaan</h3><dl class="dl">@foreach (['Nama' => $c->name, 'Kode' => $c->code, 'NPWP' => $c->npwp, 'Kota' => $c->city, 'Alamat' => $c->address, 'Penghubung' => $c->contact, 'Telepon' => $c->phone, 'Email' => $c->email] as $k => $v)<dt>{{ $k }}</dt><dd>{{ $v ?: '–' }}</dd>@endforeach</dl></div>
        <div class="kartu"><h3>Kontrak dan jadwal</h3><dl class="dl"><dt>Kontrak</dt><dd>{{ tgl($c->contract_start) }} sampai {{ tgl($c->contract_end) }}</dd><dt>Tanggal gajian</dt><dd>{{ $c->payday }} tiap bulan</dd><dt>Nomor penggajian</dt><dd>{{ $c->code }}/tahun-bulan/1</dd><dt>Keadaan</dt><dd><x-lencana :j="$c->is_active ? 'ok' : ''">{{ $c->is_active ? 'Aktif' : 'Tidak aktif' }}</x-lencana></dd></dl></div>
    </div>
    <h2>Penggajian terakhir</h2>
    <div class="bungkus"><table class="t"><thead><tr><th>Bulan</th><th>Tanggal gajian</th><th class="r">Karyawan</th><th class="r">Total diterima</th><th>Keadaan</th></tr></thead><tbody>
    @forelse ($terakhir as $p)<tr><td class="b">{{ $p->label() }}</td><td>{{ tgl($p->pay_date) }}</td><td class="r">{{ $p->items_count }}</td><td class="r b">{{ rp($p->items_sum_net, '–') }}</td><td><x-lencana :j="$p->isPaid() ? 'ok' : 'info'">{{ $p->isPaid() ? 'Selesai' : 'Sedang berjalan' }}</x-lencana></td></tr>
    @empty<tr><td class="kosong" colspan="5">Belum ada penggajian.</td></tr>@endforelse</tbody></table></div>
@elseif ($tab === 'lokasi')
    <div class="bungkus"><table class="t"><thead><tr><th>Nama lokasi</th><th>Kota</th><th>Penanggung jawab</th><th>Jenis tenaga kerja di lokasi ini</th><th class="r">Karyawan</th><th></th></tr></thead><tbody>
    @forelse ($c->locations as $l)<tr><td class="b">{{ $l->name }}</td><td>{{ $l->city ?: '–' }}</td><td>{{ $l->pic ?: '–' }}</td><td>{{ $l->jobTypes->pluck('name')->join(', ') }}</td><td class="r">{{ $l->employees_count }}</td><td class="a">@if ($ubah)<button class="btn k" data-buka="lokasi" data-isi='{{ data_json(['id' => $l->id, 'name' => $l->name, 'city' => $l->city, 'pic' => $l->pic, 'jenis' => $l->jobTypes->pluck('id')]) }}'>Ubah</button>@endif</td></tr>
    @empty<tr><td class="kosong" colspan="6">Belum ada lokasi. Tambahkan lokasi sebelum memasukkan karyawan.</td></tr>@endforelse</tbody></table></div>
    <p class="mute kecil" style="margin-top:12px">Saat karyawan dimasukkan ke suatu lokasi, pilihan jenis tenaga kerja mengikuti daftar di atas.</p>
@elseif ($tab === 'jenis')
    <div class="bungkus"><table class="t"><thead><tr><th>Jenis tenaga kerja</th><th>Lokasi</th><th>Dibayar</th><th class="r">Gaji pokok</th><th class="r">Jumlah tunjangan</th><th class="r">Orang</th><th></th></tr></thead><tbody>
    @forelse ($c->rates->sortBy('jobType.name') as $x)<tr><td class="b">{{ $x->jobType->name }}</td><td>{{ $lokasiPer($x->job_type_id) }}</td><td>{{ ucfirst($x->pay_type) }}</td><td class="r">@if ($x->basic){{ rp($x->basic) }}@else<x-lencana j="bad">Belum diisi</x-lencana>@endif</td><td class="r">{{ rp(collect($x->only(App\Models\Employee::PAY))->sum() - $x->basic, '–') }}</td><td class="r">{{ $perJenis[$x->job_type_id] ?? '–' }}</td><td class="a">@if ($ubah)<button class="btn k" data-buka="tarif" data-isi='{{ data_json($x->only(['job_type_id', 'pay_type', ...App\Models\Employee::PAY])) }}'>Ubah</button>@endif</td></tr>
    @empty<tr><td class="kosong" colspan="7">Belum ada tarif.</td></tr>@endforelse</tbody></table></div>
    <p class="mute kecil" style="margin-top:12px">Tarif ini terisi otomatis saat karyawan baru dimasukkan. Mengubah tarif tidak mengubah gaji yang sudah dibayar.</p>
@elseif ($tab === 'pajak')
    @php $on = $c->tax_active; @endphp
    <div class="kartu" style="margin-bottom:18px"><form method="post" action="{{ route('perusahaan.pajak', $c) }}" class="saklar">@csrf<input type="hidden" name="tax_active" value="{{ $on ? 0 : 1 }}"><button role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" aria-label="Potongan PPh 21 {{ $c->name }}" @disabled(! $ubah)><i></i></button><div><b>{{ $on ? 'PPh 21 dipotong dari gaji' : 'PPh 21 tidak dipotong' }}</b><span class="mute">{{ $on ? 'Berlaku untuk semua karyawan '.$c->name.' dan muncul di slip gajinya.' : 'Berlaku untuk semua karyawan '.$c->name.'. Slip gajinya tidak memuat PPh 21.' }}</span></div></form></div>
    @if ($lama->isNotEmpty())<div class="pesan warn">Gaji {{ $lama->map->label()->join(', ') }} sudah dihitung sebelum pengaturan ini diubah. Tekan Hitung ulang di menu Hitung Gaji supaya ikut berubah.</div>@endif
    <h2>Perkiraan hitungan sebulan</h2>
    <div class="saring"><label class="isian besar">Cari di daftar ini<input data-cari="#pajak tbody tr" placeholder="Ketik nama, lokasi, atau PTKP"></label></div>
    <div id="pajak"><x-tabel :t="$t" rapat /></div>
    <p class="mute kecil" style="margin-top:12px">Belum termasuk lembur, THR, dan kompensasi. Desember atau bulan keluar dihitung ulang untuk setahun. Status PTKP dan NPWP diisi di data karyawan.</p>
@else
    <div class="dua">
    @foreach ([
        'Potongan absensi per hari' => ['Izin' => $pot('cut_izin'), 'Sakit tanpa surat' => $pot('cut_sakit'), 'Sakit dengan surat' => $pot('cut_sakit_surat'), 'Alpa' => $pot('cut_alpa'), 'Cuti' => $pot('cut_cuti')],
        'Lembur dan hari kerja' => ['Cara mengisi lembur' => 'Jam atau nominal', 'Pembagi upah per jam' => $c->overtime_divisor, 'Masuk atau keluar tengah bulan' => 'Sebanding dengan hari kerja bulan itu', 'PPh 21' => $c->tax_active ? 'Dipotong dari gaji' : 'Tidak dipotong'],
        'BPJS' => ['JHT' => 'Karyawan '.$pct('jht_emp').', perusahaan '.$pct('jht_com'), 'Jaminan Pensiun' => 'Karyawan '.$pct('jp_emp').', perusahaan '.$pct('jp_com'), 'JKK dan JKM' => 'Perusahaan '.$pct('jkk_com').' dan '.$pct('jkm_com'), 'BPJS Kesehatan' => 'Karyawan '.$pct('kes_emp').', perusahaan '.$pct('kes_com'), 'Dasar iuran' => 'Gaji pokok'],
        'Cadangan bulanan per orang' => ['THR' => 'Rp'.rp($c->reserve_thr), 'Kompensasi' => 'Rp'.rp($c->reserve_kompensasi), 'Ikut ditransfer' => 'Tidak', 'Tampil di slip' => 'Tidak'],
    ] as $j => $d)<div class="kartu"><h3>{{ $j }}</h3><dl class="dl">@foreach ($d as $k => $v)<dt>{{ $k }}</dt><dd>{{ $v }}</dd>@endforeach</dl></div>@endforeach
    </div>
@endif
@if ($ubah)
    <x-popup id="profil" judul="Ubah profil" :sub="$c->name" :aksi="route('perusahaan.update', $c)" lebar="920">@include('perusahaan.profil-isian')</x-popup>
    <x-popup id="lokasi" judul="Lokasi kerja" :sub="$c->name" :aksi="route('perusahaan.lokasi', $c)" simpan="Simpan lokasi" samping>
        <input type="hidden" name="id" value="{{ old('id') }}"><x-isian label="Nama lokasi" name="name" required /><div class="grid"><x-isian label="Kota" name="city" /><x-isian label="Penanggung jawab" name="pic" /></div>
        <b class="kecil">Jenis tenaga kerja di lokasi ini</b>
        <div class="centang">@foreach ($jenis as $j)<label><input type="checkbox" name="jenis[]" value="{{ $j->id }}" @checked(in_array($j->id, (array) old('jenis')))>{{ $j->name }}</label>@endforeach</div>
        @error('jenis')<p class="merah kecil">{{ $message }}</p>@enderror
        <p class="mute kecil">Yang dicentang muncul sebagai pilihan saat memasukkan karyawan di lokasi ini.</p>
    </x-popup>
    <x-popup id="tarif" judul="Jenis tenaga kerja dan tarif" :sub="$c->name" :aksi="route('perusahaan.tarif', $c)" samping>
        <div class="grid"><x-isian label="Jenis tenaga kerja" name="job_type_id" :opsi="$jenis->pluck('name', 'id')" pilih="Pilih" required /><x-isian label="Dibayar" name="pay_type" :opsi="['bulanan' => 'Bulanan', 'harian' => 'Harian']" help="Harian: nilai di bawah adalah upah sehari" />
        @foreach ($pay as $k => $l)<x-isian :label="$l.' (Rp)'" :name="$k" rp value="0" />@endforeach
        <x-isian label="Berlaku mulai" name="effective_date" type="date" :value="today()->startOfMonth()" kelas="lp" help="Bulan sebelumnya tetap memakai tarif lama." /></div>
        <div class="centang" style="--k:1"><label><input type="checkbox" name="terapkan" value="1">Terapkan juga ke semua karyawan jenis ini</label></div>
    </x-popup>
    <x-popup id="aturan" judul="Ubah aturan hitung" :sub="$c->name" :aksi="route('perusahaan.aturan', $c)" simpan="Simpan aturan" samping>
        <h3>Potongan absensi per hari (Rp)</h3><div class="grid" style="--k:3">@foreach (['cut_izin' => 'Izin', 'cut_sakit' => 'Sakit tanpa surat', 'cut_sakit_surat' => 'Sakit + surat', 'cut_alpa' => 'Alpa', 'cut_cuti' => 'Cuti'] as $k => $l)<x-isian :label="$l" :name="$k" :value="$c->$k" rp />@endforeach</div>
        <h3>Iuran karyawan (%)</h3><div class="grid" style="--k:3">@foreach (['jht_emp' => 'JHT', 'jp_emp' => 'Pensiun', 'kes_emp' => 'Kesehatan'] as $k => $l)<x-isian :label="$l" :name="$k" :value="angka($c->$k, 3)" />@endforeach</div>
        <h3>Iuran perusahaan (%)</h3><div class="grid" style="--k:3">@foreach (['jht_com' => 'JHT', 'jp_com' => 'Pensiun', 'kes_com' => 'Kesehatan', 'jkk_com' => 'JKK', 'jkm_com' => 'JKM'] as $k => $l)<x-isian :label="$l" :name="$k" :value="angka($c->$k, 3)" />@endforeach</div>
        <h3>Cadangan per orang dan lembur</h3><div class="grid" style="--k:3"><x-isian label="THR (Rp)" name="reserve_thr" :value="$c->reserve_thr" rp /><x-isian label="Kompensasi (Rp)" name="reserve_kompensasi" :value="$c->reserve_kompensasi" rp /><x-isian label="Pembagi jam" name="overtime_divisor" type="number" :value="$c->overtime_divisor" /></div>
    </x-popup>
@endif
</x-hal>
