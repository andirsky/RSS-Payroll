<x-hal :judul="$salam" :sub="$hari" aktif="Beranda" :jejak="['Beranda']">
<div class="dua" style="grid-template-columns:1.8fr 1fr">
    <div class="kartu"><h3>Absensi {{ App\Models\Payroll::MONTHS[now()->month] }}</h3>
        <p>@if ($belum->isNotEmpty())<x-lencana j="warn">{{ $belum->count() }} perusahaan belum dibuka</x-lencana> <span class="mute">{{ Str::limit($belum->pluck('name')->join(', '), 90) }}</span>@else<x-lencana j="ok">Semua perusahaan sudah dibuka</x-lencana>@endif</p>
        <p>Pilih bulan, isi tanggal gajian, lalu pilih perusahaan.</p>
        <a class="btn utama" href="{{ route('absensi', ['baru' => 1]) }}">Buka absensi baru</a> <a class="btn" href="{{ route('absensi') }}">Lihat semua absensi</a></div>
    <div class="kartu"><h3>Ada perubahan karyawan?</h3><p class="mute">Ajukan orang baru, keluar, atau pindah lokasi. HR melengkapi datanya.</p><a class="btn" href="{{ route('usulan.create') }}">Ajukan perubahan</a></div>
</div>
<h2>Draf absensi</h2>
<div class="bungkus"><table class="t"><thead><tr><th>Perusahaan</th><th>Bulan</th><th>Tanggal gajian</th><th>Terakhir disimpan</th><th>Keadaan</th><th></th></tr></thead><tbody>
@forelse ($draf as $p)<tr><td class="b">{{ $p->client->name }}</td><td>{{ $p->label() }}</td><td>{{ tgl($p->pay_date) }}</td><td>{{ waktu($p->saved_at, 'Belum diisi') }}</td><td>@if ($p->return_reason)<x-lencana j="bad">Dikembalikan keuangan</x-lencana>@else<x-lencana j="warn">Draf, belum dikirim</x-lencana>@endif</td><td class="a"><a class="btn k utama" href="{{ route('absensi.buka', $p) }}">Lanjutkan</a></td></tr>
@if ($p->return_reason)<tr><td colspan="6" class="mute" style="border-top:0;padding-top:0">Yang perlu diperbaiki: {{ $p->return_reason }}</td></tr>@endif
@empty<tr><td class="kosong" colspan="6">Tidak ada draf.</td></tr>@endforelse</tbody></table></div>
<h2>Pengajuan saya</h2>
<div class="bungkus"><table class="t"><thead><tr><th>Nama</th><th>Perubahan</th><th>Perusahaan</th><th>Tanggal</th><th>Keadaan</th></tr></thead><tbody>
@forelse ($usulan as $p)<tr><td class="b">{{ $p->name }}</td><td>{{ $p::TYPES[$p->type] }}</td><td>{{ $p->client->name }}</td><td>{{ tgl($p->effective_date) }}</td><td>@if ($p->status === 'menunggu')<x-lencana j="warn">Menunggu HR</x-lencana>@elseif ($p->status === 'selesai')<x-lencana j="ok">Selesai</x-lencana>@else<x-lencana j="bad">Dikembalikan</x-lencana> <span class="mute">{{ $p->return_reason }}</span>@endif</td></tr>
@empty<tr><td class="kosong" colspan="5">Belum ada pengajuan.</td></tr>@endforelse</tbody></table></div>
</x-hal>
