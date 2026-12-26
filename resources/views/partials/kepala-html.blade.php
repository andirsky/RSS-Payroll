{{-- Isi <head> bersama: judul, huruf, tema, dan aset Vite. $judul --}}
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>{{ $judul }} | Payroll RSS</title>
<link rel="icon" href="{{ asset('favicon.ico') }}">
<style>@view-transition{navigation:auto}</style>
{{-- Dimuat tanpa menahan halaman, karena aplikasi harus tetap terbuka tanpa internet. --}}
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Outfit:wght@100..900&display=swap" media="print" onload="this.media='all'">
<script>(() => { const h = document.documentElement.classList; h.add('mulai'); h.toggle('dark', localStorage.getItem('theme') === 'dark'); h.toggle('sidebar-expanded', innerWidth >= 1280 && localStorage.getItem('sidebarExpanded') !== 'false'); })()</script>
@vite(['resources/css/app.css', 'resources/js/app.js'])
