<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Cadangan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class MasukController extends Controller
{
    /** Tombol "masuk sebagai" hanya untuk mencoba di komputer ini dengan akun contoh. */
    public static function bolehContoh(Request $r): bool
    {
        return app()->environment('local') && config('payroll.akun_contoh')
            && in_array($r->ip(), ['127.0.0.1', '::1'], true) && in_array($r->getHost(), ['localhost', '127.0.0.1'], true);
    }

    public function form(Request $r)
    {
        return view('masuk.form', ['contoh' => self::bolehContoh($r)]);
    }

    public function masuk(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required|string']);
        $key = 'masuk|'.mb_strtolower($d['email']).'|'.$r->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.']);
        }
        if (! Auth::attempt($d + ['is_active' => true])) {
            RateLimiter::hit($key);
            throw ValidationException::withMessages(['email' => 'Email atau sandi salah. Periksa lagi, lalu coba masuk.']);
        }
        RateLimiter::clear($key);

        return $this->mulai($r);
    }

    public function contoh(Request $r)
    {
        abort_unless(self::bolehContoh($r), 404);
        $d = $r->validate(['role' => 'required|in:admin,keuangan,hr,operasional']);
        Auth::login(User::where('role', $d['role'])->where('email', 'like', '%@contoh.test')->where('is_active', true)->firstOrFail());

        return $this->mulai($r);
    }

    private function mulai(Request $r)
    {
        $r->session()->regenerate();
        ActivityLog::record('Masuk', 'Masuk ke aplikasi');
        defer(fn () => Cadangan::harian());

        return redirect()->intended(route('beranda'));
    }

    public function keluar(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function lupa()
    {
        return view('masuk.lupa');
    }

    public function minta(Request $r)
    {
        $d = $r->validate(['email' => 'required|email']);
        User::where('email', $d['email'])->where('is_active', true)->update(['reset_requested_at' => now()]);

        // Jawabannya sama walau email tidak terdaftar, supaya orang luar tidak bisa menebak akun.
        return redirect()->route('login')->with('info', 'Permintaan sudah dikirim. Hubungi admin untuk menerima sandi sementara.');
    }

    public function sandi()
    {
        return view('masuk.sandi');
    }

    public function simpanSandi(Request $r)
    {
        $d = $r->validate(['password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()]]);
        $u = $r->user();
        if (Hash::check($d['password'], $u->password)) {
            throw ValidationException::withMessages(['password' => 'Pakai sandi yang berbeda dari sandi sekarang.']);
        }
        $u->forceFill(['password' => $d['password'], 'must_change_password' => false, 'reset_requested_at' => null])->save();
        ActivityLog::record('Masuk', 'Membuat sandi baru');

        return redirect()->route('beranda')->with('pesan', 'Sandi baru tersimpan.');
    }
}
