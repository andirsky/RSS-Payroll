<x-masuk judul="Masuk">
<form method="post">@csrf
    <x-isian label="Email" name="email" type="email" autocomplete="username" autofocus required />
    <x-isian label="Sandi" name="password" type="password" autocomplete="current-password" required />
    <button class="btn utama lebar" style="margin-top:8px">Masuk</button>
</form>
<p style="margin-top:14px"><a href="{{ route('lupa') }}"><b class="kecil">Lupa sandi?</b></a></p>
@if ($contoh)
<div class="contoh"><b class="kecil mute">Khusus uji coba di komputer ini: masuk sebagai</b><br>
@foreach (['operasional' => 'Operasional', 'hr' => 'HR', 'keuangan' => 'Keuangan', 'admin' => 'Admin'] as $k => $t)<form method="post" action="{{ route('masuk.contoh') }}">@csrf<input type="hidden" name="role" value="{{ $k }}"><button class="btn k">{{ $t }}</button></form>@endforeach</div>
@endif
</x-masuk>
