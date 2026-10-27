<?php

namespace App\Models;

use App\Enums\UserRole;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Akun username/password: admin (panel Filament) dan tablet outlet (form pembukuan,
 * nantinya juga layar QR absensi). Karyawan memakai model Employee.
 */
class User extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'username', 'email', 'password', 'role', 'outlet_id', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'password_is_default' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Password diganti (panel/edit akun) → bukan lagi password bawaan seeder.
        static::saving(function (User $user) {
            if ($user->isDirty('password') && ! $user->isDirty('password_is_default')) {
                $user->password_is_default = false;
            }
        });
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isOutletDevice(): bool
    {
        return $this->role === UserRole::Outlet;
    }

    /**
     * Hanya admin aktif yang boleh membuka panel Filament.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin() && $this->is_active;
    }
}
