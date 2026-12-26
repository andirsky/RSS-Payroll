# Memasang Payroll RSS di cPanel

Yang dibutuhkan dari hosting: PHP 8.3 atau lebih baru, MySQL 8 atau MariaDB 10.4 ke atas, dan ruang kosong 500 MB. SSH tidak wajib.

Isi folder `paket-hosting`:

| File | Kegunaan |
|---|---|
| `pasang-pertama.zip` | Aplikasi lengkap untuk pemasangan pertama |
| `pembaruan.zip` | Aplikasi untuk menimpa pemasangan yang sudah ada |
| `database.sql` | Database kosong berisi tarif pajak, jenis tenaga kerja, dan satu akun admin |
| `.env` | Pengaturan, perlu diisi dulu |
| `AKUN ADMIN.txt` | Email dan sandi admin pertama. Jangan diunggah |

## Pemasangan pertama

### 1. Buat subdomain
Buka **Domains**, lalu **Create A New Domain**. Isi misalnya `payroll.domainanda.com`, hilangkan centang *Share document root*, dan isi Document Root dengan `payroll/public`.

Dengan cara ini hanya folder `public` yang bisa dibuka dari internet.

### 2. Unggah aplikasi
1. Buka **File Manager**. Di Settings, nyalakan **Show Hidden Files**.
2. Buka folder `payroll` (sejajar dengan `public_html`, bukan di dalamnya).
3. Unggah `pasang-pertama.zip`, klik kanan, **Extract** ke folder itu, lalu hapus ZIP-nya.

Setelah itu harus ada `payroll/app`, `payroll/public`, dan `payroll/vendor`.

### 3. Pilih versi PHP
Buka **MultiPHP Manager** atau **Select PHP Version**, lalu pilih PHP 8.3 atau 8.4 untuk subdomain tadi.

Ekstensi yang harus menyala: `pdo_mysql` (atau `nd_pdo_mysql`), `mbstring`, `gd`, `zip`, `dom`, `xmlreader`, `xmlwriter`, `simplexml`, `fileinfo`, `iconv`, `ctype`, `openssl`.

### 4. Buat database
1. Buka **MySQL Databases**. Buat database, buat pengguna, lalu tambahkan pengguna itu ke database dengan **All Privileges**.
2. Buka **phpMyAdmin**, klik database tadi, pilih **Import**, lalu unggah `database.sql`.

### 5. Isi pengaturan
1. Buka `.env` di komputer dengan Notepad. Isi `APP_URL`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD`. Nama database dan pengguna di cPanel biasanya berawalan nama akun, misalnya `akun_payroll`.
2. Unggah ke folder `payroll`, sejajar dengan `artisan`. Jangan ke folder `public`.

### 6. Nyalakan HTTPS
Buka **SSL/TLS Status**, jalankan **AutoSSL** untuk subdomain tadi, lalu nyalakan **Force HTTPS Redirect** di menu Domains. Aplikasi ini hanya bisa dipakai masuk lewat `https://`.

### 7. Masuk
Buka alamat subdomain dan masuk dengan akun di `AKUN ADMIN.txt`. Aplikasi langsung meminta sandi baru. Setelah itu ganti nama dan email di **Pengaturan, Pengguna**, lalu buat akun untuk yang lain.

## Bila tidak bisa membuat subdomain

Ekstrak `pasang-pertama.zip` langsung ke `public_html` dan taruh `.env` di sana juga. File `.htaccess` di dalam paket mengarahkan semua alamat ke folder `public`, sehingga `.env` dan berkas karyawan tetap tertutup. Pastikan `public_html` kosong dulu: bila ada situs lain di sana, jangan pakai cara ini.

Setelah terpasang, buka `https://domainanda.com/.env`. Yang benar adalah halaman "tidak ditemukan" atau "Forbidden". Bila isinya tampil, hapus `.env` dari hosting saat itu juga dan ganti sandi database.

## Memperbarui aplikasi

1. Di aplikasi, buka **Pengaturan, Cadangan data**, tekan **Cadangkan sekarang**, lalu unduh.
2. Di komputer, jalankan `Buat Paket Hosting.bat`.
3. Unggah `pembaruan.zip` ke folder `payroll`, Extract, dan timpa yang lama. `.env`, data, berkas, dan pilihan versi PHP tidak ikut tertimpa.
4. Bila ada perubahan database, buka **Terminal** di cPanel dan jalankan `cd ~/payroll && php artisan migrate --force`. Bila tidak ada Terminal, buat **Cron Job** sekali jalan dengan perintah `cd ~/payroll && /usr/local/bin/ea-php83 artisan migrate --force`, lalu hapus setelah berjalan. Lokasi PHP bisa berbeda, tanyakan ke hosting.

Jangan mengimpor `database.sql` lagi pada pemasangan yang sudah dipakai: isinya akan menghapus semua data.

## Cadangan

Aplikasi menyimpan salinan database sekali sehari saat ada yang masuk, di `payroll/storage/app/private/cadangan`. Berkas PDF karyawan dan bukti transfer tidak termasuk, jadi unduh juga folder `payroll/storage/app/private` atau pakai menu **Backup** di cPanel.

## Bila bermasalah

| Yang terlihat | Penyebab yang paling sering |
|---|---|
| Halaman kosong atau error 500 | Versi PHP belum 8.3, `.env` belum ada, atau isian database salah. Rinciannya di `payroll/storage/logs` |
| "Halaman ini sudah terlalu lama terbuka" saat masuk | Dibuka lewat `http://`, bukan `https://` |
| Daftar file atau halaman bawaan hosting | Document Root belum mengarah ke `payroll/public` |
| Tidak bisa mengunggah PDF besar | Naikkan `upload_max_filesize` dan `post_max_size` di MultiPHP INI Editor |
