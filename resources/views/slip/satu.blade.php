@php $s = App\Support\Slip::gaji($i, $p); @endphp
<section class="slip"><div class="kop"><img src="{{ asset('images/logo-rss-mark.png') }}" alt=""><div><b>{{ $pt }}</b><span class="mute">{{ $s['judul'] }}</span></div></div>
<div class="dua">@foreach ($s['info'] as $d)<dl class="dl">@foreach ($d as $k => $v)<dt>{{ $k }}</dt><dd>{{ $v }}</dd>@endforeach</dl>@endforeach</div>
<div class="dua">@foreach (['Pendapatan' => $s['dapat'], 'Potongan' => $s['potong']] as $j => $d)<div><h4>{{ $j }}</h4><dl class="dl">@foreach ($d as $k => $v)<dt>{{ $k }}</dt><dd>{{ rp($v) }}</dd>@endforeach<dt class="t">Jumlah</dt><dd class="t">{{ rp(array_sum($d), '–') }}</dd></dl></div>@endforeach</div>
<div class="terima"><span>{{ $s['terima'][0] }}</span><b>Rp{{ rp($s['terima'][1]) }}</b></div><p class="mute kecil" style="margin:8px 0 0">{{ ucfirst(App\Support\Terbilang::rupiah($s['terima'][1])) }}</p></section>
