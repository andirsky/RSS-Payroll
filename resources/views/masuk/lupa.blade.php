<x-masuk judul="Lupa sandi"><p class="mute">Admin akan memberi sandi sementara. Anda membuat sandi baru setelah masuk dengan sandi itu.</p>
<form method="post">@csrf<x-isian label="Email" name="email" type="email" autofocus required /><button class="btn utama lebar">Kirim permintaan ke admin</button></form>
<p style="margin-top:14px"><a href="{{ route('login') }}"><b class="kecil">Kembali ke halaman masuk</b></a></p></x-masuk>
