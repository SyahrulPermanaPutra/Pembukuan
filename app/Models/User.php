<?php

namespace App\Models;

use App\Enums\UserRole;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Akun username/password untuk admin / owner (panel Filament).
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
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /**
     * Hanya admin aktif yang boleh membuka panel Filament.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin() && $this->is_active;
    }
}
