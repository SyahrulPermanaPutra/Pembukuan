<?php

namespace App\Support;

use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Throwable;

/**
 * Alamat terpisah per portal (opsional, lewat .env):
 *   ADMIN_DOMAIN    → panel owner/admin (mis. admin.deganndhul.com)
 *   KARYAWAN_DOMAIN → portal karyawan lini bawaan/Degan (mis. tim.deganndhul.com)
 * Ditambah domain portal per lini bisnis (Lini Bisnis → Domain portal, mis. tiadatara.deganndhul.com):
 * juga portal karyawan, tetapi hanya karyawan lini itu yang bisa login (lineForHost).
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
        return collect([self::ADMIN, self::KARYAWAN])->contains(fn (string $p) => self::domain($p) !== null)
            || self::lineDomains() !== [];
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

        return in_array($host, self::lineDomains(), true) ? self::KARYAWAN : null;
    }

    /**
     * Lini bisnis yang karyawannya boleh memakai portal di host ini: pemilik domain portal itu, atau
     * lini bawaan di KARYAWAN_DOMAIN. null = host tanpa batasan lini (mis. lokal tanpa domain).
     */
    public static function lineForHost(?Request $request = null): ?BusinessLine
    {
        $host = strtolower(($request ?? request())->getHost());

        return BusinessLine::forPortalDomain($host)
            ?? (self::domain(self::KARYAWAN) === $host ? BusinessLine::default() : null);
    }

    /**
     * Lini yang tampilannya dipakai portal: lini karyawan yang login, atau lini pemilik domain ini
     * (halaman login tiadatara.deganndhul.com sudah bertema Tiada Tara sebelum login).
     */
    public static function portalLine(?Request $request = null): ?BusinessLine
    {
        return auth('employee')->user()?->businessLine ?? self::lineForHost($request);
    }

    public static function allowsEmployee(Employee $employee, ?Request $request = null): bool
    {
        $line = self::lineForHost($request);

        return $line === null || $line->id === $employee->business_line_id;
    }

    /**
     * Domain portal yang diatur di Lini Bisnis.
     *
     * @return list<string>
     */
    private static function lineDomains(): array
    {
        try {
            return BusinessLine::query()->whereNotNull('portal_domain')->pluck('portal_domain')->all();
        } catch (Throwable) {
            return []; // tabel belum ada (mis. sebelum migrasi pertama)
        }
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
