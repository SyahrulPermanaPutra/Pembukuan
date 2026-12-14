<?php

namespace App\Policies;

use App\Models\BonusTier;
use App\Models\User;

/**
 * Bonus omset: tingkat "Semua outlet" berlaku ke semua lini, jadi hanya admin / owner yang mengubahnya.
 * Manajer mengatur tingkat milik outlet tertentu.
 */
class BonusTierPolicy extends PanelRecordPolicy
{
    public function update(User $user, ?BonusTier $tier = null): bool
    {
        return $user->isAdmin() || ($this->canWrite($user) && $tier?->outlet_id !== null);
    }

    public function delete(User $user, ?BonusTier $tier = null): bool
    {
        return $this->update($user, $tier);
    }
}
