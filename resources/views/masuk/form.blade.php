<x-masuk judul="Masuk" sub="Pakai email dan sandi dari admin.">
<form method="post">@csrf
    <x-isian label="Email" name="email" type="email" autocomplete="username" autofocus required />
    <x-isian label="Sandi" name="password" type="password" autocomplete="current-password" required />
    <button class="btn utama lebar mt-2">Masuk</button>
</form>
<p class="mt-5"><a href="{{ route('lupa') }}" class="hover:underline">Lupa sandi?</a></p>
@if ($contoh)
<div class="mt-8 rounded-xl border border-dashed border-gray-300 bg-gray-50 p-4 dark:border-gray-700 dark:bg-white/3"><p class="mute">Khusus uji coba di komputer ini: masuk sebagai</p>
<div class="flex flex-wrap gap-2">@foreach (['operasional' => 'Operasional', 'hr' => 'HR', 'keuangan' => 'Keuangan', 'admin' => 'Admin'] as $k => $t)<form method="post" action="{{ route('masuk.contoh') }}">@csrf<input type="hidden" name="role" value="{{ $k }}"><button class="btn k">{{ $t }}</button></form>@endforeach</div></div>
@endif
</x-masuk>
