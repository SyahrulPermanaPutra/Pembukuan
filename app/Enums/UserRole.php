<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Peran akun login berbasis username/password (tabel users).
 * Karyawan TIDAK memakai tabel ini: mereka login dengan kode + PIN (guard "employee").
 */
enum UserRole: string implements HasLabel
{
    case Admin = 'admin';
    case Outlet = 'outlet';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin / Owner',
            self::Outlet => 'Tablet Outlet',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }
}
