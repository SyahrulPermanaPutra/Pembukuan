<?php

namespace App\Filament\Pages;

use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\ScheduleSlot;
use App\Models\ShiftRequest;
use App\Services\Jadwal\ScheduleEditor;
use App\Support\PanelAccess;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Edit manual siapa yang mengisi tiap slot pada satu tanggal (port admin_schedule_edit), per lini bisnis,
 * termasuk lembur sebelum/sesudah shift (mis. "1+OP", "M4+1") yang ikut ke absensi.
 */
class EditScheduleDay extends Page
{
    protected string $view = 'filament.pages.edit-schedule-day';

    /**
     * Manajer hanya melihat; halaman ini seluruhnya mengubah jadwal.
     */
    public static function canAccess(): bool
    {
        return PanelAccess::canWrite();
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected static string|UnitEnum|null $navigationGroup = 'Jadwal';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Edit Jadwal';

    protected static ?string $slug = 'jadwal/edit';

    #[Url]
    public string $date = '';

    #[Url(as: 'line')]
    public ?string $lineId = null;

    /** @var array<int|string, int|string|null> slot_id => employee_id */
    public array $assignments = [];

    /** @var array<int|string, array{before: int|string, after: int|string}> slot_id => lembur (menit) */
    public array $overtime = [];

    /** Pilihan lembur (menit => label). */
    public const OVERTIME_OPTIONS = [0 => '—', 30 => '½ jam', 60 => '1 jam', 90 => '1½ jam', 120 => '2 jam', 150 => '2½ jam', 180 => '3 jam', 240 => '4 jam'];

    public function mount(ScheduleEditor $editor): void
    {
        $this->date = $this->normalizedDate($this->date ?: request()->query('date'));
        $this->lineId = (string) BusinessLine::resolve((int) $this->lineId ?: null)->id;
        $editor->ensureSlots($this->date);
        $this->loadAssignments();
    }

    public function updatedDate(): void
    {
        $this->date = $this->normalizedDate($this->date);
        app(ScheduleEditor::class)->ensureSlots($this->date);
        $this->loadAssignments();
    }

    public function updatedLineId(): void
    {
        $this->loadAssignments();
    }

    public function getTitle(): string|Htmlable
    {
        $line = $this->line();

        return 'Edit Jadwal '.($line->isDefault() ? '' : $line->name.' ').'— '.Carbon::parse($this->date)->translatedFormat('l, d F Y');
    }

    public function line(): BusinessLine
    {
        return BusinessLine::query()->find((int) $this->lineId) ?? BusinessLine::default();
    }

    public function save(ScheduleEditor $editor): void
    {
        $changed = $editor->apply(
            $this->date,
            array_map(fn ($id) => $id ? (int) $id : null, $this->assignments),
            array_map(fn (array $o) => ['before' => (int) ($o['before'] ?? 0), 'after' => (int) ($o['after'] ?? 0)], $this->overtime),
        );
        $this->loadAssignments();

        Notification::make()
            ->title($changed ? "{$changed} slot diperbarui" : 'Tidak ada perubahan')
            ->success()
            ->send();
    }

    protected function getViewData(): array
    {
        $line = $this->line();
        $slots = $this->lineSlots()->load(['outlet', 'outletShift', 'station'])
            ->sortBy(fn (ScheduleSlot $s) => sprintf('%05d|%05d|%03d|%010d', $s->outlet->sort_order, $s->station?->sort_order ?? 0, $s->outletShift->sort_order, $s->id));

        $employees = Employee::active()->forLine($line)->with('station:id,name')->orderBy('code')->get(['id', 'code', 'name', 'is_fulltime', 'station_id']);
        $requests = ShiftRequest::query()->with('employee:id,code,name,is_fulltime')->where('date', $this->date)
            ->whereIn('employee_id', $employees->modelKeys())->get()->keyBy('employee_id');
        $scheduledIds = $slots->pluck('employee_id')->filter()->flip();

        // Urutan pilihan per slot: stasiun sama di atas (lini berstasiun), lalu yang request shift itu,
        // yang minta libur paling bawah.
        $candidatesFor = fn (ScheduleSlot $slot) => $employees->sortBy(fn (Employee $e) => sprintf('%d|%d|%d|%d|%s',
            $slot->station_id && $e->station_id !== $slot->station_id ? 1 : 0,
            $requests->get($e->id)?->isLeave() ? 1 : 0,
            $requests->get($e->id)?->includes($slot->outletShift->name) ? 0 : 1,
            $e->is_fulltime ? 1 : 0,
            $e->code,
        ));

        return [
            'lines' => BusinessLine::options(),
            'scheduleSlots' => $slots,
            'requests' => $requests->sortBy(fn ($r) => $r->employee->code),
            'scheduledIds' => $scheduledIds,
            'candidatesFor' => $candidatesFor,
        ];
    }

    private function loadAssignments(): void
    {
        $slots = $this->lineSlots();
        $this->assignments = $slots->pluck('employee_id', 'id')->all();
        $this->overtime = $slots->mapWithKeys(fn (ScheduleSlot $s) => [$s->id => ['before' => $s->overtime_before_minutes, 'after' => $s->overtime_after_minutes]])->all();
    }

    /**
     * @return Collection<int, ScheduleSlot>
     */
    private function lineSlots()
    {
        return ScheduleSlot::query()->where('date', $this->date)
            ->whereHas('outlet', fn ($q) => $q->where('business_line_id', (int) $this->lineId))->get();
    }

    private function normalizedDate(?string $value): string
    {
        try {
            return Carbon::parse($value ?: today())->toDateString();
        } catch (\Throwable) {
            return today()->toDateString();
        }
    }
}
