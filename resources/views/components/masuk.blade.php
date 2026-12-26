@props(['judul', 'sub' => null])
<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.kepala-html')
</head>
<body class="bg-white">
<div class="flex min-h-dvh" x-data>
    <main class="flex w-full flex-col justify-center p-6 lg:w-1/2">
        <div class="berurutan mx-auto w-full max-w-md py-8">
            <img src="{{ asset('images/logo-rss.png') }}" alt="PT Rezky Services System" class="mb-10 h-16 w-auto dark:rounded-xl dark:bg-white dark:p-2">
            <h1 class="mb-2 text-title-sm sm:text-title-md">{{ $judul }}</h1>
            @if ($sub)<p class="mute mb-6 sm:mb-8">{{ $sub }}</p>@endif
            @if (session('info'))<div class="pesan ok">{{ session('info') }}</div>@endif
            {{ $slot }}
        </div>
    </main>
    <div class="relative z-1 hidden w-1/2 place-items-center overflow-hidden bg-brand-950 lg:grid dark:bg-white/5">
        <img src="{{ asset('images/grid-01.svg') }}" alt="" class="absolute end-0 top-0 -z-1 w-full max-w-[250px] xl:max-w-[450px]">
        <img src="{{ asset('images/grid-01.svg') }}" alt="" class="absolute start-0 bottom-0 -z-1 w-full max-w-[250px] rotate-180 xl:max-w-[450px]">
        <div class="muncul max-w-md px-6 text-center"><p class="mb-3 text-title-md font-semibold text-white">Gaji tenaga kerja, dari absensi sampai slip</p><p class="mb-0 text-base text-gray-400">Setiap orang langsung melihat pekerjaan yang menunggunya.</p></div>
    </div>
    <button type="button" class="fixed end-6 bottom-6 z-50 grid size-12 place-items-center rounded-full bg-brand-500 text-white hover:bg-brand-600" aria-label="Mode gelap" :aria-pressed="$store.tema.gelap" @click="$store.tema.ganti()"><x-ikon nama="matahari" class="hidden size-5 dark:block" /><x-ikon nama="bulan" class="size-5 dark:hidden" /></button>
</div>
</body>
</html>
