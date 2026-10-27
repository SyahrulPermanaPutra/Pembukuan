<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\StockMovementType;
use App\Services\Stok\Quantity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Stok opname (hitung fisik) satu outlet pada satu tanggal, biasanya hari Minggu.
 */
class StockCount extends Model
{
    protected $fillable = ['outlet_id', 'count_date', 'employee_id', 'user_id', 'note'];

    protected function casts(): array
    {
        return ['count_date' => DateOnly::class];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockCountItem::class);
    }

    /**
     * Opname sebelumnya di outlet yang sama (awal periode penelusuran selisih).
     */
    public function previous(): ?self
    {
        return static::where('outlet_id', $this->outlet_id)->where('id', '<', $this->id)->latest('id')->first();
    }

    /**
     * Jejak periode sejak opname sebelumnya sampai opname ini, untuk menelusuri selisih:
     * siapa yang bertugas (dari rekap pembukuan) dan pemakaian yang dicatat per shift.
     *
     * @return array{from: ?string, on_duty: Collection<int, array{code: string, name: string, shifts: int}>, usage: Collection<int, array{date: string, shift: string, by: string, lines: string}>}
     */
    public function trace(): array
    {
        $previous = $this->previous();
        $from = $previous?->count_date->toDateString();
        $to = $this->count_date->toDateString();

        $onDuty = BookkeepingEntryEmployee::query()->with('employee:id,code,name')
            ->whereHas('entry', fn ($q) => $q->where('outlet_id', $this->outlet_id))
            ->when($from, fn ($q) => $q->where('work_date', '>=', $from))
            ->where('work_date', '<=', $to)
            ->get()->groupBy('employee_id')
            ->map(fn (Collection $rows) => ['code' => $rows->first()->employee->code, 'name' => $rows->first()->employee->name, 'shifts' => $rows->count()])
            ->sortByDesc('shifts')->values();

        $usage = StockMovement::query()->with(['item:id,name,unit', 'outletShift:id,label', 'employee:id,code', 'user:id,username'])
            ->where('outlet_id', $this->outlet_id)->where('type', StockMovementType::Usage)
            ->when($previous, fn ($q) => $q->where('created_at', '>', $previous->created_at))
            ->where('created_at', '<=', $this->created_at)
            ->orderBy('movement_date')->get()
            ->groupBy(fn (StockMovement $m) => $m->movement_date->toDateString().'|'.$m->outlet_shift_id.'|'.$m->actorLabel())
            ->map(fn (Collection $rows) => [
                'date' => $rows->first()->movement_date->translatedFormat('D, d M'),
                'shift' => $rows->first()->outletShift?->label ?? '—',
                'by' => $rows->first()->actorLabel(),
                'lines' => $rows->map(fn (StockMovement $m) => $m->item->name.' '.Quantity::format(-$m->quantity).' '.$m->item->unit)->implode(', '),
            ])->values();

        return ['from' => $from, 'on_duty' => $onDuty, 'usage' => $usage];
    }

    public function counterLabel(): string
    {
        return $this->employee?->code ?? $this->user?->username ?? '—';
    }
}
