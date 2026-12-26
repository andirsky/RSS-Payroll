<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\PtkpRate;
use App\Models\Setting;
use App\Models\TerRate;
use App\Models\User;
use App\Services\Cadangan;
use App\Support\Tabel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PengaturanController extends Controller
{
    public const TAB = ['Pengguna' => 'pengguna', 'Hak akses' => 'akses', 'Pajak PPh 21' => 'pajak', 'BPJS' => 'bpjs', 'Catatan aktivitas' => 'catatan', 'Cadangan data' => 'cadangan'];

    public function pengguna()
    {
        return view('atur.pengguna', ['rows' => User::with('clients')->orderBy('name')->get(), 'klien' => Client::where('is_active', true)->orderBy('name')->get()]);
    }

    public function simpanPengguna(Request $r)
    {
        $u = $r->integer('id') ? User::findOrFail($r->integer('id')) : new User;
        $d = $r->validate(['name' => 'required|string|max:80', 'email' => ['required', 'email', 'max:120', Rule::unique('users')->ignore($u->id)], 'role' => ['required', Rule::in(array_keys(User::ROLES))], 'klien' => 'array', 'klien.*' => 'exists:clients,id']);
        if ($u->exists && $u->is($r->user()) && $d['role'] !== 'admin') {
            throw ValidationException::withMessages(['role' => 'Anda tidak bisa mengubah peran akun sendiri.']);
        }
        $sandi = null;
        DB::transaction(function () use ($u, $d, &$sandi) {
            $u->fill(collect($d)->only(['name', 'email', 'role'])->all());
            if (! $u->exists) {
                $u->fill(['password' => $sandi = self::sandiSementara(), 'must_change_password' => true]);
            }
            $u->save();
            $u->clients()->sync($d['role'] === 'operasional' ? ($d['klien'] ?? []) : []);
        });
        ActivityLog::record('Pengaturan', "Menyimpan pengguna {$u->name}");

        return $sandi ? back()->with(['sandi' => $sandi, 'untuk' => $u->name]) : back()->with('pesan', 'Pengguna tersimpan.');
    }

    private static function sandiSementara(): string
    {
        return Str::password(8, true, true, false).random_int(10, 99);
    }

    public function sandi(User $user)
    {
        $sandi = self::sandiSementara();
        $user->forceFill(['password' => $sandi, 'must_change_password' => true, 'reset_requested_at' => null, 'remember_token' => Str::random(60)])->save();
        ActivityLog::record('Pengaturan', "Memberi sandi sementara untuk {$user->name}");

        return back()->with(['sandi' => $sandi, 'untuk' => $user->name]);
    }

    public function aktif(Request $r, User $user)
    {
        if ($user->is($r->user())) {
            return back()->with('gagal', 'Akun sendiri tidak bisa dinonaktifkan.');
        }
        $user->update(['is_active' => ! $user->is_active]);
        ActivityLog::record('Pengaturan', ($user->is_active ? 'Mengaktifkan ' : 'Menonaktifkan ')."pengguna {$user->name}");

        return back()->with('pesan', $user->is_active ? 'Pengguna aktif lagi.' : 'Pengguna dinonaktifkan.');
    }

    public function akses()
    {
        return view('atur.akses');
    }

    public function pajak(Request $r)
    {
        $k = in_array($r->query('kategori'), ['A', 'B', 'C'], true) ? $r->query('kategori') : 'A';

        return view('atur.pajak', ['k' => $k, 'ter' => TerRate::where('category', $k)->orderBy('min_income')->get(), 'ptkp' => PtkpRate::orderBy('amount')->orderBy('status')->get(), 's' => fn ($x) => Setting::get($x)]);
    }

    public function simpanPajak(Request $r)
    {
        $r->merge(['ptkp' => array_map(fn ($v) => bersih($v), (array) $r->input('ptkp')), 'ter' => array_map(fn ($v) => str_replace(',', '.', (string) $v), (array) $r->input('ter')), 'biaya_jabatan_max_monthly' => bersih($r->input('biaya_jabatan_max_monthly')), 'biaya_jabatan_rate' => str_replace(',', '.', (string) $r->input('biaya_jabatan_rate'))]);
        $d = $r->validate(['ptkp.*' => 'integer|min:1', 'ter.*' => 'numeric|between:0,50', 'biaya_jabatan_max_monthly' => 'required|integer', 'biaya_jabatan_rate' => 'required|numeric|between:0,20']);
        DB::transaction(function () use ($d) {
            foreach ($d['ptkp'] ?? [] as $id => $v) {
                PtkpRate::whereKey($id)->update(['amount' => $v]);
            }
            foreach ($d['ter'] ?? [] as $id => $v) {
                TerRate::whereKey($id)->update(['rate' => $v]);
            }
            Setting::put('biaya_jabatan_max_monthly', $d['biaya_jabatan_max_monthly']);
            Setting::put('biaya_jabatan_rate', $d['biaya_jabatan_rate']);
        });
        ActivityLog::record('Pengaturan', 'Mengubah tarif PPh 21');

        return back()->with('pesan', 'Tarif pajak tersimpan dan dipakai pada hitungan berikutnya.');
    }

    public function bpjs()
    {
        return view('atur.bpjs', ['jp' => Setting::get('jp_wage_cap'), 'kes' => Setting::get('kes_wage_cap')]);
    }

    public function simpanBpjs(Request $r)
    {
        $this->rupiah($r, ['jp_wage_cap', 'kes_wage_cap']);
        foreach ($r->validate(['jp_wage_cap' => 'required|integer|min:1000000', 'kes_wage_cap' => 'required|integer|min:1000000']) as $k => $v) {
            Setting::put($k, $v);
        }
        ActivityLog::record('Pengaturan', 'Mengubah batas upah BPJS');

        return back()->with('pesan', 'Batas upah BPJS tersimpan.');
    }

    public function catatan(Request $r)
    {
        $f = $this->saringan($r);
        $q = ActivityLog::with('user')->whereBetween('created_at', [$f['dari'].' 00:00:00', $f['sampai'].' 23:59:59'])->when($r->integer('orang'), fn ($q, $u) => $q->where('user_id', $u))->when($r->query('menu'), fn ($q, $m) => $q->where('menu', $m))->latest('id');
        if ($r->has('unduh')) {
            return (new Tabel('Catatan aktivitas', tgl($f['dari']).' sampai '.tgl($f['sampai']), [['Waktu', 'teks'], ['Pengguna', 'teks'], ['Menu', 'teks'], ['Yang dilakukan', 'teks']], $q->get()->map(fn ($l) => [waktu($l->created_at), $l->user?->name, $l->menu, $l->description])->all()))->jawab($r);
        }

        return view('atur.catatan', ['f' => $f, 'rows' => $q->paginate(30)->withQueryString(), 'orang' => User::orderBy('name')->pluck('name', 'id'), 'menu' => ActivityLog::distinct()->orderBy('menu')->pluck('menu', 'menu')]);
    }

    public function cadangan()
    {
        return view('atur.cadangan', ['rows' => Cadangan::daftar()]);
    }

    public function cadangkan()
    {
        Cadangan::buat();
        ActivityLog::record('Pengaturan', 'Mencadangkan data');

        return back()->with('pesan', 'Data sudah dicadangkan.');
    }

    public function unduhCadangan(string $file)
    {
        abort_unless($f = Cadangan::daftar()->first(fn ($x) => $x->getFilename() === $file), 404);
        ActivityLog::record('Pengaturan', "Mengunduh cadangan data $file");

        return response()->download($f->getPathname());
    }
}
