<x-hal judul="Tambah karyawan" :sub="'Nomor karyawan dibuat otomatis: '.$nomor" aktif="Data Karyawan" :jejak="['Master Data', 'Data Karyawan' => route('karyawan'), 'Tambah']">
<x-slot:aksi><a class="btn" href="{{ route('karyawan') }}">Batal</a><button class="btn utama" form="tambah">Simpan karyawan</button></x-slot:aksi>
@if ($usulan)<div class="pesan">Usulan dari {{ $usulan->user->name }}: {{ $usulan->name }}, mulai {{ tgl($usulan->effective_date) }}. {{ $usulan->note }}</div>@endif
@if ($errors->any())<div class="pesan bad">Ada isian yang perlu diperbaiki: {{ $errors->first() }}</div>@endif
@php $e = $usulan ? new App\Models\Employee(['name' => $usulan->name, 'phone' => $usulan->phone]) : null; @endphp
<form method="post" action="{{ route('karyawan.store') }}" id="tambah" enctype="multipart/form-data" data-penempatan>@csrf<input type="hidden" name="usulan" value="{{ old('usulan', $usulan?->id) }}">
<div class="dua" style="margin-bottom:24px">
<div class="kartu"><h3>Data diri</h3><div class="grid">@include('karyawan.diri-isian')<x-isian label="Berkas KTP, KK, dan lainnya dalam satu PDF (wajib)" name="berkas" type="file" accept="application/pdf,.pdf" kelas="lp" help="Gabungkan semua berkas menjadi satu file PDF, paling besar 10 MB" required /></div></div>
<div class="kartu"><h3>Pekerjaan dan gaji</h3><div class="grid">
    <x-isian label="Perusahaan" name="client_id" :opsi="collect($tempat)->map(fn ($c) => $c['nama'])" pilih="Pilih" :value="$usulan?->client_id" required /><x-isian label="Lokasi kerja" name="location_id" :opsi="[]" pilih="Pilih perusahaan dulu" :data-awal="old('location_id', $usulan?->location_id)" required />
    <x-isian label="Jenis tenaga kerja" name="job_type_id" :opsi="[]" pilih="Pilih lokasi dulu" :data-awal="old('job_type_id', $usulan?->job_type_id)" kelas="lp" help="Pilihan mengikuti jenis yang terdaftar di lokasi. Gaji terisi otomatis." required />
    <x-isian label="Tanggal masuk" name="join_date" type="date" :value="$usulan?->effective_date" required /><x-isian label="Dibayar" name="pay_type" :opsi="['bulanan' => 'Bulanan', 'harian' => 'Harian']" />
    <x-isian label="Kontrak mulai" name="contract_start" type="date" :value="$usulan?->effective_date" /><x-isian label="Kontrak berakhir" name="contract_end" type="date" />
    @foreach (App\Models\Employee::PAY_LABELS as $k => $l)<x-isian :label="$l.' (Rp)'" :name="$k" rp value="0" />@endforeach</div></div></div>
<div class="kartu"><h3>Rekening, pajak, dan BPJS</h3><div class="grid" style="--k:4">@include('karyawan.bank-isian')</div></div>
</form><script type="application/json" id="data-penempatan">{{ data_json($tempat) }}</script>
@if ($usulan && ! old('job_type_id'))<script>addEventListener('load',()=>document.querySelector('#tambah [name=job_type_id]').dispatchEvent(new Event('change')))</script>@endif
</x-hal>
