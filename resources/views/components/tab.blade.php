@props(['isi', 'aktif'])
<nav class="tab">@foreach ($isi as $t => $u)<a href="{{ $u }}" @class(['aktif' => $t === $aktif])>{{ $t }}</a>@endforeach</nav>
