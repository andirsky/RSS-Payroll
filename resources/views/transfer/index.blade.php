<x-hal judul="Transfer Bank" sub="Langkah 3. Gaji yang hitungannya sudah diperiksa langsung bisa ditransfer." aktif="Transfer Bank" :jejak="['Penggajian', 'Transfer Bank']">
@include('partials.saring')
<div class="bungkus"><table class="t"><thead><tr><th>Perusahaan</th><th>Gajian</th><th>Nomor penggajian</th><th class="r">Karyawan</th><th class="r">Total diterima</th><th>Keadaan</th><th>Bukti transfer</th><th></th></tr></thead><tbody>
@forelse ($rows as $p)<tr><td class="b">{{ $p->client->name }}</td><td>{{ tgl($p->pay_date) }}</td><td>{{ $p->number() }}</td><td class="r">{{ $p->items_count }}</td><td class="r b">{{ $p->calculated_at ? rp($p->items_sum_net) : '–' }}</td>
<td>@if ($p->isPaid())<x-lencana j="ok">Dibayar {{ tgl($p->paid_date) }}</x-lencana>@elseif ($p->status === 'siap')<x-lencana j="info">Siap ditransfer</x-lencana>@else<x-lencana>Hitungan belum selesai</x-lencana>@endif</td>
<td>@if ($p->isPaid() && $p->proofs_count)<a class="btn k" href="{{ route('transfer.bukti', $p) }}">Unduh bukti ({{ $p->proofs_count }})</a>@else–@endif</td>
<td class="a">@if (in_array($p->status, ['siap', 'dibayar']))<a class="btn k {{ $p->isPaid() ? '' : 'utama' }}" href="{{ route('transfer.buka', $p) }}">{{ $p->isPaid() ? 'Lihat' : 'Buka' }}</a>@else<span class="btn k mati">Belum bisa</span>@endif</td></tr>
@empty<tr><td class="kosong" colspan="8">Tidak ada penggajian pada rentang tanggal ini.</td></tr>@endforelse</tbody></table></div></x-hal>
