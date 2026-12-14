<?php

namespace App\Models;

use App\Enums\OutletRole;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * Outlet dipakai bersama oleh semua modul: Kasir (pembukuan), Jadwal (slot shift),
 * dan Absensi (titik & radius geofence).
 */
class Outlet extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_line_id', 'name', 'code', 'pos_outlet_id', 'is_active', 'address', 'phone', 'opening_hours', 'operating_hours',
        'latitude', 'longitude', 'geofence_radius_m', 'leave_quota_per_day', 'pic_allowance', 'pic_employee_id', 'sort_order',
        'website_visible', 'website_area', 'website_photo_path', 'maps_url',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'operating_hours' => 'array',
            'website_visible' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'geofence_radius_m' => 'integer',
            'sort_order' => 'integer',
            'pos_outlet_id' => 'integer',
            'leave_quota_per_day' => 'integer',
            'pic_allowance' => 'integer',
            'pic_employee_id' => 'integer',
            'business_line_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Outlet tanpa lini bisnis = lini bawaan (Degan).
        static::creating(function (Outlet $outlet) {
            $outlet->business_line_id ??= BusinessLine::defaultId();
        });

        // Outlet baru langsung punya baris saldo untuk semua barang stok lininya.
        static::created(function (Outlet $outlet) {
            foreach (StockItem::forLine($outlet)->get(['id', 'default_min_quantity']) as $item) {
                StockLevel::firstOrCreate(
                    ['outlet_id' => $outlet->id, 'stock_item_id' => $item->id],
                    ['quantity' => 0, 'min_quantity' => $item->default_min_quantity],
                );
            }
        });

        // Foto website lama dihapus saat diganti / dikosongkan, supaya tidak menumpuk di storage.
        static::updated(function (Outlet $outlet) {
            $old = $outlet->getOriginal('website_photo_path');
            if ($outlet->wasChanged('website_photo_path') && $old) {
                Storage::disk(config('website.photo_disk'))->delete($old);
            }
        });
    }

    /**
     * Urutan tampil outlet di grid jadwal & daftar.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Outlet aktif yang ditampilkan di website publik.
     */
    public function scopeOnWebsite(Builder $query): Builder
    {
        return $query->active()->where('website_visible', true);
    }

    public function scopeForLine(Builder $query, BusinessLine|int $line): Builder
    {
        return $query->where('business_line_id', $line instanceof BusinessLine ? $line->id : $line);
    }

    public function businessLine(): BelongsTo
    {
        return $this->belongsTo(BusinessLine::class);
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(OutletShift::class)->orderBy('sort_order');
    }

    /**
     * Total orang per stasiun per hari (lini berstasiun).
     */
    public function stationNeeds(): HasMany
    {
        return $this->hasMany(OutletStationNeed::class);
    }

    /**
     * Jam buka pada tanggal itu dalam menit sejak 00:00 (tutup > 1440 = lewat tengah malam, jam sama = 24 jam).
     * null = jam operasional hari itu tidak diisi.
     *
     * @return array{0: int, 1: int}|null
     */
    public function operatingHoursOn(CarbonInterface $day): ?array
    {
        foreach ($this->operating_hours ?? [] as $row) {
            if (in_array($day->dayOfWeekIso, array_map('intval', $row['days'] ?? []), true)) {
                return OutletShift::minuteRange($row['open'], $row['close']);
            }
        }

        return null;
    }

    /**
     * Karyawan fulltime yang outlet tetapnya di sini.
     */
    public function fulltimeEmployees(): HasMany
    {
        return $this->hasMany(Employee::class)->where('is_fulltime', true);
    }

    /**
     * Anggota tim utama (pemetaan tim jadwal).
     */
    public function teamMembers(): HasMany
    {
        return $this->hasMany(Employee::class, 'team_outlet_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(BookkeepingEntry::class);
    }

    public function scheduleSlots(): HasMany
    {
        return $this->hasMany(ScheduleSlot::class);
    }

    /**
     * Karyawan penerima tunjangan PIC outlet ini (bisa berbeda dari penanggung jawab stok).
     */
    public function picEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'pic_employee_id');
    }

    /**
     * Karyawan dengan role penanggung jawab stok di outlet ini.
     */
    public function stockKeepers(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'employee_outlet_roles')
            ->wherePivot('role', OutletRole::StockKeeper->value)
            ->withPivotValue('role', OutletRole::StockKeeper->value)
            ->withTimestamps();
    }

    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    public function hasCoordinates(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    public function hasWebsitePhoto(): bool
    {
        return $this->website_photo_path !== null
            && Storage::disk(config('website.photo_disk'))->exists($this->website_photo_path);
    }

    /**
     * Link Google Maps: isian manual, lalu koordinat, lalu pencarian alamat.
     */
    public function mapsLink(): string
    {
        if ($this->maps_url) {
            return $this->maps_url;
        }

        $query = $this->hasCoordinates()
            ? $this->latitude.','.$this->longitude
            : trim(config('website.name').' '.($this->address ?: $this->shortName().' Surabaya'));

        return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($query);
    }

    public function geofenceRadius(): int
    {
        return $this->geofence_radius_m ?: (int) config('absensi.default_radius_m');
    }

    /**
     * Nama tanpa awalan merek, untuk header grid jadwal yang sempit.
     */
    public function shortName(): string
    {
        return trim(preg_replace('/^(Outlet|Degan Ndhul)\s*-?\s*/i', '', $this->name)) ?: $this->name;
    }
}
