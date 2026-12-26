@php $gagal = collect($hasil)->whereNull('item')->count(); @endphp
<x-hal judul="Periksa isi file" :sub="$file.', '.count($hasil).' baris berisi catatan'" aktif="Absensi" :jejak="['Penggajian', 'Absensi' => route('absensi'), $p->client->name => route('absensi.buka', $p), 'Periksa']">
<x-slot:aksi><a class="btn" href="{{ route('absensi.buka', $p) }}">Batal</a><button class="btn utama" form="pakai">Pakai data ini</button></x-slot:aksi>
@if ($gagal)<div class="pesan warn">{{ $gagal }} nama tidak ditemukan. Pilih karyawan yang dimaksud, atau biarkan kosong untuk melewatinya.</div>@else<div class="pesan ok">Semua nama cocok.</div>@endif
<form method="post" id="pakai" action="{{ route('absensi.pakai', $p) }}">@csrf<div class="bungkus"><table class="t"><thead><tr><th>Nama di Excel</th><th>Karyawan</th><th>Catatan</th><th>Hasil</th></tr></thead><tbody>
@foreach ($hasil as $n => $h)<tr><td>{{ $h['nama'] }}</td><td>@if ($h['item'])<b>{{ $items->firstWhere('id', $h['item'])->employee->name }}</b>@else<x-isian label="" :name="'pilih['.$n.']'" :opsi="$items->pluck('employee.name', 'id')" pilih="Pilih karyawan" />@endif</td><td>{{ collect($h['isi'])->map(fn ($v, $k) => $label[$k].' '.$v)->join(', ') }}</td><td><x-lencana :j="$h['item'] ? 'ok' : 'bad'">{{ $h['item'] ? 'Cocok' : 'Nama tidak ditemukan' }}</x-lencana></td></tr>@endforeach</tbody></table></div></form>
</x-hal>
