<x-hal judul="Data Perusahaan" :sub="$t->sub.' klien'" aktif="Data Perusahaan" :jejak="['Master Data', 'Data Perusahaan']">
<x-slot:aksi><a class="btn" href="{{ request()->fullUrlWithQuery(['unduh' => 'excel']) }}">Unduh Excel</a>@if ($ubah)<button class="btn utama" data-buka="baru">Tambah perusahaan</button>@endif</x-slot:aksi>
<x-tab :isi="['Perusahaan klien' => route('perusahaan'), 'Jenis tenaga kerja' => route('jenis'), 'Perusahaan kami' => route('kami')]" aktif="Perusahaan klien" />
<form class="saring"><x-isian label="Cari perusahaan" name="cari" :value="$q" placeholder="Ketik nama atau kode" kelas="besar" /><x-isian label="Keadaan" name="keadaan" :opsi="['1' => 'Aktif', '0' => 'Tidak aktif', '' => 'Semua']" :value="$aktif" /><button class="btn">Cari</button></form>
<x-tabel :t="$t" />
@if ($ubah)
<x-popup id="baru" judul="Tambah perusahaan" sub="Setelah disimpan, lanjutkan dengan lokasi kerja." :aksi="route('perusahaan.store')" simpan="Simpan perusahaan" lebar="920">
    @include('perusahaan.profil-isian', ['c' => null])
    <b class="kecil">Jenis tenaga kerja yang dipakai</b>
    <div class="centang" style="--k:4">@foreach ($jenis as $j)<label><input type="checkbox" name="jenis[]" value="{{ $j->id }}">{{ $j->name }}</label>@endforeach</div>
</x-popup>
@endif
</x-hal>
