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
        $c = DB::connection()->getConfig();
        $nama = 'payroll_'.now()->format('Y-m-d_His').'.sql';
        $file = self::folder().DIRECTORY_SEPARATOR.$nama;
        $program = ($c['bin'] ?? '') ? rtrim($c['bin'], '\\/').DIRECTORY_SEPARATOR.'mysqldump' : 'mysqldump';
        // Tanpa SystemRoot, mysqldump di Windows tidak bisa tersambung.
        $h = Process::timeout(300)->env(['MYSQL_PWD' => (string) $c['password'], 'SystemRoot' => getenv('SystemRoot') ?: 'C:\\Windows'])->run([$program, '--host='.$c['host'], '--port='.$c['port'], '--user='.$c['username'],
            '--single-transaction', '--no-tablespaces', '--default-character-set=utf8mb4', '--result-file='.$file, $c['database']]);
        if ($h->failed()) {
            File::delete($file); // jangan sampai salinan yang terpotong dikira utuh
            throw new \RuntimeException('Cadangan gagal dibuat: '.trim($h->errorOutput()));
        }
        self::daftar()->filter(fn ($f) => str_starts_with($f->getFilename(), 'payroll_'))->slice(30)->each(fn ($f) => File::delete($f->getPathname()));

        return $nama;
    }

    public static function harian(): void
    {
        if (! app()->runningUnitTests() && ! self::daftar()->contains(fn ($f) => str_starts_with($f->getFilename(), 'payroll_'.now()->format('Y-m-d')) && $f->getExtension() === 'sql')) {
            rescue(fn () => self::buat());
        }
    }
}
