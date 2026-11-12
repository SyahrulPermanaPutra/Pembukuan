<?php

namespace App\Models;

use App\Enums\OutletRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Outlet dipakai bersama oleh semua modul: Kasir (pembukuan), Jadwal (slot shift),
 * dan Absensi (titik & radius geofence).
 */
class Outlet extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'code', 'pos_outlet_id', 'is_active', 'address', 'phone', 'opening_hours',
        'latitude', 'longitude', 'geofence_radius_m', 'leave_quota_per_day', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'geofence_radius_m' => 'integer',
            'sort_order' => 'integer',
            'pos_outlet_id' => 'integer',
            'leave_quota_per_day' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Outlet baru langsung punya baris saldo untuk semua barang stok.
        static::created(function (Outlet $outlet) {
            foreach (StockItem::get(['id', 'default_min_quantity']) as $item) {
                StockLevel::firstOrCreate(
                    ['outlet_id' => $outlet->id, 'stock_item_id' => $item->id],
                    ['quantity' => 0, 'min_quantity' => $item->default_min_quantity],
                );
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

    public function shifts(): HasMany
    {
        return $this->hasMany(OutletShift::class)->orderBy('sort_order');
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
