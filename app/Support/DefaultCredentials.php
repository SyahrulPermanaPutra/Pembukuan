<?php

namespace App\Support;

use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Akun yang masih memakai password/PIN bawaan seeder (config/seed.php).
 * Dipakai peringatan di panel admin dan portal karyawan supaya tidak terlupa diganti.
 */
final class DefaultCredentials
{
    /**
     * @return Collection<int, User>
     */
    public static function users(): Collection
    {
        return User::query()->where('is_active', true)->where('password_is_default', true)
            ->orderBy('username')->get(['id', 'username', 'role']);
    }

    /**
     * @param  BusinessLine|int|null  $line  null = semua lini; panel memakai lini aktif (PanelLine)
     * @return Collection<int, Employee>
     */
    public static function employees(BusinessLine|int|null $line = null): Collection
    {
        return Employee::query()->active()->where('pin_is_default', true)
            ->when($line !== null, fn ($q) => $q->forLine($line))
            ->orderBy('code')->get(['id', 'code']);
    }
}
