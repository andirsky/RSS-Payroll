<?php

// Membuat paket untuk cPanel di folder paket-hosting. Jalankan lewat "Buat Paket Hosting.bat".

use App\Models\User;
use App\Services\Cadangan;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

const DB_PAKET = 'payroll_v2_paket';
$akar = dirname(__DIR__);
chdir($akar);

function jalankan(string $perintah, string $folder): void
{
    $p = proc_open($perintah, [STDIN, STDOUT, STDERR], $pipa, $folder);
    if (! $p || proc_close($p) !== 0) {
        exit("\nGagal: $perintah\n");
    }
}

// Nilai dari sini mengalahkan .env, jadi database kerja di komputer ini tidak tersentuh.
foreach (['DB_DATABASE' => DB_PAKET, 'AKUN_CONTOH' => 'false'] as $k => $v) {
    putenv("$k=$v");
    $_ENV[$k] = $_SERVER[$k] = $v;
}
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$keluar = "$akar/paket-hosting";
$kerja = "$keluar/.kerja";
File::ensureDirectoryExists($keluar);
File::deleteDirectory($kerja);

echo "1/4 Membangun tampilan\n";
jalankan('npm run build', $akar);

echo "2/4 Menyalin aplikasi\n";
foreach (['app', 'config', 'lang', 'public', 'resources', 'routes', 'database'] as $d) {
    File::copyDirectory($d, "$kerja/$d");
}
File::delete("$kerja/public/hot");
foreach (['artisan', 'composer.json', 'composer.lock', 'bootstrap/app.php', 'bootstrap/providers.php'] as $f) {
    if (is_file($f)) {
        File::ensureDirectoryExists(dirname("$kerja/$f"));
        File::copy($f, "$kerja/$f");
    }
}
// Hanya folder kosongnya. Berkas karyawan dan cadangan di komputer ini tidak ikut.
foreach (['bootstrap/cache', 'storage/app', 'storage/app/private', 'storage/app/private/cadangan', 'storage/app/private/sementara', 'storage/app/public', 'storage/framework', 'storage/framework/cache', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs'] as $d) {
    File::ensureDirectoryExists("$kerja/$d");
    File::put("$kerja/$d/.gitignore", "*\n!.gitignore\n");
}
File::copy('hosting/htaccess-akar', "$kerja/.htaccess");
File::copy('hosting/user.ini', "$kerja/public/.user.ini");

echo "3/4 Memasang pustaka untuk hosting\n";
$composer = collect(['C:/ProgramData/ComposerSetup/bin/composer.phar', 'C:/laragon/bin/composer/composer.phar'])->first(fn ($f) => is_file($f)) ?? exit("composer.phar tidak ditemukan.\n");
jalankan(escapeshellarg(PHP_BINARY).' '.escapeshellarg($composer).' install --no-dev --optimize-autoloader --prefer-dist --no-interaction --no-progress --quiet', $kerja);

// Dibuat sekali saja. Paket berikutnya tidak mengganti kunci, sandi, atau database yang sudah dipakai.
if (! is_file("$keluar/.env")) {
    File::put("$keluar/.env", str_replace('{KUNCI}', 'base64:'.base64_encode(random_bytes(32)), File::get('hosting/env-hosting')));
}
if (! is_file("$keluar/database.sql")) {
    $server = new PDO('mysql:host='.config('database.connections.mysql.host').';port='.config('database.connections.mysql.port'), config('database.connections.mysql.username'), config('database.connections.mysql.password'));
    $server->exec('drop database if exists '.DB_PAKET);
    $server->exec('create database '.DB_PAKET.' character set utf8mb4 collate utf8mb4_unicode_ci');
    try {
        DB::getDatabaseName() === DB_PAKET || exit("Database paket salah.\n");
        $app->make(Kernel::class)->call('migrate', ['--seed' => true, '--force' => true]);
        $sandi = Str::password(14, true, true, false);
        User::forceCreate(['name' => 'Admin', 'email' => 'admin@payroll.test', 'password' => $sandi, 'role' => 'admin', 'must_change_password' => true]);
        Cadangan::lewatPhp("$keluar/database.sql");
        File::put("$keluar/AKUN ADMIN.txt", "Akun admin pertama Payroll RSS\r\n\r\nEmail : admin@payroll.test\r\nSandi : $sandi\r\n\r\nSandi ini hanya untuk masuk pertama kali. Aplikasi langsung meminta sandi baru.\r\nNama dan email bisa diganti di Pengaturan, Pengguna.\r\nJangan unggah file ini ke hosting.\r\n");
    } finally {
        DB::disconnect();
        $server->exec('drop database if exists '.DB_PAKET);
    }
}
File::copy('hosting/PANDUAN.md', "$keluar/PANDUAN.md");

echo "4/4 Membuat ZIP\n";
// .htaccess dan .user.ini tidak ikut pembaruan, karena cPanel menyimpan pilihan versi PHP di dalamnya.
foreach (['pasang-pertama.zip' => [], 'pembaruan.zip' => ['.htaccess', 'public/.htaccess', 'public/.user.ini']] as $nama => $lewati) {
    File::delete("$keluar/$nama");
    $zip = new ZipArchive;
    $zip->open("$keluar/$nama", ZipArchive::CREATE) === true || exit("ZIP tidak bisa dibuat.\n");
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($kerja, FilesystemIterator::SKIP_DOTS)) as $f) {
        $isi = str_replace('\\', '/', substr($f->getPathname(), strlen($kerja) + 1));
        if (! in_array($isi, $lewati, true)) {
            $zip->addFile($f->getPathname(), $isi);
        }
    }
    $zip->close() || exit("ZIP tidak bisa dibuat.\n");
}
File::deleteDirectory($kerja);
echo "\nSelesai. Buka folder paket-hosting dan ikuti PANDUAN.md.\n";
