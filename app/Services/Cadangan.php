<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/** Salinan database MySQL. Dibuat otomatis sekali sehari saat ada yang masuk; 30 salinan terakhir disimpan. */
class Cadangan
{
    public static function folder(): string
    {
        File::ensureDirectoryExists($d = storage_path('app/private/cadangan'));

        return $d;
    }

    /** Salinan .sqlite berasal dari sebelum pindah ke MySQL. */
    public static function daftar()
    {
        return collect(File::files(self::folder()))->filter(fn ($f) => in_array($f->getExtension(), ['sql', 'sqlite'], true))->sortByDesc(fn ($f) => $f->getMTime())->values();
    }

    public static function buat(): string
    {
        $nama = 'payroll_'.now()->format('Y-m-d_His').'.sql';
        $file = self::folder().DIRECTORY_SEPARATOR.$nama;
        try {
            if (! rescue(fn () => self::lewatMysqldump($file), false, false)) {
                self::lewatPhp($file);
            }
        } catch (\Throwable $e) {
            File::delete($file); // jangan sampai salinan yang terpotong dikira utuh
            throw new \RuntimeException('Cadangan gagal dibuat: '.$e->getMessage(), 0, $e);
        }
        self::daftar()->filter(fn ($f) => str_starts_with($f->getFilename(), 'payroll_'))->slice(30)->each(fn ($f) => File::delete($f->getPathname()));

        return $nama;
    }

    /** Mengembalikan false bila mysqldump tidak ada atau dilarang, seperti di banyak hosting bersama. */
    private static function lewatMysqldump(string $file): bool
    {
        if (! function_exists('proc_open')) {
            return false;
        }
        $c = DB::connection()->getConfig();
        $program = ($c['bin'] ?? '') ? rtrim($c['bin'], '\\/').DIRECTORY_SEPARATOR.'mysqldump' : 'mysqldump';
        // Tanpa SystemRoot, mysqldump di Windows tidak bisa tersambung.
        $h = Process::timeout(300)->env(['MYSQL_PWD' => (string) $c['password'], 'SystemRoot' => getenv('SystemRoot') ?: 'C:\\Windows'])->run([$program, '--host='.$c['host'], '--port='.$c['port'], '--user='.$c['username'],
            '--single-transaction', '--no-tablespaces', '--default-character-set=utf8mb4', '--result-file='.$file, $c['database']]);

        return $h->successful();
    }

    /** Salinan tanpa program luar. Hasilnya bisa diimpor lewat phpMyAdmin, ke MySQL maupun MariaDB. */
    public static function lewatPhp(string $file): void
    {
        $h = fopen($file, 'wb') ?: throw new \RuntimeException('File tidak bisa dibuat.');
        $tulis = function (string $s) use ($h) {
            if (fwrite($h, $s) !== strlen($s)) {
                throw new \RuntimeException('File tidak bisa ditulis. Periksa sisa ruang penyimpanan.');
            }
        };
        try {
            $tulis("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n");
            // Satu transaksi, supaya semua tabel berasal dari saat yang sama.
            DB::transaction(function () use ($tulis) {
                foreach (DB::select("show full tables where Table_type = 'BASE TABLE'") as $t) {
                    self::tabel(array_values((array) $t)[0], $tulis);
                }
            });
            $tulis("SET FOREIGN_KEY_CHECKS=1;\n-- Selesai\n");
        } finally {
            fclose($h);
        }
    }

    private static function tabel(string $t, \Closure $tulis): void
    {
        $pdo = DB::connection()->getPdo();
        $buat = ((array) DB::selectOne("show create table `$t`"))['Create Table'];
        $tulis("\nDROP TABLE IF EXISTS `$t`;\n$buat;\n");
        $s = $pdo->query("select * from `$t`", \PDO::FETCH_ASSOC);
        $isi = '';
        $kolom = null;
        foreach ($s as $r) {
            $kolom ??= 'INSERT INTO `'.$t.'` (`'.implode('`,`', array_keys($r)).'`) VALUES'."\n";
            $isi .= ($isi === '' ? $kolom : ",\n").'('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string) $v : $pdo->quote((string) $v)), $r)).')';
            // Perintah pendek, supaya tidak melewati max_allowed_packet di hosting.
            if (strlen($isi) > 500000) {
                $tulis($isi.";\n");
                $isi = '';
            }
        }
        if ($isi !== '') {
            $tulis($isi.";\n");
        }
    }

    public static function harian(): void
    {
        if (! app()->runningUnitTests() && ! self::daftar()->contains(fn ($f) => str_starts_with($f->getFilename(), 'payroll_'.now()->format('Y-m-d')) && $f->getExtension() === 'sql')) {
            rescue(fn () => self::buat());
        }
    }
}
