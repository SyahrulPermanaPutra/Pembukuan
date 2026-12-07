<?php

namespace App\Filament\Concerns;

use App\Support\PanelAccess;

/**
 * Halaman / resource panel yang bisa dibatasi admin per akun manajer (Akun Login -> Akses halaman).
 * Halaman yang tidak diizinkan hilang dari menu dan URL-nya ditolak (403).
 */
trait ManagerPageAccess
{
    public static function canAccess(): bool
    {
        return PanelAccess::canOpen(static::class) && parent::canAccess();
    }
}
