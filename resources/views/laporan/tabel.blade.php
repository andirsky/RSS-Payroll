<x-hal judul="Laporan" :sub="$ket" aktif="Laporan" :jejak="['Penggajian', 'Laporan' => route('laporan'), App\Http\Controllers\LaporanController::TAB[$tab]]">
<x-slot:aksi><a class="btn" href="{{ request()->fullUrlWithQuery(['unduh' => 'excel']) }}">Unduh Excel</a><a class="btn utama" target="_blank" href="{{ request()->fullUrlWithQuery(['unduh' => 'pdf']) }}">Unduh PDF</a></x-slot:aksi>
<x-tab :isi="collect(App\Http\Controllers\LaporanController::TAB)->mapWithKeys(fn ($l, $k) => [$l => route('laporan', array_filter(['tab' => $k] + ($k === 'cadangan' || $tab === 'cadangan' ? [] : $f)))])->all()" :aktif="App\Http\Controllers\LaporanController::TAB[$tab]" />
@include('partials.saring')
<x-tabel :t="$t" />@if ($t->catatan)<p class="mute kecil mt-3">{{ $t->catatan }}</p>@endif
@isset($cocok)<div class="kartu mt-6 max-w-190"><h3>Cocokkan dengan laporan keuangan</h3><div class="flex gap-4 items-end"><label class="isian w-80 m-0">Jumlah menurut buku kas (Rp)<input class="rp" data-cocok="{{ $cocok }}" inputmode="numeric" autocomplete="off"></label><span id="hasil-cocok" class="lencana mb-2.5" hidden></span></div></div>@endisset
</x-hal>
