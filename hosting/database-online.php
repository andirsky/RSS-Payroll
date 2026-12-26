<?php

// Menyiapkan database di hosting dari komputer ini: tabel, tarif pajak, dan admin pertama.
// Dijalankan oleh database-online.ps1. Aman diulang: yang sudah ada tidak ditimpa.

use App\Models\TerRate;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Console\Output\ConsoleOutput;

$akar = dirname(__DIR__);
chdir($akar);
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$isi = [];
foreach (['host', 'port', 'database', 'username', 'password', 'email'] as $k) {
    $isi[$k] = trim((string) getenv('ONLINE_'.strtoupper($k)));
    putenv('ONLINE_'.strtoupper($k));
    if ($isi[$k] === '') {
        exit("Isian $k masih kosong.\n");
    }
}
if (! filter_var($isi['email'], FILTER_VALIDATE_EMAIL)) {
    exit("Alamat email admin tidak benar.\n");
}

// Tujuan ditulis langsung di sini, jadi database kerja dan akun contoh dari .env komputer ini tidak pernah terpakai.
config([
    'payroll.akun_contoh' => false,
    'cache.default' => 'array',
    'database.default' => 'mysql',
    'database.connections' => ['mysql' => array_merge(config('database.connections.mysql'), collect($isi)->except('email')->all(), [
        'url' => null,
        'unix_socket' => '',
        // Sambungan lewat internet harus terenkripsi. Sertifikat Wasmer dibuat sendiri, jadi penerbitnya tidak diperiksa.
        'options' => [PDO::MYSQL_ATTR_SSL_CIPHER => 'DEFAULT', PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false, PDO::ATTR_TIMEOUT => 20],
    ])],
]);
DB::purge('mysql');

try {
    if (! (DB::selectOne("show session status like 'Ssl_cipher'")->Value ?? '')) {
        exit("Dihentikan: sambungan ke database tidak terenkripsi.\n");
    }
    echo 'Tersambung ke '.DB::getDatabaseName().', MySQL '.DB::selectOne('select version() v')->v.", terenkripsi.\n\n";
    if (! Schema::hasTable('migrations') && DB::select('show tables')) {
        exit("Dihentikan: database ini sudah berisi tabel aplikasi lain.\n");
    }

    echo "1/3 Tabel\n";
    if ($kernel->call('migrate', ['--force' => true], new ConsoleOutput) !== 0) {
        exit("Migration gagal.\n");
    }

    echo "2/3 Tarif pajak dan pengaturan awal\n";
    if (TerRate::exists()) {
        echo "    Sudah ada, tidak diubah.\n";
    } else {
        DB::transaction(fn () => $kernel->call('db:seed', ['--force' => true]));
        echo '    Terisi '.TerRate::count()." baris tarif.\n";
    }

    echo "3/3 Admin pertama\n";
    if (User::exists()) {
        echo "    Sudah ada pengguna, admin baru tidak dibuat.\n";
    } else {
        $sandi = Str::password(16, symbols: false);
        User::forceCreate(['name' => 'Admin', 'email' => $isi['email'], 'password' => $sandi, 'role' => 'admin', 'must_change_password' => true]);
        echo "    Email           : {$isi['email']}\n    Sandi sementara : $sandi\n    Catat sekarang. Sandi ini tidak disimpan di mana pun dan harus diganti saat pertama masuk.\n";
    }
    echo "\nSelesai.\n";
} catch (Throwable $e) {
    exit("\nGagal: ".$e->getMessage()."\n");
}
