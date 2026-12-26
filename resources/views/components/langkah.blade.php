@props(['p', 'k'])
@php $s = $p->step(); @endphp
<div class="langkah">
    @foreach ([1 => ['Absensi', 'absensi.buka'], ['Hitung gaji', $p->calculated_at && $p->status !== 'terkirim' ? 'gaji.hitungan' : 'gaji.data'], ['Transfer bank', 'transfer.buka'], ['Slip gaji', 'slip.buka']] as $i => [$t, $r])
        @if ($i <= $s)<a href="{{ route($r, $p) }}" @class(['k' => $i === $k, 's' => $i < $s && $i !== $k])>{{ $i }}. {{ $t }} <small>{{ $i < $s ? 'Selesai' : 'Sekarang' }}</small></a>@else<span>{{ $i }}. {{ $t }}</span>@endif
    @endforeach
</div>
