<?php

namespace App\Policies;

use App\Models\User;

/**
 * Data yang hanya boleh diubah admin / owner; manajer hanya melihat:
 * pembukuan (manajer cukup krosscek), akun login (mencegah manajer menaikkan aksesnya sendiri),
 * potongan telat (berlaku ke semua lini), log, dan edit stok PIC.
 */
class OwnerRecordPolicy extends PanelRecordPolicy
{
    protected function canWrite(User $user): bool
    {
        return $user->isAdmin();
    }
}
