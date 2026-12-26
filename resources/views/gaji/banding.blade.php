@php $s = $t->total[3]; @endphp
<x-hal :judul="$p->client->name" :sub="$t->sub" aktif="Hitung Gaji" :jejak="['Penggajian', 'Hitung Gaji' => route('gaji'), $p->client->name]"><x-slot:aksi><a class="btn" href="?unduh=excel">Unduh Excel</a></x-slot:aksi>
<x-langkah :p="$p" :k="2" /><x-tab :isi="['Hitungan' => route('gaji.hitungan', $p), 'Dibanding bulan lalu' => route('gaji.banding', $p)]" aktif="Dibanding bulan lalu" />
<div class="empat"><div class="kartu"><span>Selisih total</span><b>{{ $s > 0 ? '+' : '' }}{{ rp($s) }}</b><span>Dari Rp{{ rp($t->total[1]) }} menjadi Rp{{ rp($t->total[2]) }}</span></div><div class="kartu"><span>Karyawan baru</span><b>{{ $baru }}</b><span>Belum ada bulan lalu</span></div><div class="kartu"><span>Tidak ada lagi</span><b>{{ $keluar }}</b><span>Keluar atau pindah</span></div><div class="kartu"><span>Gaji pokok berubah</span><b>{{ $naik }}</b><span>Orang</span></div></div>
<x-tabel :t="$t" rapat /><p class="mute kecil mt-2.5">{{ $t->catatan }}</p></x-hal>
