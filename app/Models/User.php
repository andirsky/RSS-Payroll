<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    public const ROLES = ['admin' => 'Admin', 'keuangan' => 'Keuangan', 'hr' => 'HR', 'operasional' => 'Operasional'];

    /** Menu yang boleh dibuka tiap peran. */
    public const ACCESS = [
        'admin' => ['perusahaan', 'karyawan', 'absensi', 'gaji', 'pengaturan'],
        'keuangan' => ['perusahaan', 'karyawan', 'absensi', 'gaji'],
        'hr' => ['perusahaan', 'karyawan'],
        'operasional' => ['usulan', 'absensi'],
    ];

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_active' => 'boolean', 'must_change_password' => 'boolean', 'reset_requested_at' => 'datetime'];
    }

    public function clients(): BelongsToMany
    {
        return $this->belongsToMany(Client::class);
    }

    public function allowed(string $menu): bool
    {
        return in_array($menu, self::ACCESS[$this->role] ?? [], true);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isOps(): bool
    {
        return $this->role === 'operasional';
    }

    /** Master data hanya diubah HR dan admin; keuangan melihat. */
    public function editsMaster(): bool
    {
        return in_array($this->role, ['admin', 'hr'], true);
    }

    /** Perusahaan yang dipegang operasional; tanpa pilihan berarti semua. null = tidak dibatasi. */
    public function clientIds(): ?array
    {
        if (! $this->isOps()) {
            return null;
        }
        $ids = $this->clients()->pluck('clients.id')->all();

        return $ids ?: null;
    }

    public function canSeeClient(int $clientId): bool
    {
        $ids = $this->clientIds();

        return $ids === null || in_array($clientId, $ids, true);
    }
}
