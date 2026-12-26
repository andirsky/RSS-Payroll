# Payroll RSS

Aplikasi penggajian tenaga kerja PT Rezky Services System: absensi per perusahaan, hitung gaji, PPh 21 (TER), BPJS, file transfer bank, slip gaji, THR, dan kompensasi.

Laravel 13, PHP 8.3, MySQL 8.4.

## Memasang

1. `composer install`
2. Salin `.env.example` menjadi `.env`, lalu isi `DB_USERNAME`, `DB_PASSWORD`, dan `MYSQL_BIN` (folder `mysqldump`, untuk cadangan harian).
3. `php artisan key:generate`
4. Buat database `payroll_v2` (utf8mb4), lalu `php artisan migrate --seed`

Seeder mengisi data contoh. Sandi akun contoh dibuat acak dan ditulis ke `storage/app/private/akun-contoh.txt`.

Di Windows dengan Laragon, jalankan `Jalankan Payroll.bat`. MySQL ikut dinyalakan bila belum berjalan.

## Tes

Buat database `payroll_v2_tes`, lalu `vendor/bin/phpunit`. Tes mengosongkan database itu dan menolak berjalan di database lain.
