<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>{{ $t->judul }} {{ $t->sub }}</title><link rel="stylesheet" href="{{ asset('css/app.css') }}">
<style>@page{size:A4 {{ count($t->kolom) > 6 ? 'landscape' : 'portrait' }};margin:12mm}body{padding:24px;background:#fff}@media print{body{padding:0}.t td,.t th{padding:4px 7px!important;font-size:10px!important}.t th{white-space:normal}tr{break-inside:avoid}}.kop{display:flex;gap:14px;align-items:center;border-bottom:3px solid var(--navy);padding-bottom:10px;margin-bottom:14px}.kop img{height:40px}</style></head>
<body><div class="takcetak pesan">Pilih "Simpan sebagai PDF" pada tujuan printer untuk mengunduh PDF. <button class="btn k" onclick="print()">Cetak lagi</button></div>
<div class="kop"><img src="{{ asset('images/logo-rss-mark.png') }}" alt=""><div><b>{{ App\Models\Setting::get('company_name') }}</b><br>{{ $t->judul }}<span class="mute">, {{ $t->sub }}</span></div></div>
<x-tabel :t="tap(clone $t, function ($x) { $x->aksi = $x->tautan = []; })" rapat />
<p class="mute kecil" style="margin-top:10px">{{ $t->catatan }} Dicetak {{ waktu(now()) }} oleh {{ auth()->user()->name }}.</p>
<script>onload=()=>setTimeout(print,300)</script></body></html>
