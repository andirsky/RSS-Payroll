<x-masuk judul="Lupa sandi" sub="Admin akan memberi sandi sementara. Anda membuat sandi baru setelah masuk dengan sandi itu.">
<form method="post">@csrf<x-isian label="Email" name="email" type="email" autofocus required /><button class="btn utama lebar mt-2">Kirim permintaan ke admin</button></form>
<p class="mt-5"><a href="{{ route('login') }}" class="hover:underline">Kembali ke halaman masuk</a></p></x-masuk>
