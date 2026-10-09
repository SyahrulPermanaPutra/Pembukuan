<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// Setelah Filament dipasang: tambahkan "implements \Filament\Models\Contracts\FilamentUser"
class User extends Authenticatable  implements \Filament\Models\Contracts\FilamentUser
{
    use Notifiable;

    protected $fillable = ['name', 'username', 'email', 'password', 'role', 'outlet_id', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password'  => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    // Dipakai Filament: hanya admin aktif yang boleh membuka panel
    public function canAccessPanel(\Filament\Panel $panel): bool
    {
        return $this->isAdmin() && $this->is_active;
    }
}
