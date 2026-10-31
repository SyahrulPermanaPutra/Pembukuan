<?php

namespace App\Policies;

use App\Models\User;

/**
 * Policy bersama untuk semua model di panel admin (didaftarkan di AppServiceProvider).
 * Admin / owner boleh semuanya; manajer hanya boleh melihat.
 *
 * Filament menganggap ability yang tidak punya method di policy sebagai "boleh",
 * jadi setiap ability tulis yang dipakai Filament harus ditulis eksplisit di sini.
 */
class PanelRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canViewPanel();
    }

    public function view(User $user): bool
    {
        return $user->canViewPanel();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user): bool
    {
        return $user->isAdmin();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function restore(User $user): bool
    {
        return $user->isAdmin();
    }

    public function restoreAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function forceDelete(User $user): bool
    {
        return $user->isAdmin();
    }

    public function forceDeleteAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function replicate(User $user): bool
    {
        return $user->isAdmin();
    }

    public function reorder(User $user): bool
    {
        return $user->isAdmin();
    }

    public function attach(User $user): bool
    {
        return $user->isAdmin();
    }

    public function attachAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function detach(User $user): bool
    {
        return $user->isAdmin();
    }

    public function detachAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function associate(User $user): bool
    {
        return $user->isAdmin();
    }

    public function associateAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function dissociate(User $user): bool
    {
        return $user->isAdmin();
    }

    public function dissociateAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
