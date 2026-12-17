<?php

namespace App\Support;

use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Lini bisnis aktif di panel admin (dipilih setelah login, disimpan di session, bisa diganti dari topbar).
 * Semua data panel (karyawan, outlet, pembukuan, absensi, jadwal, gaji, stok, dashboard) disaring ke lini ini
 * agar data lini berbeda tidak tercampur. Manajer hanya bisa memilih lini yang diizinkan admin.
 */
final class PanelLine
{
    public const SESSION_KEY = 'panel_line_id';

    /**
     * @return array<int, string> id => nama, lini yang boleh dipilih akun ini
     */
    public static function options(?User $user = null): array
    {
        $user ??= self::user();
        if (! $user) {
            return [];
        }

        return array_filter(BusinessLine::options(), fn ($name, int $id) => $user->canViewBusinessLine($id), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Sudah memilih lini yang masih diizinkan?
     */
    public static function hasSelection(): bool
    {
        $id = (int) session(self::SESSION_KEY);

        return $id > 0 && array_key_exists($id, self::options());
    }

    public static function set(int $id): void
    {
        abort_unless(array_key_exists($id, self::options()), 403);
        session()->put(self::SESSION_KEY, $id);
    }

    /**
     * Id lini aktif. Belum memilih (mis. request Livewire / tes): lini pertama yang diizinkan, atau lini bawaan.
     */
    public static function id(): int
    {
        $id = (int) session(self::SESSION_KEY);
        $user = self::user();
        if ($id > 0 && $user?->canViewBusinessLine($id)) {
            return $id;
        }

        return array_key_first(self::options()) ?? BusinessLine::defaultId();
    }

    public static function current(): BusinessLine
    {
        return BusinessLine::query()->find(self::id()) ?? BusinessLine::default();
    }

    /**
     * Lini aktif hanya memakai jumlah barang bulat (Tiada Tara): isian stok di panel tanpa desimal.
     */
    public static function wholeQuantities(): bool
    {
        return self::current()->wholeQuantities();
    }

    /**
     * Subquery id outlet lini aktif, untuk whereIn('outlet_id', ...).
     */
    public static function outletIds(): Builder
    {
        return Outlet::query()->select('id')->forLine(self::id());
    }

    /**
     * Subquery id karyawan lini aktif, untuk whereIn('employee_id', ...).
     */
    public static function employeeIds(): Builder
    {
        return Employee::query()->select('id')->forLine(self::id());
    }

    private static function user(): ?User
    {
        $user = Auth::guard('web')->user();

        return $user instanceof User ? $user : null;
    }
}
