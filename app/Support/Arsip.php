<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use ZipArchive;

/** Satu file RAR berisi banyak file. Komputer tanpa WinRAR mendapat ZIP. */
class Arsip
{
    private const RAR = ['C:\Program Files\WinRAR\Rar.exe', 'C:\Program Files (x86)\WinRAR\Rar.exe', '/usr/bin/rar', '/usr/local/bin/rar'];

    public static function rar(): ?string
    {
        return ! function_exists('proc_open') ? null : collect(self::RAR)->first(fn ($f) => @is_file($f));
    }

    /** @param iterable<string, \Closure(): string> $files nama file => pembuat isinya */
    public static function unduh(string $nama, iterable $files)
    {
        set_time_limit(300);
        $dir = storage_path('app/private/sementara/'.Str::random(24));
        File::ensureDirectoryExists("$dir/isi");
        try {
            $n = 0;
            foreach ($files as $f => $isi) {
                File::put("$dir/isi/$f", $isi());
                $n++;
            }
            abort_if($n === 0, 404, 'Tidak ada slip untuk diunduh.');
            $rar = self::rar();
            $tipe = $rar ? 'rar' : 'zip';
            $hasil = storage_path('app/private/sementara/'.Str::random(24).".$tipe");
            if ($rar) {
                (new Process([$rar, 'a', '-ep', '-m1', '-idq', '-y', '-cfg-', $hasil, $dir.DIRECTORY_SEPARATOR.'isi'.DIRECTORY_SEPARATOR.'*'], null, null, null, 240))->mustRun();
            } else {
                $z = new ZipArchive;
                $z->open($hasil, ZipArchive::CREATE);
                foreach (File::files("$dir/isi") as $f) {
                    $z->addFile($f->getPathname(), $f->getFilename());
                }
                $z->close();
            }
        } finally {
            File::deleteDirectory($dir);
        }

        return response()->download($hasil, preg_replace('/[^\w .\-]+/', ' ', Str::ascii($nama)).".$tipe", ['Content-Type' => $rar ? 'application/vnd.rar' : 'application/zip'])->deleteFileAfterSend();
    }
}
