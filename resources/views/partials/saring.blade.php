{{-- Saringan umum: rentang tanggal gajian dan nama perusahaan --}}
<form class="saring" method="get">
    @foreach ($tetap ?? [] as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
    <x-isian :label="$labelDari ?? 'Gajian dari tanggal'" name="dari" type="date" :value="$f['dari']" />
    <x-isian label="Sampai tanggal" name="sampai" type="date" :value="$f['sampai']" />
    <x-isian label="Perusahaan" name="perusahaan" :value="$f['perusahaan']" list="daftar-perusahaan" placeholder="Ketik nama perusahaan" kelas="besar" />
    <datalist id="daftar-perusahaan">@foreach (App\Models\Client::orderBy('name')->when(auth()->user()->clientIds(), fn ($q, $ids) => $q->whereIn('id', $ids))->pluck('name') as $n)<option value="{{ $n }}">@endforeach</datalist>
    {{ $slot ?? '' }}
    @isset($opsi)@foreach ($opsi as $k => [$l, $o])<x-isian :label="$l" :name="$k" :opsi="$o" :value="request($k)" pilih="Semua" />@endforeach @endisset
    <button class="btn">Cari</button>
</form>
