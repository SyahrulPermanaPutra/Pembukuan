<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Hak tulis di panel admin. Manajer bisa membuka semua halaman (lihat saja), tetapi
 * semua aksi yang mengubah data (simpan, setujui, toggle, generate, dll.) hanya untuk admin / owner.
 */
final class PanelAccess
{
    public static function canWrite(): bool
    {
        $user = Auth::guard('web')->user();

        return $user instanceof User && $user->isAdmin();
    }

    public static function isReadOnly(): bool
    {
        return ! self::canWrite();
    }
}
