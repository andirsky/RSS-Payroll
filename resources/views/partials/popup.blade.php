<header><div><h2>{{ $t->judul }}</h2><p>{{ $t->sub }}</p></div><div class="aksi">
    <a class="btn" target="_blank" href="{{ request()->fullUrlWithQuery(['popup' => null, 'unduh' => 'pdf']) }}">Unduh PDF</a>
    <a class="btn" href="{{ request()->fullUrlWithQuery(['popup' => null, 'unduh' => 'excel']) }}">Unduh Excel</a>
    <button class="btn utama" data-tutup>Tutup</button></div></header>
<div class="badan"><x-tabel :t="$t" rapat />@if ($t->catatan)<p class="mute kecil" style="margin-top:12px">{{ $t->catatan }}</p>@endif</div>
