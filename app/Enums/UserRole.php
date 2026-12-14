<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Peran akun login berbasis username/password (tabel users):
 *  - Admin   : owner, akses penuh panel.
 *  - Manager : bisa mengubah seperti owner di halaman & lini yang dicentang admin, kecuali pembukuan (hanya krosscek)
 *              dan akun login (hanya melihat).
 * Karyawan TIDAK memakai tabel ini: mereka login dengan kode + PIN (guard "employee").
 */
enum UserRole: string implements HasLabel
{
    case Admin = 'admin';

    case Manager = 'manager';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin / Owner',
            self::Manager => 'Manajer',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }
}
