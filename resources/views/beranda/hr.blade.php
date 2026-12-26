<x-hal :judul="$salam" :sub="$hari" aktif="Beranda" :jejak="['Beranda']">
<h2 style="margin-top:0">Usulan dari operasional</h2>
<div class="bungkus"><table class="t"><thead><tr><th>Nama</th><th>Perubahan</th><th>Perusahaan dan lokasi</th><th>Tanggal</th><th></th></tr></thead><tbody>
@forelse ($usulan as $p)<tr><td class="b">{{ $p->name }}</td><td>{{ $p::TYPES[$p->type] }}</td><td>{{ $p->client->name }}{{ $p->location ? ', '.$p->location->name : '' }}</td><td>{{ tgl($p->effective_date) }}</td><td class="a"><a class="btn k utama" href="{{ route('usulan.daftar', ['buka' => $p->id]) }}">Periksa</a></td></tr>
@empty<tr><td class="kosong" colspan="5">Tidak ada usulan yang menunggu.</td></tr>@endforelse</tbody></table></div>
<h2>Data karyawan belum lengkap @if ($jumlahKurang)<x-lencana j="bad">{{ $jumlahKurang }} orang</x-lencana>@endif</h2>
<div class="bungkus"><table class="t"><thead><tr><th>Nama</th><th>Perusahaan dan lokasi</th><th>Yang kurang</th><th></th></tr></thead><tbody>
@forelse ($kurang as $e)<tr><td class="b">{{ $e->name }}</td><td>{{ $e->client->name }}, {{ $e->location->name }}</td><td><x-lencana j="bad">{{ implode(', ', $e->missing()) }}</x-lencana></td><td class="a"><a class="btn k" href="{{ route('karyawan.show', $e) }}">Lengkapi</a></td></tr>
@empty<tr><td class="kosong" colspan="4">Semua data sudah lengkap.</td></tr>@endforelse</tbody></table></div>
<h2>Kontrak perusahaan segera berakhir</h2>
<div class="bungkus"><table class="t"><thead><tr><th>Perusahaan</th><th>Berakhir</th><th class="r">Karyawan</th><th></th></tr></thead><tbody>
@forelse ($kontrak as $c)<tr><td class="b">{{ $c->name }}</td><td>{{ tgl($c->contract_end) }}</td><td class="r">{{ $c->employees_count }}</td><td class="a"><a class="btn k" href="{{ route('perusahaan.show', $c) }}">Buka</a></td></tr>
@empty<tr><td class="kosong" colspan="4">Tidak ada kontrak yang berakhir dalam 60 hari.</td></tr>@endforelse</tbody></table></div>
</x-hal>
