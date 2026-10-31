<?php

namespace App\Filament\Pages;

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
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Edit manual siapa yang mengisi tiap slot pada satu tanggal (port admin_schedule_edit).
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

    /** @var array<int|string, int|string|null> slot_id => employee_id */
    public array $assignments = [];

    public function mount(ScheduleEditor $editor): void
    {
        $this->date = $this->normalizedDate($this->date ?: request()->query('date'));
        $editor->ensureSlots($this->date);
        $this->loadAssignments();
    }

    public function updatedDate(): void
    {
        $this->date = $this->normalizedDate($this->date);
        app(ScheduleEditor::class)->ensureSlots($this->date);
        $this->loadAssignments();
    }

    public function getTitle(): string|Htmlable
    {
        return 'Edit Jadwal — '.Carbon::parse($this->date)->translatedFormat('l, d F Y');
    }

    public function save(ScheduleEditor $editor): void
    {
        $changed = $editor->apply($this->date, array_map(fn ($id) => $id ? (int) $id : null, $this->assignments));
        $this->loadAssignments();

        Notification::make()
            ->title($changed ? "{$changed} slot diperbarui" : 'Tidak ada perubahan')
            ->success()
            ->send();
    }

    protected function getViewData(): array
    {
        $slots = ScheduleSlot::query()->with(['outlet', 'outletShift'])->where('date', $this->date)->get()
            ->sortBy(fn (ScheduleSlot $s) => sprintf('%05d|%03d|%010d', $s->outlet->sort_order, $s->outletShift->sort_order, $s->id));

        $employees = Employee::active()->orderBy('code')->get(['id', 'code', 'name', 'is_fulltime']);
        $requests = ShiftRequest::query()->with('employee:id,code,name,is_fulltime')->where('date', $this->date)->get()->keyBy('employee_id');
        $scheduledIds = $slots->pluck('employee_id')->filter()->flip();

        // Urutan pilihan per shift: yang request shift itu di atas, yang minta libur paling bawah.
        $candidatesFor = fn (string $shift) => $employees->sortBy(fn (Employee $e) => sprintf('%d|%d|%d|%s',
            $requests->get($e->id)?->shift === ShiftRequest::LEAVE ? 1 : 0,
            $requests->get($e->id)?->shift === $shift ? 0 : 1,
            $e->is_fulltime ? 1 : 0,
            $e->code,
        ));

        return [
            'scheduleSlots' => $slots,
            'requests' => $requests->sortBy(fn ($r) => $r->employee->code),
            'scheduledIds' => $scheduledIds,
            'candidatesFor' => $candidatesFor,
        ];
    }

    private function loadAssignments(): void
    {
        $this->assignments = ScheduleSlot::query()->where('date', $this->date)->pluck('employee_id', 'id')->all();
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
