<?php

namespace App\Policies;

use App\Models\User;

/**
 * Komentar pembukuan: owner & manajer boleh membaca dan menulis.
 * Komentar tidak bisa diubah atau dihapus agar jejak krosscek tetap utuh.
 */
class BookkeepingCommentPolicy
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
        return $user->canViewPanel() && $user->is_active;
    }

    public function update(User $user): bool
    {
        return false;
    }

    public function delete(User $user): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }
}
