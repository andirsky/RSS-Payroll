@php $lbl = ($ops ? 'Bukti PDF' : 'Bukti dari operasional').' ('.$files->count().')'; $isiTab = $isi ? 'Isi absensi' : 'Absensi'; @endphp
<x-hal :judul="'Absensi '.$p->client->name" :sub="$ops ? 'Bukti atas absensi yang Anda isi, misalnya rekap bertanda tangan atau surat perintah lembur.' : 'Diunggah operasional. Keuangan hanya melihat.'" aktif="Absensi" :jejak="['Penggajian', 'Absensi' => route('absensi'), $p->client->name => route('absensi.buka', $p), 'Bukti PDF']">
<x-slot:aksi>@if ($isi)<button class="btn utama" data-buka="unggah" data-isi='{"employee_id":"","note":""}'>Unggah bukti PDF</button>@endif</x-slot:aksi>
<x-tab :isi="[$isiTab => route('absensi.buka', $p), $lbl => route('absensi.bukti', $p)]" :aktif="$lbl" />
<div class="dua" style="grid-template-columns:560px 1fr"><div class="kartu" style="align-self:start"><h3>{{ $ops ? 'Sudah Anda unggah' : 'Diunggah operasional' }}</h3>@include('absensi.berkas', ['url' => fn ($f) => route('absensi.bukti', [$p, 'file' => $f->id]), 'attr' => fn ($f) => ''])<p class="mute kecil">{{ $isi ? 'Ikut terkirim ke keuangan bersama absensi.' : 'Bukti tidak bisa diubah setelah absensi dikirim.' }}</p></div>
@if ($pilih)<iframe class="tampil" src="{{ route('bukti.lihat', $pilih) }}" title="{{ $pilih->name }}"></iframe>@else<div class="kartu kosong">Bukti yang diunggah tampil di sini.</div>@endif</div>
@if ($isi)@include('absensi.unggah')@endif
</x-hal>
