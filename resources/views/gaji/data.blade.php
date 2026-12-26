<x-hal :judul="$p->client->name" :sub="'Gaji '.$p->label().', dibayar '.tglp($p->pay_date)" aktif="Hitung Gaji" :jejak="['Penggajian', 'Hitung Gaji' => route('gaji'), $p->client->name]">
<x-slot:aksi>@if ($p->isPaid())<a class="btn utama" href="{{ route('gaji.hitungan', $p) }}">Lihat hitungan</a>@else<form method="post" action="{{ route('gaji.hitung', $p) }}">@csrf<button class="btn utama">Hitung sekarang</button></form>@endif</x-slot:aksi>
<x-langkah :p="$p" :k="2" />
<h2 style="margin:0">Data yang dipakai untuk menghitung</h2><p class="mute">Tekan Lihat untuk membuka datanya. Semua bisa diunduh.</p>
<div class="bungkus"><table class="t"><thead><tr><th>Data</th><th>Isi</th><th>Keadaan</th><th></th></tr></thead><tbody>
@foreach ($bahan as $k => [$n, $isi, $l])@php $u = $k === 'bukti' ? route('absensi.bukti', $p) : route('gaji.lihat', [$p, $k]); @endphp<tr><td class="b">{{ $n }}</td><td>{{ $isi }}</td><td><x-lencana :j="$l[1] ?? ''">{{ $l[0] }}</x-lencana></td><td class="a">
<button class="btn k" data-muat="{{ $u }}?popup=1">Lihat</button>@if ($k !== 'bukti')<a class="btn k" href="{{ $u }}?unduh=excel">Unduh Excel</a>@endif</td></tr>@endforeach</tbody></table></div>
<p class="mute" style="margin-top:16px">Dihitung otomatis: gaji menurut hari kerja, potongan absensi, lembur, iuran BPJS, PPh 21, dan cadangan THR serta kompensasi.</p>
</x-hal>
