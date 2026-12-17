<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lini bisnis (Degan Ndhul, Cafe, ...). Outlet & karyawan milik satu lini; jadwal, kuota libur,
 * periode request, dan visibilitas jadwal berjalan per lini, jadi karyawan antar lini tidak tercampur.
 *
 * portal_domain = subdomain portal karyawan lini ini (mis. tiadatara.deganndhul.com): karyawan lini ini
 * hanya bisa login di sana. Lini Degan juga memakai KARYAWAN_DOMAIN dari .env.
 *
 * Lini yang punya stasiun (Bar, Kitchen, ...) memakai jadwal berstasiun: kebutuhan orang per stasiun
 * per shift, request boleh beberapa shift per tanggal, grid per karyawan (StationScheduleGenerator).
 */
class BusinessLine extends Model
{
    /** Lini bawaan: semua data sebelum ada lini bisnis. */
    public const DEFAULT_CODE = 'degan';

    protected $fillable = ['name', 'code', 'portal_domain', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (BusinessLine $line) {
            $line->portal_domain = $line->portal_domain ? strtolower(trim($line->portal_domain)) : null;
        });
    }

    public static function default(): self
    {
        return static::query()->where('code', self::DEFAULT_CODE)->firstOrFail();
    }

    public static function defaultId(): int
    {
        return (int) static::query()->where('code', self::DEFAULT_CODE)->value('id');
    }

    /**
     * Lini yang diberikan, atau lini bawaan bila kosong.
     */
    public static function resolve(self|int|null $line): self
    {
        return match (true) {
            $line instanceof self => $line,
            $line === null => static::default(),
            default => static::query()->findOrFail($line),
        };
    }

    /**
     * Lini pemilik domain portal karyawan ini (null = domain bukan milik lini mana pun).
     */
    public static function forPortalDomain(string $host): ?self
    {
        return static::query()->where('portal_domain', strtolower($host))->first();
    }

    /**
     * @return array<int, string> id => nama, untuk pilihan di panel
     */
    public static function options(): array
    {
        return static::query()->ordered()->pluck('name', 'id')->all();
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function isDefault(): bool
    {
        return $this->code === self::DEFAULT_CODE;
    }

    /**
     * Toko Kopi Tiada Tara: jumlah barang selalu bulat (1, 2, 3), isian stok tidak menerima desimal.
     */
    public function wholeQuantities(): bool
    {
        return $this->code === 'cafe';
    }

    /** Kode lini => tema (class body `theme-...` di portal.css, favicon `images/{tema}/favicon.svg`). */
    private const THEMES = ['cafe' => 'tiadatara', 'rubana' => 'rubana'];

    /** Warna brand per tema: biru logo Toko Kopi Tiada Tara, merah bata logo Rubana Coffee & Space. */
    private const THEME_COLORS = ['tiadatara' => '#23487F', 'rubana' => '#943023'];

    /** Hijau Degan Ndhul (sama dengan portal & website): lini tanpa tema sendiri. */
    public const DEFAULT_COLOR = '#1F5C3A';

    /**
     * Tema tampilan lini ini di portal karyawan dan panel admin saat lini ini aktif (warna primary, brand,
     * favicon); null = tema hijau Degan.
     */
    public function theme(): ?string
    {
        return self::THEMES[$this->code] ?? null;
    }

    public function brandColor(): string
    {
        return self::THEME_COLORS[$this->theme()] ?? self::DEFAULT_COLOR;
    }

    public function outlets(): HasMany
    {
        return $this->hasMany(Outlet::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public function stations(): HasMany
    {
        return $this->hasMany(Station::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Jadwal berstasiun (kebutuhan per stasiun, request beberapa shift per tanggal).
     */
    public function usesStations(): bool
    {
        return $this->stations()->exists();
    }

    /**
     * Absen pulang (+ lembur dadakan) hanya untuk lini berstasiun, sama seperti alur stok gudang → stasiun.
     * Lini tanpa stasiun (Degan) cukup absen masuk.
     */
    public static function usesCheckOut(?int $lineId): bool
    {
        return $lineId !== null && Station::query()->where('business_line_id', $lineId)->exists();
    }
}
