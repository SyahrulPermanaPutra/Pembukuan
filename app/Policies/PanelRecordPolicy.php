<?php

namespace App\Policies;

use App\Models\User;

/**
 * Policy bersama untuk semua model di panel admin (didaftarkan di AppServiceProvider).
 * Admin / owner dan manajer boleh mengubah data; halaman yang bisa dibuka manajer dibatasi lewat ManagerPageAccess.
 * Model yang hanya boleh diubah owner memakai OwnerRecordPolicy.
 *
 * Filament menganggap ability yang tidak punya method di policy sebagai "boleh",
 * jadi setiap ability tulis yang dipakai Filament harus ditulis eksplisit di sini.
 */
class PanelRecordPolicy
{
    protected function canWrite(User $user): bool
    {
        return $user->canViewPanel();
    }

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
        return $this->canWrite($user);
    }

    public function update(User $user): bool
    {
        return $this->canWrite($user);
    }

    public function delete(User $user): bool
    {
        return $this->canWrite($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->canWrite($user);
    }

    public function restore(User $user): bool
    {
        return $this->canWrite($user);
    }

    public function restoreAny(User $user): bool
    {
        return $this->canWrite($user);
    }

    public function forceDelete(User $user): bool
    {
        return $this->canWrite($user);
    }

    public function forceDeleteAny(User $user): bool
    {
        return $this->canWrite($user);
    }

    public function replicate(User $user): bool
    {
        return $this->canWrite($user);
    }

    public function reorder(User $user): bool
    {
        return $this->canWrite($user);
    }

    public function attach(User $user): bool
    {
        return $this->canWrite($user);
    }

    public function attachAny(User $user): bool
    {
        return $this->canWrite($user);
    }

    public function detach(User $user): bool
    {
        return $this->canWrite($user);
    }

    public function detachAny(User $user): bool
    {
        return $this->canWrite($user);
    }

    public function associate(User $user): bool
    {
        return $this->canWrite($user);
    }

    public function associateAny(User $user): bool
    {
        return $this->canWrite($user);
    }

    public function dissociate(User $user): bool
    {
        return $this->canWrite($user);
    }

    public function dissociateAny(User $user): bool
    {
        return $this->canWrite($user);
    }
}
