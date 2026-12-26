<x-hal judul="Absensi" :sub="$ops ? 'Buka absensi, isi yang tidak hadir penuh, unggah buktinya, lalu kirim ke keuangan.' : 'Langkah 1. Dibuka, diisi, dan dikirim oleh operasional. Gaji bisa dihitung setelah absensinya masuk.'" aktif="Absensi" :jejak="['Penggajian', 'Absensi']">
<x-slot:aksi>@if ($ops)<button class="btn utama" data-buka="baru">Buka absensi baru</button>@endif</x-slot:aksi>
@include('partials.saring', ['opsi' => ['keadaan' => ['Keadaan', ['draf' => 'Draf', 'terkirim' => 'Sudah dikirim']]]])
<div class="bungkus"><table class="t"><thead><tr><th>Perusahaan</th><th>Bulan</th><th>Tanggal gajian</th><th class="r">Karyawan</th><th class="r">Ada catatan</th><th>Bukti PDF</th><th>{{ $ops ? 'Terakhir disimpan' : 'Dikirim oleh' }}</th><th>Keadaan</th><th></th></tr></thead><tbody>
@forelse ($rows as $p)<tr><td class="b">{{ $p->client->name }}</td><td>{{ $p->label() }}</td><td>{{ tgl($p->pay_date) }}</td><td class="r">{{ $p->items_count }}</td><td class="r">{{ $p->catatan ?: '–' }}</td><td>{{ $p->evidences_count ? $p->evidences_count.' PDF' : 'Belum ada' }}</td>
<td>{{ $ops ? waktu($p->saved_at, 'Belum diisi') : ($p->sent_at && ! $p->isDraft() ? $p->sender?->name.', '.tgl($p->sent_at) : '–') }}</td><td>@if ($p->isDraft())<x-lencana :j="$p->return_reason ? 'bad' : 'warn'">{{ $p->return_reason ? 'Dikembalikan' : 'Draf' }}</x-lencana>@else<x-lencana j="ok">Sudah dikirim</x-lencana>@endif</td>
<td class="a"><a class="btn k {{ $ops && $p->isDraft() ? 'utama' : '' }}" href="{{ route('absensi.buka', $p) }}">{{ $ops && $p->isDraft() ? 'Lanjutkan' : 'Lihat' }}</a></td></tr>
@empty<tr><td class="kosong" colspan="9">Tidak ada absensi pada rentang tanggal ini.</td></tr>@endforelse</tbody></table></div>
@if ($ops)
<x-popup id="baru" judul="Buka absensi baru" sub="Hari kerja berlaku untuk semua karyawan perusahaan itu di bulan ini." :aksi="route('absensi.store')" simpan="Buka absensi" lebar="600">
@include('partials.bulan-tahun')
<x-isian label="Perusahaan" name="client_id" :opsi="$klien->mapWithKeys(fn ($c) => [$c->id => $c->name.' ('.$c->employees_count.' karyawan)'])" pilih="Pilih perusahaan" required />
<div class="kisi"><x-isian label="Hari kerja bulan ini" name="work_days" type="number" min="1" max="31" inputmode="numeric" required /><x-isian label="Tanggal gajian" name="pay_date" type="date" required /></div>
<p class="mute kecil" id="kalender"></p></x-popup>
<script>(()=>{const h={{ data_json($klien->pluck('payday', 'id')) }},f=document.querySelector('#baru form').elements,u=()=>{const y=+f.year.value,m=+f.month.value,a=new Date(y,m,0).getDate();let g=0;for(let d=1;d<=a;d++)if(!new Date(y,m-1,d).getDay())g++;f.pay_date.value=`${y}-${String(m).padStart(2,'0')}-${String(Math.min(h[f.client_id.value]||28,a)).padStart(2,'0')}`;f.work_days.max=a;document.getElementById('kalender').textContent=`${f.month.selectedOptions[0].text} ${y} ada ${a} hari, ${g} di antaranya hari Minggu. Kurangi juga hari libur lain yang berlaku di perusahaan ini.`},p=f.pay_date.value;f.month.onchange=f.year.onchange=f.client_id.onchange=u;u();if(p)f.pay_date.value=p;@if ($baru) addEventListener('load',()=>document.getElementById('baru').open||document.getElementById('baru').showModal()); @endif})()</script>
@endif
</x-hal>
