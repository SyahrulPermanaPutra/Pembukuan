<?php

namespace App\Models;

use App\Enums\UserRole;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\ValidationException;

/**
 * Akun username/password untuk admin / owner dan manajer (panel Filament).
 * Karyawan memakai model Employee (kode + PIN).
 */
class User extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'username', 'email', 'password', 'role', 'is_active'];

    /** @var array<string, mixed> */
    protected $attributes = ['role' => 'admin'];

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

        // Harus selalu tersisa minimal satu admin aktif, agar panel tidak terkunci untuk semua orang.
        static::updating(function (User $user) {
            $wasActiveAdmin = $user->getOriginal('role') === UserRole::Admin && $user->getOriginal('is_active');
            if ($wasActiveAdmin && ! ($user->isAdmin() && $user->is_active)) {
                $user->ensureAnotherActiveAdmin();
            }
        });
        static::deleting(function (User $user) {
            if ($user->getOriginal('role') === UserRole::Admin && $user->getOriginal('is_active')) {
                $user->ensureAnotherActiveAdmin();
            }
        });
    }

    /**
     * @throws ValidationException bila akun ini admin aktif terakhir
     */
    private function ensureAnotherActiveAdmin(): void
    {
        $others = static::query()->whereKeyNot($this->getKey())
            ->where('role', UserRole::Admin)->where('is_active', true)->exists();
        if (! $others) {
            throw ValidationException::withMessages(['data.role' => 'Harus ada minimal satu admin aktif. Buat atau aktifkan admin lain dulu.']);
        }
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isManager(): bool
    {
        return $this->role === UserRole::Manager;
    }

    /**
     * Admin / owner (akses penuh) atau manajer (lihat saja).
     */
    public function canViewPanel(): bool
    {
        return $this->isAdmin() || $this->isManager();
    }

    /**
     * Hanya admin / manajer aktif yang boleh membuka panel Filament.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->canViewPanel() && $this->is_active;
    }
}
