@props(['p', 'k'])
@php $s = $p->step(); @endphp
<nav aria-label="Langkah penggajian" class="langkah mb-6 grid grid-cols-1 gap-1 rounded-2xl border border-gray-200 bg-(--permukaan) p-1.5 sm:grid-cols-2 xl:grid-cols-4 dark:border-gray-800">
    @foreach ([1 => ['Absensi', 'absensi.buka'], ['Hitung gaji', $p->calculated_at && $p->status !== 'terkirim' ? 'gaji.hitungan' : 'gaji.data'], ['Transfer bank', 'transfer.buka'], ['Slip gaji', 'slip.buka']] as $i => [$t, $r])
        @php $bisa = $i <= $s; $selesai = $i < $s; @endphp
        <{{ $bisa ? 'a' : 'span' }} @if ($bisa) href="{{ route($r, $p) }}" @endif @if ($i === $k) aria-current="step" @endif @class(['flex items-center gap-3 rounded-xl px-4 py-2.5', 'bg-brand-50 dark:bg-brand-500/10' => $i === $k, 'hover:bg-gray-50 dark:hover:bg-white/5' => $bisa && $i !== $k])>
            <span @class(['grid size-8 shrink-0 place-items-center rounded-full text-sm font-semibold', 'bg-success-50 text-success-700 dark:bg-success-500/15 dark:text-success-400' => $selesai, 'bg-brand-500 text-white' => $i === $s, 'bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-gray-400' => ! $bisa])>@if ($selesai)<x-ikon nama="centang" class="size-4" />@else{{ $i }}@endif</span>
            <span><span @class(['block font-medium', 'text-gray-800 dark:text-white/90' => $bisa, 'text-gray-500 dark:text-gray-400' => ! $bisa])>{{ $t }}</span><span class="block text-xs text-gray-500 dark:text-gray-400">{{ $selesai ? 'Selesai' : ($bisa ? 'Sekarang' : 'Belum') }}</span></span>
        </{{ $bisa ? 'a' : 'span' }}>
    @endforeach
</nav>
