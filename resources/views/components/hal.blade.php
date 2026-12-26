@props(['judul', 'sub' => null, 'jejak' => [], 'aktif' => ''])
@php
    $u = auth()->user();
    $ikon = [
        'Beranda' => 'M4 11 L12 4 L20 11 V20 H14.5 V14 H9.5 V20 H4 Z',
        'Data Perusahaan' => 'M5 20.5 V4 H15 V20.5 M15 10 H19.5 V20.5 M3 20.5 H21 M8.5 8 H11.5 M8.5 12 H11.5 M8.5 16 H11.5',
        'Data Karyawan' => 'M13 8 A3.5 3.5 0 1 1 6 8 A3.5 3.5 0 1 1 13 8 Z M3 20 C3 16.4 5.8 14.6 9.5 14.6 C13.2 14.6 16 16.4 16 20 M16 4.9 A3.4 3.4 0 0 1 16 11.1 M18 15 C20 15.8 21 17.4 21 20',
        'Absensi' => 'M4 6 H20 V20 H4 Z M4 10.5 H20 M8 3.5 V7.5 M16 3.5 V7.5 M8.8 15 L11 17.2 L15.4 12.9',
        'Hitung Gaji' => 'M5.5 3.5 H18.5 V20.5 H5.5 Z M8.5 7.5 H15.5 M8.5 12 H9 M12 12 H12.5 M15 12 H15.5 M8.5 16 H9 M12 16 H12.5 M15 16 H15.5',
        'Transfer Bank' => 'M3.5 9.5 L12 4 L20.5 9.5 Z M6 9.5 V17 M10 9.5 V17 M14 9.5 V17 M18 9.5 V17 M3.5 20 H20.5',
        'Slip Gaji' => 'M6 3.5 H18 V20.5 L16 19 L14 20.5 L12 19 L10 20.5 L8 19 L6 20.5 Z M9 8 H15 M9 12 H15',
        'Laporan' => 'M4 20.5 H20 M6.5 20 V12 M12 20 V5 M17.5 20 V9',
        'THR' => 'M4 11 H20 V20.5 H4 Z M3 7.5 H21 V11 H3 Z M12 7.5 V20.5 M12 7.5 C9 7.5 7.5 6.3 7.5 5 C7.5 3 11 2.8 12 7.5 C13 2.8 16.5 3 16.5 5 C16.5 6.3 15 7.5 12 7.5',
        'Kompensasi' => 'M20.5 12 A8.5 8.5 0 1 1 3.5 12 A8.5 8.5 0 1 1 20.5 12 Z M12 7 V12.3 L15.5 14.3',
        'Pengaturan' => 'M4 7 H11 M16 7 H20 M4 17 H8 M13 17 H20 M16 7 A2.5 2.5 0 1 1 11 7 A2.5 2.5 0 1 1 16 7 Z M13 17 A2.5 2.5 0 1 1 8 17 A2.5 2.5 0 1 1 13 17 Z',
        'Keluar' => 'M10 4 H4.5 V20 H10 M9.5 12 H20.5 M16.5 8 L20.5 12 L16.5 16',
    ];
    $menu = [['', ['Beranda' => 'beranda']], ['Master Data', array_filter([
        'Data Perusahaan' => $u->allowed('perusahaan') ? 'perusahaan' : null,
        'Data Karyawan' => $u->allowed('karyawan') ? 'karyawan' : ($u->allowed('usulan') ? 'usulan' : null),
    ])], ['Penggajian', array_filter([
        'Absensi' => $u->allowed('absensi') ? 'absensi' : null,
    ] + ($u->allowed('gaji') ? ['Hitung Gaji' => 'gaji', 'Transfer Bank' => 'transfer', 'Slip Gaji' => 'slip', 'Laporan' => 'laporan', 'THR' => 'thr', 'Kompensasi' => 'kompensasi'] : []))]];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
    <title>{{ $judul }} | Payroll RSS</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    <script defer src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}"></script>
</head>
<body data-popup="{{ $errors->any() ? old('_popup') : session('popup') }}">
<nav class="menu" aria-label="Menu utama">
    <a class="merek" href="{{ route('beranda') }}"><img src="{{ asset('images/logo-rss-mark.png') }}" alt="RSS"><span>Payroll RSS</span></a>
    <div class="isi">
        @foreach ($menu as [$grup, $isi])
            @if ($isi)
                @if ($grup)<div class="grup"><span>{{ $grup }}</span></div>@endif
                @foreach ($isi as $nama => $rute)
                    <a class="m @if ($nama === $aktif) aktif @endif" href="{{ route($rute) }}" @if ($nama === $aktif) aria-current="page" @endif><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $ikon[$nama] }}"/></svg><span>{{ $nama }}</span></a>
                @endforeach
            @endif
        @endforeach
    </div>
    @if ($u->isAdmin())
        <a class="m @if ($aktif === 'Pengaturan') aktif @endif" href="{{ route('pengguna') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $ikon['Pengaturan'] }}"/></svg><span>Pengaturan</span></a>
    @endif
    <form method="post" action="{{ route('keluar') }}">@csrf<button class="m"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $ikon['Keluar'] }}"/></svg><span>Keluar</span></button></form>
    <div class="orang"><span class="inisial">{{ mb_substr($u->name, 0, 1) }}</span><div><b>{{ $u->name }}</b><br><span class="mute">{{ $u::ROLES[$u->role] }}</span></div></div>
</nav>
<div class="hal">
    <div class="jejak">@foreach ($jejak as $k => $v)@if (! $loop->first)<i>/</i>@endif @if (is_string($k))<a href="{{ $v }}">{{ $k }}</a>@else{{ $v }}@endif @endforeach</div>
    <div class="kepala"><div><h1>{{ $judul }}</h1>@if ($sub)<p>{{ $sub }}</p>@endif</div>@isset($aksi)<div class="aksi">{{ $aksi }}</div>@endisset</div>
    <main>{{ $slot }}</main>
</div>
<dialog id="muatan" style="--w:1320px"></dialog>
@if (session('pesan'))<div id="toast" role="status">{{ session('pesan') }}</div>@elseif (session('gagal'))<div id="toast" class="bad" role="alert">{{ session('gagal') }}</div>@elseif ($errors->any() && ! old('_popup'))<div id="toast" class="bad" role="alert">{{ $errors->first() }}</div>@endif
</body>
</html>
