<?php

return [
    // Proxy yang boleh memberi tahu alamat asli pengunjung dan bahwa halaman dibuka lewat https.
    // Bawaannya hanya komputer ini (ngrok/cloudflared). Di hosting, isi TRUSTED_PROXIES dengan alamat proxy-nya, dipisah koma.
    // Tanda * mempercayai siapa pun yang tersambung langsung: pakai hanya bila aplikasi tidak bisa dibuka tanpa lewat proxy.
    'proxies' => env('TRUSTED_PROXIES') ?: '127.0.0.1,::1',
];
