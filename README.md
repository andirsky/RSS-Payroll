# Payroll RSS

Aplikasi penggajian tenaga kerja PT Rezky Services System: absensi per perusahaan, hitung gaji, PPh 21 (TER), BPJS, file transfer bank, slip gaji, THR, dan kompensasi.

Laravel 13, PHP 8.3, MySQL 8.4, Tailwind CSS 4 dan Alpine.js lewat Vite (Node 20.19 ke atas).

## Memasang

1. `composer install`
2. Salin `.env.example` menjadi `.env`, lalu isi `DB_USERNAME`, `DB_PASSWORD`, dan `MYSQL_BIN` (folder `mysqldump`, untuk cadangan harian).
3. `php artisan key:generate`
4. Buat database `payroll_v2` (utf8mb4), lalu `php artisan migrate --seed`
5. `npm install`, lalu `npm run build`

Seeder mengisi data contoh. Sandi akun contoh dibuat acak dan ditulis ke `storage/app/private/akun-contoh.txt`.

Di Windows dengan Laragon, jalankan `Jalankan Payroll.bat`. MySQL ikut dinyalakan bila belum berjalan.

## Tampilan

Tampilan memakai tema TailAdmin. Warna, huruf, dan kelas komponen ada di `resources/css/app.css`, kerangka halaman di `resources/views/components/hal.blade.php`.

Hasil build tidak ikut di git. Setiap kali mengubah tampilan atau menarik perubahan terbaru, jalankan `npm run build`. Saat mengembangkan, `npm run dev` memperbarui halaman otomatis.

## Hosting

Untuk cPanel, jalankan `Buat Paket Hosting.bat`, lalu ikuti [hosting/PANDUAN.md](hosting/PANDUAN.md).

## Tes

Buat database `payroll_v2_tes`, lalu `vendor/bin/phpunit`. Tes mengosongkan database itu dan menolak berjalan di database lain.
