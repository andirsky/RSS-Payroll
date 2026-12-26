@php
    $bayar = $papan->where('status', 'dibayar'); $anda = $papan->whereIn('status', ['terkirim', 'dihitung', 'siap']); $draf = $papan->where('status', 'draf');
    $keadaan = fn ($p) => match ($p->status) {
        'draf' => ['Menunggu absensi', 'warn'], 'terkirim' => ['Siap dihitung', 'info'], 'siap' => ['Siap ditransfer', 'info'], 'dibayar' => ['Selesai dibayar', 'ok'],
        'dihitung' => $p->perlu ? [$p->perlu.' hal perlu diperiksa', 'info'] : ['Sudah diperiksa', 'ok'],
    };
    $ke = ['draf' => 'absensi.buka', 'terkirim' => 'gaji.data', 'dihitung' => 'gaji.hitungan', 'siap' => 'transfer.buka', 'dibayar' => 'slip.buka'];
@endphp
<x-hal :judul="$salam" :sub="$hari" aktif="Beranda" :jejak="['Beranda']">
<div class="empat">
    <div class="kartu"><x-ikon nama="Transfer Bank" /><span>Total gaji bulan ini</span><b>Rp{{ rp($papan->sum('items_sum_net')) }}</b><span>{{ rp($papan->sum('items_count')) }} karyawan di {{ $papan->count() }} perusahaan</span></div>
    <div class="kartu"><x-ikon nama="Hitung Gaji" /><span>Menunggu Anda</span><b>{{ $anda->count() }} perusahaan</b><span>Hitungan dan transfer</span></div>
    <div class="kartu"><x-ikon nama="Absensi" /><span>Menunggu absensi</span><b>{{ $draf->count() + $belumBuka->count() }} perusahaan</b><span>{{ Str::limit($draf->pluck('client.name')->concat($belumBuka->pluck('name'))->join(', '), 34) ?: 'Semua sudah masuk' }}</span></div>
    <div class="kartu"><x-ikon nama="Slip Gaji" /><span>Sudah dibayar</span><b>{{ $bayar->count() }} dari {{ $papan->count() + $belumBuka->count() }}</b><span>{{ Str::limit($bayar->pluck('client.name')->join(', '), 34) ?: 'Belum ada' }}</span></div>
</div>
<h2>Penggajian {{ App\Models\Payroll::MONTHS[now()->month] }} {{ now()->year }}</h2>
<div class="bungkus"><table class="t"><thead><tr><th>Perusahaan</th><th>Gajian</th><th>Langkah</th><th>Keadaan</th><th class="r">Karyawan</th><th class="r">Total diterima</th><th></th></tr></thead><tbody>
@foreach ($papan as $p)
    <tr><td class="b">{{ $p->client->name }}</td><td>{{ tgl($p->pay_date) }}</td>
    <td><div class="ruas">@for ($i = 1; $i <= 4; $i++)<i @class(['s' => $i < $p->step() || $p->isPaid(), 'k' => $i === $p->step() && ! $p->isPaid()])></i>@endfor</div><small class="mute">{{ $p->isPaid() ? 'Selesai' : ['', 'Absensi', 'Hitung gaji', 'Transfer bank', 'Slip gaji'][$p->step()] }}</small></td>
    <td><x-lencana :j="$keadaan($p)[1]">{{ $keadaan($p)[0] }}</x-lencana></td><td class="r">{{ $p->items_count }}</td><td class="r b">{{ rp($p->items_sum_net, '–') }}</td>
    <td class="a"><a class="btn k" href="{{ route($ke[$p->status], $p) }}">{{ in_array($p->status, ['draf', 'dibayar']) ? 'Lihat' : 'Lanjutkan' }}</a></td></tr>
@endforeach
@foreach ($belumBuka as $c)<tr><td class="b">{{ $c->name }}</td><td>–</td><td><div class="ruas"><i></i><i></i><i></i><i></i></div></td><td><x-lencana>Absensi belum dibuka operasional</x-lencana></td><td class="r">–</td><td class="r">–</td><td></td></tr>@endforeach
</tbody></table></div>
<h2>Perlu perhatian</h2>
<div class="bungkus"><table class="t"><tbody>
@foreach ($habis as $h)<tr><td>Kontrak karyawan {{ $h->client->name }} berakhir dalam 30 hari, siapkan kompensasinya</td><td><x-lencana j="warn">{{ $h->n }} orang</x-lencana></td><td class="a"><a class="btn k" href="{{ route('kompensasi') }}">Buka</a></td></tr>@endforeach
@if ($jumlahKurang)<tr><td>Karyawan dengan NIK, rekening, atau BPJS belum lengkap</td><td><x-lencana j="bad">{{ $jumlahKurang }} orang</x-lencana></td><td class="a"><a class="btn k" href="{{ route('karyawan', ['data' => 'kurang', 'keadaan' => 'aktif']) }}">Lihat</a></td></tr>@endif
@foreach ($sandi as $s)<tr><td>{{ $s->name }} meminta sandi baru</td><td><x-lencana j="warn">Lupa sandi</x-lencana></td><td class="a"><a class="btn k" href="{{ route('pengguna') }}">Buka</a></td></tr>@endforeach
@if ($habis->isEmpty() && ! $jumlahKurang && $sandi->isEmpty())<tr><td class="kosong">Tidak ada yang perlu diperhatikan.</td></tr>@endif
</tbody></table></div>
</x-hal>
