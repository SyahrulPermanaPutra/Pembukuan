<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Alamat terpisah per portal (opsional, lewat .env):
 *   ADMIN_DOMAIN    → panel owner/admin (mis. admin.contoh.com)
 *   KASIR_DOMAIN    → form rekap tablet outlet (mis. kasir.contoh.com)
 *   KARYAWAN_DOMAIN → portal karyawan (mis. karyawan.contoh.com)
 * Portal yang domainnya diisi hanya bisa dibuka dari domain itu; yang kosong tetap di alamat utama.
 * Sesi tiap subdomain terpisah (SESSION_DOMAIN dibiarkan kosong), jadi login admin tidak ikut
 * terbawa ke tablet atau portal karyawan.
 */
final class PortalDomains
{
    public const ADMIN = 'admin';

    public const KASIR = 'kasir';

    public const KARYAWAN = 'karyawan';

    public static function domain(string $portal): ?string
    {
        $domain = config("app.domains.{$portal}");

        return is_string($domain) && $domain !== '' ? strtolower($domain) : null;
    }

    public static function enabled(): bool
    {
        return collect([self::ADMIN, self::KASIR, self::KARYAWAN])->contains(fn (string $p) => self::domain($p) !== null);
    }

    /**
     * Portal milik host request ini (null = alamat utama / domain tidak diatur).
     */
    public static function current(?Request $request = null): ?string
    {
        $host = strtolower(($request ?? request())->getHost());
        foreach ([self::ADMIN, self::KASIR, self::KARYAWAN] as $portal) {
            if (self::domain($portal) === $host) {
                return $portal;
            }
        }

        return null;
    }

    /**
     * Akun username/password hanya boleh masuk di portalnya: admin di domain admin, tablet di domain kasir.
     */
    public static function allowsUser(User $user, ?Request $request = null): bool
    {
        return match (self::current($request)) {
            self::ADMIN => $user->isAdmin(),
            self::KASIR => $user->isOutletDevice(),
            self::KARYAWAN => false,
            default => true,
        };
    }
}
