<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\Proposal;
use App\Support\Penempatan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Operasional mengajukan perubahan karyawan, HR melengkapi atau mengembalikannya. */
class UsulanController extends Controller
{
    /** Daftar karyawan untuk operasional: tanpa gaji, NIK, dan rekening. */
    public function index(Request $r)
    {
        $f = ['cari' => trim((string) $r->query('cari')), 'perusahaan' => trim((string) $r->query('perusahaan'))];
        $rows = Employee::active()->select(['id', 'number', 'name', 'client_id', 'location_id', 'job_type_id', 'join_date', 'leave_date'])->with('client:id,name', 'location:id,name', 'jobType:id,name')
            ->when($r->user()->clientIds(), fn ($q, $i) => $q->whereIn('client_id', $i))
            ->when($f['cari'], fn ($q, $c) => $q->where(fn ($w) => $w->where('name', 'like', "%$c%")->orWhere('number', 'like', "%$c%")))
            ->when($f['perusahaan'], fn ($q, $n) => $q->whereRelation('client', 'name', 'like', "%$n%"))
            ->orderBy('number')->paginate(20)->withQueryString();

        return view('karyawan.operasional', compact('rows', 'f'));
    }

    public function create(Request $r)
    {
        $ids = $r->user()->clientIds();

        return view('karyawan.ajukan', ['tempat' => Penempatan::data(false, $ids), 'orang' => Employee::active()->when($ids, fn ($q) => $q->whereIn('client_id', $ids))->with('client:id,name')->orderBy('name')->get(['id', 'number', 'name', 'client_id'])]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['type' => 'required|in:baru,keluar,pindah', 'effective_date' => 'required|date', 'note' => 'nullable|string|max:500', 'phone' => 'nullable|string|max:30',
            'name' => 'required_if:type,baru|nullable|string|max:120', 'orang' => 'required_unless:type,baru|nullable|string', 'client_id' => 'required_unless:type,keluar|nullable|exists:clients,id',
            'location_id' => 'required_unless:type,keluar|nullable|exists:locations,id', 'job_type_id' => 'required_unless:type,keluar|nullable|exists:job_types,id'], ['required_unless' => ':attribute wajib diisi.']);
        if ($d['type'] !== 'baru') {
            $e = Employee::where('number', trim(explode(' ', $d['orang'])[0]))->first();
            if (! $e) {
                throw ValidationException::withMessages(['orang' => 'Pilih karyawan dari daftar.']);
            }
            $this->bolehKlien($r, $e->client_id);
            $d['employee_id'] = $e->id;
            $d['name'] = $e->name;
            if ($d['type'] === 'keluar') {
                $d = ['client_id' => $e->client_id, 'location_id' => $e->location_id, 'job_type_id' => $e->job_type_id] + $d;
            }
        }
        $this->bolehKlien($r, (int) $d['client_id']);
        KaryawanController::periksaTempat($d);
        unset($d['orang']);
        $p = Proposal::create($d + ['user_id' => $r->user()->id]);
        ActivityLog::record('Data Karyawan', 'Mengajukan '.mb_strtolower(Proposal::TYPES[$p->type])." {$p->name}");

        return redirect()->route('beranda')->with('pesan', 'Pengajuan terkirim ke HR.');
    }

    public function daftar(Request $r)
    {
        $k = $r->query('keadaan', 'menunggu');

        return view('karyawan.usulan', ['k' => $k, 'ubah' => $r->user()->editsMaster(), 'menunggu' => Proposal::where('status', 'menunggu')->count(),
            'rows' => Proposal::with('client', 'location', 'jobType', 'user', 'employee.location')->when($k !== '', fn ($q) => $q->where('status', $k))->latest()->paginate(20)->withQueryString()]);
    }

    /** Karyawan baru diselesaikan lewat formulir tambah karyawan; di sini hanya keluar dan pindah. */
    public function selesai(Request $r, Proposal $proposal)
    {
        abort_unless($r->user()->editsMaster(), 403);
        abort_unless($proposal->status === 'menunggu' && $proposal->type !== 'baru' && $proposal->employee, 409);
        DB::transaction(function () use ($proposal) {
            $proposal->type === 'keluar'
                ? $proposal->employee->update(['leave_date' => $proposal->effective_date, 'leave_reason' => $proposal->note ?: 'Diajukan operasional'])
                : $proposal->employee->update($proposal->only(['client_id', 'location_id', 'job_type_id']));
            $proposal->update(['status' => 'selesai']);
        });
        ActivityLog::record('Data Karyawan', 'Menerima usulan '.mb_strtolower(Proposal::TYPES[$proposal->type])." {$proposal->name}");

        return back()->with('pesan', 'Usulan diterima dan data karyawan sudah berubah.');
    }

    public function kembali(Request $r, Proposal $proposal)
    {
        abort_unless($r->user()->editsMaster(), 403);
        abort_unless($proposal->status === 'menunggu', 409);
        $d = $r->validate(['reason' => 'required|string|max:500']);
        $proposal->update(['status' => 'dikembalikan', 'return_reason' => $d['reason']]);
        ActivityLog::record('Data Karyawan', "Mengembalikan usulan {$proposal->name}");

        return redirect()->route('usulan.daftar')->with('pesan', 'Usulan dikembalikan ke '.$proposal->user->name.'.');
    }
}
