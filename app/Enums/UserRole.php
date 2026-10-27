<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Peran akun login berbasis username/password (tabel users). Saat ini hanya admin / owner;
 * enum dipertahankan supaya peran lain (mis. supervisor) bisa ditambah tanpa migrasi.
 * Karyawan TIDAK memakai tabel ini: mereka login dengan kode + PIN (guard "employee").
 */
enum UserRole: string implements HasLabel
{
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin / Owner',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }
}
