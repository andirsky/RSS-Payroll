@php $L = $p->label(); @endphp
<x-hal :judul="'Transfer '.$L.' '.$p->client->name" :sub="$p->isPaid() ? 'Dibayar '.tglp($p->paid_date).' dan terkunci' : $p->title.', dibayar '.tglp($p->pay_date)" :aktif="$L" :jejak="['Penggajian', $L => route($p->type), $p->client->name => route('bayar.buka', $p), 'Transfer dan slip']">
<x-slot:aksi>@if ($p->isPaid())<a class="btn" href="{{ route('bayar.bukti', $p) }}">Unduh bukti transfer</a><a class="btn utama" href="{{ route('bayar.slip', $p) }}">Unduh {{ $p->items_count }} slip</a>@else<a class="btn" href="{{ route('bayar.buka', $p) }}">Kembali ke hitungan</a><button class="btn utama" data-buka="dibayar">Tandai sudah dibayar</button>@endif</x-slot:aksi>
@include('partials.bank', ['dibayar' => $p->isPaid(), 'url' => fn ($j, $b) => $j === 'file' ? route('bayar.file', [$p, $b]) : null])
<p class="mute kecil" style="margin-top:14px">Slip bisa dicetak setelah ditandai sudah dibayar. PPh 21-nya digabung dengan penghasilan pada bulan pembayaran.</p>
@if (! $p->isPaid())@include('partials.dibayar', ['url' => route('bayar.dibayar', $p), 'judulPopup' => $L.' '.$p->client->name, 'jumlah' => $bank->sum('jumlah'), 'tanggal' => $p->pay_date])@endif</x-hal>
