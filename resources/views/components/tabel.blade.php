@props(['t', 'rapat' => false])
<div class="bungkus"><table @class(['t', 'rapat' => $rapat])>
    <thead><tr>@foreach ($t->kolom as $i => $k)<th @class(['r' => $t->kanan($i)]) @isset($k[2]) style="width:{{ $k[2] }}" @endisset>{{ $k[0] }}</th>@endforeach @if ($t->aksi)<th></th>@endif</tr></thead>
    <tbody>
    @forelse ($t->baris as $n => $b)
        <tr>@foreach (array_values($b) as $i => $v)@php $j = $t->kolom[$i][1]; @endphp
            <td @class(['r' => $t->kanan($i), 'b' => in_array($j, ['tebal', 'rptebal'])])>@if ($j === 'lencana' && is_array($v))<span class="lencana {{ $v[1] ?? '' }}">{{ $v[0] }}</span>@elseif ($j === 'batang')<span class="btg"><i style="width:{{ round(110 * $v[0] / max(1, $v[1])) }}px"></i>{{ rp($v[0]) }}</span>@elseif ($i === 0 && isset($t->tautan[$n]))<a class="b" href="{{ $t->tautan[$n] }}">{{ $v }}</a>@else{{ $t->nilai($i, $v) }}@endif</td>
        @endforeach
        @if ($t->aksi)<td class="a">@foreach ($t->aksi[$n] ?? [] as $a)@if ($a[1])<a class="btn k {{ $a[2] ?? '' }}" href="{{ $a[1] }}" {!! $a[3] ?? '' !!}>{{ $a[0] }}</a>@else<span class="btn k mati">{{ $a[0] }}</span>@endif @endforeach</td>@endif</tr>
    @empty
        <tr><td class="kosong" colspan="{{ count($t->kolom) + 1 }}">{{ $t->kosong }}</td></tr>
    @endforelse
    </tbody>
    @if ($t->total && $t->baris)<tfoot><tr>@foreach (array_values($t->total) as $i => $v)<td @class(['r' => $t->kanan($i)])>{{ $v === null || $v === '' ? '' : (is_array($v) ? rp($v[0]) : $t->nilai($i, $v)) }}</td>@endforeach @if ($t->aksi)<td></td>@endif</tr></tfoot>@endif
</table></div>
