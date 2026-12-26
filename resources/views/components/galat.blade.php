@props(['exception'])
@php $k = $exception->getStatusCode(); $m = [403 => 'Anda tidak punya akses ke halaman ini.', 404 => 'Halaman atau data tidak ditemukan.', 409 => 'Langkah ini belum bisa dilakukan.', 419 => 'Halaman ini sudah terlalu lama terbuka. Muat ulang, lalu coba lagi.', 500 => 'Ada kesalahan di aplikasi. Coba lagi, atau hubungi admin.'][$k]; $x = $exception->getMessage(); @endphp
<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.kepala-html', ['judul' => 'Tidak bisa dibuka'])
</head>
<body>
<main class="relative z-1 flex min-h-dvh flex-col items-center justify-center overflow-hidden p-6 text-center">
    <img src="{{ asset('images/grid-01.svg') }}" alt="" class="absolute end-0 top-0 -z-1 w-full max-w-[250px] xl:max-w-[450px]">
    <img src="{{ asset('images/grid-01.svg') }}" alt="" class="absolute start-0 bottom-0 -z-1 w-full max-w-[250px] rotate-180 xl:max-w-[450px]">
    <img src="{{ asset('images/logo-rss-mark.png') }}" alt="RSS" class="mb-6 h-16 w-auto dark:rounded-xl dark:bg-white dark:p-2">
    <h1 class="mb-6 max-w-lg text-title-sm">{{ in_array($k, [403, 409]) && $x && ! str_contains($x, 'unauthorized') && ! preg_match('/^[A-Z ]+$/', $x) ? $x : $m }}</h1>
    <a class="btn utama" href="{{ url('/') }}">Kembali ke beranda</a>
</main>
</body>
</html>
