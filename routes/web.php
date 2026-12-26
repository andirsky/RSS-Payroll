<?php

use App\Http\Controllers\AbsensiController;
use App\Http\Controllers\BayarController;
use App\Http\Controllers\BerandaController;
use App\Http\Controllers\GajiController;
use App\Http\Controllers\KaryawanController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\MasukController;
use App\Http\Controllers\PengaturanController;
use App\Http\Controllers\PerusahaanController;
use App\Http\Controllers\SlipController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\UsulanController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->controller(MasukController::class)->group(function () {
    Route::get('masuk', 'form')->name('login');
    Route::post('masuk', 'masuk')->middleware('throttle:20,1');
    Route::post('masuk/contoh', 'contoh')->name('masuk.contoh');
    Route::get('lupa-sandi', 'lupa')->name('lupa');
    Route::post('lupa-sandi', 'minta')->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function () {
    Route::post('keluar', [MasukController::class, 'keluar'])->name('keluar');

    Route::middleware('menu')->group(function () {
        Route::get('/', BerandaController::class)->name('beranda');
        Route::get('sandi-baru', [MasukController::class, 'sandi'])->name('sandi.baru');
        Route::post('sandi-baru', [MasukController::class, 'simpanSandi'])->name('sandi.simpan');
    });

    Route::middleware('menu:perusahaan')->controller(PerusahaanController::class)->group(function () {
        Route::get('perusahaan', 'index')->name('perusahaan');
        Route::post('perusahaan', 'store')->name('perusahaan.store');
        Route::get('perusahaan/jenis', 'jenis')->name('jenis');
        Route::post('perusahaan/jenis', 'simpanJenis')->name('jenis.store');
        Route::get('perusahaan/kami', 'kami')->name('kami');
        Route::post('perusahaan/kami', 'simpanKami')->name('kami.store');
        Route::get('perusahaan/{client}/{tab?}', 'show')->whereNumber('client')->name('perusahaan.show');
        Route::post('perusahaan/{client}/profil', 'update')->name('perusahaan.update');
        Route::post('perusahaan/{client}/aturan', 'aturan')->name('perusahaan.aturan');
        Route::post('perusahaan/{client}/pajak', 'pajak')->name('perusahaan.pajak');
        Route::post('perusahaan/{client}/lokasi', 'lokasi')->name('perusahaan.lokasi');
        Route::post('perusahaan/{client}/tarif', 'tarif')->name('perusahaan.tarif');
        Route::post('perusahaan/{client}/aktif', 'aktif')->name('perusahaan.aktif');
    });

    Route::middleware('menu:karyawan')->group(function () {
        Route::controller(KaryawanController::class)->group(function () {
            Route::get('karyawan', 'index')->name('karyawan');
            Route::get('karyawan/tambah', 'create')->name('karyawan.create');
            Route::post('karyawan', 'store')->name('karyawan.store');
            Route::get('karyawan/impor', 'impor')->name('karyawan.impor');
            Route::get('karyawan/impor/templat', 'templat')->name('karyawan.templat');
            Route::post('karyawan/impor', 'periksaImpor')->name('karyawan.periksa');
            Route::post('karyawan/impor/simpan', 'simpanImpor')->name('karyawan.simpan-impor');
            Route::get('karyawan/{employee}/berkas', 'berkas')->whereNumber('employee')->name('karyawan.berkas');
            Route::get('karyawan/{employee}/{tab?}', 'show')->whereNumber('employee')->name('karyawan.show');
            Route::post('karyawan/{employee}/diri', 'diri')->name('karyawan.diri');
            Route::post('karyawan/{employee}/bank', 'bank')->name('karyawan.bank');
            Route::post('karyawan/{employee}/berkas', 'unggahBerkas')->name('karyawan.berkas.simpan');
            Route::post('karyawan/{employee}/gaji', 'gaji')->name('karyawan.gaji');
            Route::post('karyawan/{employee}/keluar', 'keluar')->name('karyawan.keluar');
        });
        Route::get('usulan-karyawan', [UsulanController::class, 'daftar'])->name('usulan.daftar');
        Route::post('usulan-karyawan/{proposal}/selesai', [UsulanController::class, 'selesai'])->name('usulan.selesai');
        Route::post('usulan-karyawan/{proposal}/kembali', [UsulanController::class, 'kembali'])->name('usulan.kembali');
    });

    Route::middleware('menu:usulan')->controller(UsulanController::class)->group(function () {
        Route::get('usulan', 'index')->name('usulan');
        Route::get('usulan/ajukan', 'create')->name('usulan.create');
        Route::post('usulan', 'store')->name('usulan.store');
    });

    Route::middleware('menu:absensi')->controller(AbsensiController::class)->group(function () {
        Route::get('absensi', 'index')->name('absensi');
        Route::post('absensi', 'store')->name('absensi.store');
        Route::get('absensi/{payroll}', 'show')->whereNumber('payroll')->name('absensi.buka');
        Route::post('absensi/{payroll}/simpan', 'simpan')->name('absensi.simpan');
        Route::post('absensi/{payroll}/kirim', 'kirim')->name('absensi.kirim');
        Route::post('absensi/{payroll}/kembalikan', 'kembalikan')->name('absensi.kembalikan');
        Route::get('absensi/{payroll}/templat', 'templat')->name('absensi.templat');
        Route::post('absensi/{payroll}/excel', 'periksaExcel')->name('absensi.excel');
        Route::post('absensi/{payroll}/excel/pakai', 'pakaiExcel')->name('absensi.pakai');
        Route::get('absensi/{payroll}/bukti', 'bukti')->name('absensi.bukti');
        Route::post('absensi/{payroll}/bukti', 'unggah')->name('absensi.unggah');
        Route::get('bukti/{evidence}', 'lihat')->name('bukti.lihat');
        Route::delete('bukti/{evidence}', 'hapus')->name('bukti.hapus');
    });

    Route::middleware('menu:gaji')->group(function () {
        Route::controller(GajiController::class)->group(function () {
            Route::get('gaji', 'index')->name('gaji');
            Route::post('gaji/mulai', 'mulai')->name('gaji.mulai');
            Route::get('gaji/{payroll}/data', 'data')->name('gaji.data');
            Route::get('gaji/{payroll}/lihat/{apa}', 'lihat')->name('gaji.lihat');
            Route::post('gaji/{payroll}/hitung', 'hitung')->name('gaji.hitung');
            Route::get('gaji/{payroll}/hitungan', 'hitungan')->name('gaji.hitungan');
            Route::get('gaji/{payroll}/banding', 'banding')->name('gaji.banding');
            Route::get('gaji/rincian/{item}', 'rincian')->name('gaji.rincian');
            Route::post('gaji/rincian/{item}', 'simpanRincian')->name('gaji.rincian.simpan');
            Route::post('gaji/{payroll}/lanjut', 'lanjut')->name('gaji.lanjut');
        });
        Route::controller(TransferController::class)->group(function () {
            Route::get('transfer', 'index')->name('transfer');
            Route::get('transfer/{payroll}', 'show')->whereNumber('payroll')->name('transfer.buka');
            Route::get('transfer/{payroll}/file/{bank}', 'file')->name('transfer.file');
            Route::get('transfer/{payroll}/isi/{bank}', 'isi')->name('transfer.isi');
            Route::post('transfer/{payroll}/dibayar', 'dibayar')->name('transfer.dibayar');
            Route::post('transfer/{payroll}/buka-kunci', 'bukaKunci')->name('transfer.buka-kunci');
            Route::get('transfer/{payroll}/bukti', 'bukti')->name('transfer.bukti');
        });
        Route::controller(SlipController::class)->group(function () {
            Route::get('slip', 'index')->name('slip');
            Route::get('slip/{payroll}', 'show')->whereNumber('payroll')->name('slip.buka');
            Route::get('slip/{payroll}/semua', 'semua')->name('slip.semua');
            Route::get('slip/{payroll}/pdf/{item}', 'pdf')->name('slip.pdf');
        });
        Route::get('laporan/{tab?}', LaporanController::class)->name('laporan');
        Route::controller(BayarController::class)->group(function () {
            Route::get('thr', 'thr')->name('thr');
            Route::get('kompensasi', 'kompensasi')->name('kompensasi');
            Route::post('bayar/{type}', 'store')->whereIn('type', ['thr', 'kompensasi'])->name('bayar.store');
            Route::get('bayar/{payout}', 'show')->whereNumber('payout')->name('bayar.buka');
            Route::post('bayar/{payout}/simpan', 'simpan')->name('bayar.simpan');
            Route::post('bayar/{payout}/hitung', 'hitung')->name('bayar.hitung');
            Route::delete('bayar/{payout}', 'hapus')->name('bayar.hapus');
            Route::get('bayar/{payout}/transfer', 'transfer')->name('bayar.transfer');
            Route::get('bayar/{payout}/file/{bank}', 'file')->name('bayar.file');
            Route::post('bayar/{payout}/dibayar', 'dibayar')->name('bayar.dibayar');
            Route::get('bayar/{payout}/bukti', 'bukti')->name('bayar.bukti');
            Route::get('bayar/{payout}/slip', 'slip')->name('bayar.slip');
        });
    });

    Route::middleware('menu:pengaturan')->controller(PengaturanController::class)->prefix('pengaturan')->group(function () {
        Route::get('pengguna', 'pengguna')->name('pengguna');
        Route::post('pengguna', 'simpanPengguna')->name('pengguna.simpan');
        Route::post('pengguna/{user}/sandi', 'sandi')->name('pengguna.sandi');
        Route::post('pengguna/{user}/aktif', 'aktif')->name('pengguna.aktif');
        Route::get('hak-akses', 'akses')->name('akses');
        Route::get('pajak', 'pajak')->name('pajak');
        Route::post('pajak', 'simpanPajak')->name('pajak.simpan');
        Route::get('bpjs', 'bpjs')->name('bpjs');
        Route::post('bpjs', 'simpanBpjs')->name('bpjs.simpan');
        Route::get('catatan', 'catatan')->name('catatan');
        Route::get('cadangan', 'cadangan')->name('cadangan');
        Route::post('cadangan', 'cadangkan')->name('cadangan.buat');
        Route::get('cadangan/{file}', 'unduhCadangan')->where('file', '[0-9A-Za-z_\-]+\.(sql|sqlite)')->name('cadangan.unduh');
    });
});
