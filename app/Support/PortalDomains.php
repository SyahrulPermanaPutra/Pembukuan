<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Alamat terpisah per portal (opsional, lewat .env):
 *   ADMIN_DOMAIN    → panel owner/admin (mis. admin.deganndhul.com)
 *   KARYAWAN_DOMAIN → portal karyawan (mis. tim.deganndhul.com)
 * Portal yang domainnya diisi hanya bisa dibuka dari domain itu; yang kosong tetap di alamat utama.
 * Sesi tiap subdomain terpisah (SESSION_DOMAIN dibiarkan kosong), jadi login admin tidak ikut
 * terbawa ke portal karyawan.
 * Alamat utama (mis. deganndhul.com) menampilkan website publik bila subdomain portal diatur,
 * atau bila WEBSITE_ENABLED=true (untuk mencoba di lokal).
 */
final class PortalDomains
{
    public const ADMIN = 'admin';

    public const KARYAWAN = 'karyawan';

    public static function domain(string $portal): ?string
    {
        $domain = config("app.domains.{$portal}");

        return is_string($domain) && $domain !== '' ? strtolower($domain) : null;
    }

    public static function enabled(): bool
    {
        return collect([self::ADMIN, self::KARYAWAN])->contains(fn (string $p) => self::domain($p) !== null);
    }

    /**
     * Portal milik host request ini (null = alamat utama / domain tidak diatur).
     */
    public static function current(?Request $request = null): ?string
    {
        $host = strtolower(($request ?? request())->getHost());
        foreach ([self::ADMIN, self::KARYAWAN] as $portal) {
            if (self::domain($portal) === $host) {
                return $portal;
            }
        }

        return null;
    }

    /**
     * Apakah "/" di host request ini menampilkan website publik (bukan halaman login).
     */
    public static function servesWebsite(?Request $request = null): bool
    {
        return self::current($request) === null && (self::enabled() || (bool) config('website.enabled'));
    }

    /**
     * Akun username/password (admin / manajer) hanya boleh masuk di domain admin, tidak di domain portal karyawan.
     */
    public static function allowsUser(User $user, ?Request $request = null): bool
    {
        return match (self::current($request)) {
            self::ADMIN => $user->canViewPanel(),
            self::KARYAWAN => false,
            default => true,
        };
    }
}
