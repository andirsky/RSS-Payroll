@props(['judul', 'sub' => null, 'jejak' => [], 'aktif' => ''])
@php
    $u = auth()->user();
    $karyawan = $u->allowed('karyawan') ? 'karyawan' : ($u->allowed('usulan') ? 'usulan' : null);
    $menu = [
        'Menu' => ['Beranda' => 'beranda'],
        'Master Data' => ['Data Perusahaan' => $u->allowed('perusahaan') ? 'perusahaan' : null, 'Data Karyawan' => $karyawan],
        'Penggajian' => ['Absensi' => $u->allowed('absensi') ? 'absensi' : null]
            + ($u->allowed('gaji') ? ['Hitung Gaji' => 'gaji', 'Transfer Bank' => 'transfer', 'Slip Gaji' => 'slip', 'Laporan' => 'laporan', 'THR' => 'thr', 'Kompensasi' => 'kompensasi'] : []),
        'Lainnya' => ['Pengaturan' => $u->isAdmin() ? 'pengguna' : null],
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.kepala-html')
</head>
<body data-popup="{{ $errors->any() ? old('_popup') : session('popup') }}">
<div class="min-h-screen xl:flex" x-data>
    <div x-show="$store.sidebar.ponsel" x-cloak x-transition.opacity @click="$store.sidebar.tutup()" class="fixed inset-0 z-100 bg-black/50 xl:hidden dark:bg-black/70"></div>

    <aside id="sidebar" @mouseenter="$store.sidebar.sentuh(true)" @mouseleave="$store.sidebar.sentuh(false)" @keydown.escape.window="$store.sidebar.tutup()"
        class="fixed start-0 top-0 z-50 flex h-dvh w-[90px] flex-col border-e border-gray-200 bg-white px-5 transition-all duration-300 ease-in-out max-xl:invisible max-xl:z-101 max-xl:w-[290px] max-xl:-translate-x-full max-xl:duration-200 dark:border-gray-800 dark:bg-gray-900 [.sidebar-expanded_&]:visible [.sidebar-expanded_&]:w-[290px] [.sidebar-expanded_&]:translate-x-0">
        <a href="{{ route('beranda') }}" class="flex shrink-0 items-center justify-center gap-3 py-6 text-lg font-semibold text-gray-800 dark:text-white/90 [.sidebar-expanded_&]:justify-start">
            <img src="{{ asset('images/logo-rss-mark.png') }}" alt="RSS" class="h-10 w-auto dark:rounded-lg dark:bg-white dark:p-1">
            <span class="hidden whitespace-nowrap [.sidebar-expanded_&]:inline">Payroll RSS</span>
        </a>
        <nav aria-label="Menu utama" class="no-scrollbar flex flex-1 flex-col gap-4 overflow-y-auto pb-6">
            @foreach ($menu as $grup => $isi)
                @if ($isi = array_filter($isi))
                    <div>
                        <div class="mb-3 flex justify-center text-xs leading-5 text-gray-500 uppercase dark:text-gray-400 [.sidebar-expanded_&]:justify-start">
                            <span class="hidden [.sidebar-expanded_&]:inline">{{ $grup }}</span>
                            <x-ikon nama="titik" class="size-5 [.sidebar-expanded_&]:hidden" />
                        </div>
                        <ul class="flex flex-col gap-1">
                            @foreach ($isi as $nama => $rute)
                                <li><a href="{{ route($rute) }}" title="{{ $nama }}" @class(['menu-item group justify-center [.sidebar-expanded_&]:justify-start', 'menu-item-active' => $nama === $aktif, 'menu-item-inactive' => $nama !== $aktif]) @if ($nama === $aktif) aria-current="page" @endif>
                                    <x-ikon :nama="$nama" @class(['size-6', 'menu-item-icon-active' => $nama === $aktif, 'menu-item-icon-inactive' => $nama !== $aktif]) />
                                    <span class="sr-only [.sidebar-expanded_&]:not-sr-only [.sidebar-expanded_&]:whitespace-nowrap">{{ $nama }}</span>
                                </a></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @endforeach
        </nav>
    </aside>

    <div id="isi-halaman" class="min-w-0 flex-1 transition-all duration-300 ease-in-out xl:ms-[90px] [.sidebar-expanded_&]:xl:ms-[290px]">
        <header id="kepala" class="sticky top-0 z-40 flex items-center gap-3 border-b border-gray-200 bg-white px-4 py-3 md:px-6 xl:py-4 dark:border-gray-800 dark:bg-gray-900">
            <button type="button" class="btn size-11 px-0 text-gray-500 dark:text-gray-400" aria-label="Buka atau tutup menu" aria-controls="sidebar" @click="$store.sidebar.ganti()"><x-ikon nama="menu" class="size-5" /></button>
            <a href="{{ route('beranda') }}" class="flex items-center gap-2 font-semibold text-gray-800 xl:hidden dark:text-white/90"><img src="{{ asset('images/logo-rss-mark.png') }}" alt="RSS" class="h-8 w-auto dark:rounded-md dark:bg-white dark:p-0.5"><span class="max-sm:hidden">Payroll RSS</span></a>
            @if ($karyawan)
                <form action="{{ route($karyawan) }}" role="search" class="relative hidden w-full max-w-107.5 lg:block" @keydown.window="if (($event.metaKey || $event.ctrlKey) && $event.key.toLowerCase() === 'k') { $event.preventDefault(); $refs.cari.focus(); }">
                    <x-ikon nama="cari" class="pointer-events-none absolute start-4 top-1/2 size-5 -translate-y-1/2 text-gray-500 dark:text-gray-400" />
                    <input x-ref="cari" name="cari" type="search" aria-label="Cari karyawan" placeholder="Cari nama atau nomor karyawan" autocomplete="off" class="h-11 w-full rounded-[10px] border border-gray-200 bg-transparent ps-12 pe-18 text-sm text-gray-800 shadow-theme-xs outline-hidden placeholder:text-gray-400 focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-800 dark:bg-white/3 dark:text-white/90 dark:placeholder:text-white/40">
                    <kbd class="pointer-events-none absolute end-2.5 top-1/2 -translate-y-1/2 rounded-lg border border-gray-200 bg-gray-50 px-1.5 py-1 font-outfit text-xs text-gray-500 dark:border-gray-800 dark:bg-white/3 dark:text-gray-400">Ctrl K</kbd>
                </form>
            @endif
            <div class="ms-auto flex items-center gap-3">
                <button type="button" class="btn size-11 px-0 text-gray-500 dark:text-gray-400" aria-label="Mode gelap" :aria-pressed="$store.tema.gelap" @click="$store.tema.ganti()"><x-ikon nama="matahari" class="hidden size-5 dark:block" /><x-ikon nama="bulan" class="size-5 dark:hidden" /></button>
                <div class="relative" x-data="{ buka: false }" @click.outside="buka = false" @keydown.escape="buka = false; $refs.akun.focus()">
                    <button type="button" x-ref="akun" class="flex items-center gap-3 text-gray-700 dark:text-gray-400" aria-label="Akun {{ $u->name }}" :aria-expanded="buka" @click="buka = !buka">
                        <span class="grid size-11 place-items-center rounded-lg bg-brand-50 font-semibold text-brand-600 dark:bg-brand-500/15 dark:text-brand-300">{{ mb_substr($u->name, 0, 1) }}</span>
                        <span class="font-medium max-md:hidden">{{ $u->name }}</span>
                        <x-ikon nama="bawah" class="size-5 text-gray-500 transition-transform max-md:hidden dark:text-gray-400" ::class="buka && 'rotate-180'" />
                    </button>
                    <div x-show="buka" x-cloak x-transition.origin.top.right.duration.180ms class="absolute end-0 top-full mt-3 w-65 rounded-2xl border border-gray-200 bg-white p-3 shadow-theme-lg dark:border-gray-800 dark:bg-gray-dark">
                        <div class="mb-2 border-b border-gray-200 px-3 pt-1 pb-3 wrap-anywhere dark:border-gray-800"><span class="block font-medium text-gray-700 dark:text-gray-300">{{ $u->name }}</span><span class="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">{{ $u::ROLES[$u->role] }}, {{ $u->email }}</span></div>
                        <form method="post" action="{{ route('keluar') }}">@csrf<button class="flex w-full items-center gap-3 rounded-lg px-3 py-2.5 font-medium text-error-600 hover:bg-error-50 dark:text-error-400 dark:hover:bg-error-500/10"><x-ikon nama="Keluar" class="size-5" />Keluar</button></form>
                    </div>
                </div>
            </div>
        </header>

        <div class="mx-auto max-w-(--breakpoint-2xl) p-4 md:p-6">
            <div class="muncul mb-6 flex flex-wrap items-start justify-between gap-x-6 gap-y-4 lg:flex-nowrap">
                <div class="min-w-0 max-w-2xl"><h1>{{ $judul }}</h1>@if ($sub)<p class="mute mt-1 mb-0">{{ $sub }}</p>@endif</div>
                <div class="flex min-w-0 flex-col gap-3 lg:shrink-0 lg:items-end">
                    <nav aria-label="Jejak halaman" class="takcetak flex flex-wrap items-center gap-1.5 text-gray-500 dark:text-gray-400">
                        @foreach ($jejak as $k => $v)
                            @if (! $loop->first)<x-ikon nama="kanan" class="size-3.5" />@endif
                            @if (is_string($k))<a href="{{ $v }}" class="text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200">{{ $k }}</a>@else<span @class(['text-gray-800 dark:text-white/90' => $loop->last])>{{ $v }}</span>@endif
                        @endforeach
                    </nav>
                    @if (isset($aksi) && trim($aksi) !== '')<div class="aksi lg:justify-end">{{ $aksi }}</div>@endif
                </div>
            </div>
            <main class="berurutan">{{ $slot }}</main>
        </div>
    </div>
</div>
<dialog id="muatan" style="--w:1320px"></dialog>
@if (session('pesan'))<div id="toast" role="status">{{ session('pesan') }}</div>@elseif (session('gagal'))<div id="toast" class="bad" role="alert">{{ session('gagal') }}</div>@elseif ($errors->any() && ! old('_popup'))<div id="toast" class="bad" role="alert">{{ $errors->first() }}</div>@endif
</body>
</html>
