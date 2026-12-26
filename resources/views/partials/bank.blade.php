{{-- Tabel file transfer per bank. $bank, $n, $url(jenis, bank), $dibayar --}}
<div class="bungkus"><table class="t"><thead><tr><th>Bank</th><th class="r">Rekening</th><th class="r">Jumlah (Rp)</th><th>Dari rekening</th><th>Keadaan</th><th></th></tr></thead><tbody>
@foreach ($bank as $b)<tr><td class="b">{{ $b->bank }}</td><td class="r">{{ $b->n }}</td><td class="r b">{{ rp($b->jumlah) }}</td><td>{{ $b->asal ? samar($b->asal) : 'Belum diisi di Perusahaan kami' }}</td><td><x-lencana :j="$dibayar ? 'ok' : 'info'">{{ $dibayar ? 'Sudah dibayar' : 'File siap' }}</x-lencana></td>
<td class="a">@if ($u = $url('isi', $b->bank))<button class="btn k" data-muat="{{ $u }}?popup=1">Lihat isi</button>@endif<a class="btn k" href="{{ $url('file', $b->bank) }}">Unduh file</a></td></tr>@endforeach</tbody>
<tfoot><tr><td>Total</td><td class="r">{{ $bank->sum('n') }}</td><td class="r">{{ rp($bank->sum('jumlah')) }}</td><td colspan="3">Sama dengan hitungan</td></tr></tfoot></table></div>
