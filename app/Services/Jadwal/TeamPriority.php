<?php

namespace App\Services\Jadwal;

use App\Models\Employee;

/**
 * Prioritas penempatan karyawan ke outlet — dipakai generator maupun pencari pengganti.
 */
final class TeamPriority
{
    public const OWN_TEAM = 1;

    public const SECONDARY = 2;

    public const BACKUP = 3;

    public const OTHER_TEAM = 4;

    /**
     * null = belum dipetakan ke tim mana pun & bukan backup (tidak boleh ditempatkan).
     */
    public static function for(Employee $employee, int $outletId): ?int
    {
        if ($employee->is_backup) {
            return self::BACKUP;
        }
        if ($employee->team_outlet_id === null && $employee->secondary_outlet_id === null) {
            return null;
        }

        return match ($outletId) {
            $employee->team_outlet_id => self::OWN_TEAM,
            $employee->secondary_outlet_id => self::SECONDARY,
            default => self::OTHER_TEAM,
        };
    }
}
