<?php

namespace App\Support;

use App\Models\Payout;
use App\Models\Payroll;
use App\Models\Proof;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/** Menandai sudah dibayar selalu harus disertai bukti transfer. */
class BuktiTransfer
{
    public static function bayar(Request $r, Payroll|Payout $p): void
    {
        $d = $r->validate([
            'paid_date' => 'required|date|before_or_equal:today',
            'files' => 'required|array|min:1|max:10',
            'files.*' => 'required|file|mimes:pdf,jpg,jpeg,png|extensions:pdf,jpg,jpeg,png|max:10240',
        ], ['files.required' => 'Bukti transfer wajib dilampirkan sebelum ditandai sudah dibayar.', 'paid_date.before_or_equal' => 'Tanggal dibayar tidak boleh setelah hari ini.']);
        DB::transaction(function () use ($r, $p, $d) {
            foreach ($r->file('files') as $f) {
                $p->proofs()->create(['path' => $f->store('bukti-transfer/'.Str::lower(class_basename($p))."-{$p->id}", 'local'), 'name' => mb_substr($f->getClientOriginalName(), 0, 150), 'size' => $f->getSize(), 'user_id' => $r->user()->id]);
            }
            $p->update(['status' => 'dibayar', 'paid_date' => $d['paid_date'], 'paid_by' => $r->user()->id]);
        });
    }

    /** Satu file diunduh langsung; lebih dari satu dijadikan satu file ZIP. */
    public static function unduh(Payroll|Payout $p, string $nama)
    {
        $files = $p->proofs()->orderBy('id')->get()->filter(fn (Proof $f) => Storage::disk('local')->exists($f->path))->values();
        abort_if($files->isEmpty(), 404, 'Belum ada bukti transfer.');
        if ($files->count() === 1) {
            return Storage::disk('local')->download($files[0]->path, $files[0]->name);
        }
        $tmp = tempnam(sys_get_temp_dir(), 'bukti');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        foreach ($files as $n => $f) {
            $zip->addFile(Storage::disk('local')->path($f->path), ($n + 1).' '.str_replace(['/', '\\'], '-', $f->name));
        }
        $zip->close();

        return response()->download($tmp, Str::ascii($nama).'.zip')->deleteFileAfterSend();
    }
}
