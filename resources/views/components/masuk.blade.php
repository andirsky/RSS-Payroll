@props(['judul'])
<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>{{ $judul }} | Payroll RSS</title>
<link rel="icon" href="{{ asset('favicon.ico') }}"><link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}"></head>
<body class="masuk"><div class="sisi"><h1>Gaji tenaga kerja,<br>dari absensi sampai slip</h1><p style="margin-top:20px">Setiap orang langsung melihat pekerjaan yang menunggunya.</p></div>
<main><img src="{{ asset('images/logo-rss.png') }}" alt="PT Rezky Services System"><h2>{{ $judul }}</h2>
@if (session('info'))<div class="pesan ok">{{ session('info') }}</div>@endif {{ $slot }}</main></body></html>
