<x-hal judul="Laporan" :sub="$ket" aktif="Laporan" :jejak="['Penggajian', 'Laporan' => route('laporan'), App\Http\Controllers\LaporanController::TAB[$tab]]">
<x-slot:aksi><a class="btn" href="{{ request()->fullUrlWithQuery(['unduh' => 'excel']) }}">Unduh Excel</a><a class="btn utama" target="_blank" href="{{ request()->fullUrlWithQuery(['unduh' => 'pdf']) }}">Unduh PDF</a></x-slot:aksi>
<x-tab :isi="collect(App\Http\Controllers\LaporanController::TAB)->mapWithKeys(fn ($l, $k) => [$l => route('laporan', array_filter(['tab' => $k] + ($k === 'cadangan' || $tab === 'cadangan' ? [] : $f)))])->all()" :aktif="App\Http\Controllers\LaporanController::TAB[$tab]" />
@include('partials.saring')
<x-tabel :t="$t" />@if ($t->catatan)<p class="mute kecil" style="margin-top:12px">{{ $t->catatan }}</p>@endif
@isset($cocok)<div class="kartu" style="margin-top:24px;max-width:760px"><h3>Cocokkan dengan laporan keuangan</h3><div style="display:flex;gap:16px;align-items:end"><label class="isian" style="width:320px;margin:0">Jumlah menurut buku kas (Rp)<input class="rp" data-cocok="{{ $cocok }}" inputmode="numeric" autocomplete="off"></label><span id="hasil-cocok" class="lencana" style="margin-bottom:10px" hidden></span></div></div>@endisset
</x-hal>
