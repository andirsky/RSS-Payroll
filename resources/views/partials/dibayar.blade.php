{{-- Popup tandai sudah dibayar: bukti transfer wajib. $url, $judulPopup, $jumlah, $tanggal --}}
<x-popup id="dibayar" judul="Tandai sudah dibayar?" :sub="$judulPopup" :aksi="$url" simpan="Ya, sudah dibayar" batal="Belum" berkas>
<div class="grid"><x-isian label="Tanggal dibayar" name="paid_date" type="date" :value="$tanggal->isFuture() ? today() : $tanggal" :max="today()->toDateString()" required /><label class="isian">Jumlah (Rp)<input value="{{ rp($jumlah) }}" readonly></label></div>
<x-isian label="Bukti transfer (wajib)" name="files[]" type="file" accept=".pdf,.jpg,.jpeg,.png" multiple required help="PDF atau foto, maksimal 10 MB per file. Boleh lebih dari satu, misalnya satu untuk tiap bank." />
@foreach (array_unique([...$errors->get('files'), ...collect($errors->get('files.*'))->flatten()]) as $m)<p class="merah kecil"><b>{{ $m }}</b></p>@endforeach
<p class="mute kecil">Setelah ini terkunci dan slip bisa dicetak. Hanya admin yang bisa membuka kunci gaji.</p></x-popup>
