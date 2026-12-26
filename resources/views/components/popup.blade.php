@props(['id', 'judul', 'sub' => null, 'aksi' => null, 'simpan' => 'Simpan', 'batal' => 'Batal', 'lebar' => null, 'samping' => false, 'bahaya' => false, 'berkas' => false, 'metode' => 'post'])
<dialog id="{{ $id }}" @class(['samping' => $samping]) @if ($lebar) style="--w:{{ $lebar }}px" @endif aria-label="{{ $judul }}">
    <header><div><h2 data-teks="_judul">{{ $judul }}</h2>@if ($sub)<p data-teks="_sub">{{ $sub }}</p>@endif</div><button type="button" class="tutup" data-tutup aria-label="Tutup"><x-ikon nama="silang" class="size-5" /></button></header>
    <form method="{{ $metode }}" action="{{ $aksi }}" @if ($berkas) enctype="multipart/form-data" @endif {{ $attributes }}>
        @if ($metode === 'post') @csrf <input type="hidden" name="_popup" value="{{ $id }}"> @endif
        <div class="badan">{{ $slot }}</div>
        <footer>{{ $lain ?? '' }}<button type="button" class="btn" data-tutup>{{ $batal }}</button><button @class(['btn', 'utama' => ! $bahaya, 'bahaya' => $bahaya])>{{ $simpan }}</button></footer>
    </form>
</dialog>
