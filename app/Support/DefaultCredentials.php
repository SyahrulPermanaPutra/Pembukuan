<?php

namespace App\Support;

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
     * @return Collection<int, Employee>
     */
    public static function employees(): Collection
    {
        return Employee::query()->active()->where('pin_is_default', true)
            ->orderBy('code')->get(['id', 'code']);
    }
}
