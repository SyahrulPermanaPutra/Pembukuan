<?php

namespace App\Filament\Pages;

use App\Enums\ScheduleSlotStatus;
use App\Enums\VisibilityMode;
use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\ScheduleNotes\ScheduleNoteResource;
use App\Models\AuditLog;
use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\ScheduleNote;
use App\Models\ScheduleSlot;
use App\Models\ScheduleVisibility;
use App\Services\Jadwal\ScheduleCsvExporter;
use App\Services\Jadwal\ScheduleEditor;
use App\Services\Jadwal\ScheduleMatrix;
use App\Support\IndonesianCalendar;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Grid jadwal bulanan semua outlet satu lini bisnis + pengaturan publikasi ke karyawan.
 * Lini berstasiun (cafe) tampil per karyawan × tanggal (ScheduleMatrix::roster).
 * Admin bisa mengedit langsung di grid ala spreadsheet: ketik kode karyawan di sel slot (Degan) atau
 * kode shift di sel karyawan × tanggal (cafe), tersimpan saat pindah sel / Enter (ScheduleEditor).
 */
class ScheduleOverview extends Page
{
    use ManagerPageAccess;

    protected string $view = 'filament.pages.schedule-overview';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static string|UnitEnum|null $navigationGroup = 'Jadwal';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Lihat Jadwal';

    protected static ?string $slug = 'jadwal';

    #[Url]
    public int $year;

    #[Url]
    public int $month;

    #[Url(as: 'outlet')]
    public ?string $outletId = null;

    #[Url(as: 'from')]
    public ?string $dateFrom = null;

    #[Url(as: 'to')]
    public ?string $dateTo = null;

    /** Naik bila simpan sel gagal, supaya grid dirender ulang dari data tersimpan (nilai yang ditolak kembali). */
    public int $gridVersion = 0;

    public function mount(): void
    {
        $this->year = request()->integer('year') ?: now()->year;
        $this->month = request()->integer('month') ?: now()->month;
    }

    public function getTitle(): string|Htmlable
    {
        $line = $this->line();

        return 'Jadwal '.($line->isDefault() ? '' : $line->name.' ').IndonesianCalendar::monthName($this->month).' '.$this->year;
    }

    public function line(): BusinessLine
    {
        return PanelLine::current();
    }

    public function updated(string $property): void
    {
        // Rentang tanggal hanya berlaku di dalam bulan yang dipilih.
        if (in_array($property, ['year', 'month'], true)) {
            $this->dateFrom = $this->dateTo = null;
        }
    }

    public function applyPreset(?string $from, ?string $to): void
    {
        $this->dateFrom = $from;
        $this->dateTo = $to;
    }

    /**
     * Sel grid Degan: kode karyawan (atau nama) untuk satu slot; kosong = kosongkan slot.
     */
    public function saveSlot(int $slotId, ?string $value): void
    {
        abort_unless(PanelAccess::canWrite(), 403);
        $slot = ScheduleSlot::query()->whereKey($slotId)
            ->whereIn('outlet_id', Outlet::query()->select('id')->forLine(PanelLine::id()))->firstOrFail();

        $value = trim((string) $value);
        $employeeId = null;
        if ($value !== '' && ! in_array($value, ['-', '–'], true)) {
            $employeeId = Employee::active()->forLine(PanelLine::id())
                ->where(fn ($q) => $q->whereRaw('UPPER(code) = ?', [mb_strtoupper($value)])->orWhereRaw('UPPER(name) = ?', [mb_strtoupper($value)]))
                ->value('id');
            if ($employeeId === null) {
                $this->cellFailed("Karyawan \"{$value}\" tidak ditemukan di lini ini.");

                return;
            }
        }

        $this->saveCell(fn (ScheduleEditor $editor) => $editor->apply($slot->date->toDateString(), [$slot->id => $employeeId]));
    }

    /**
     * Sel grid Degan yang belum punya slot (kapasitas shift dinaikkan setelah generate): buat slot lalu isi.
     */
    public function addSlot(int $outletId, int $shiftId, string $date, ?string $value): void
    {
        abort_unless(PanelAccess::canWrite(), 403);
        if (trim((string) $value) === '') {
            return;
        }
        $outlet = Outlet::query()->forLine(PanelLine::id())->findOrFail($outletId);
        $shift = $outlet->shifts()->findOrFail($shiftId);

        $slot = ScheduleSlot::create(['outlet_id' => $outlet->id, 'outlet_shift_id' => $shift->id, 'date' => Carbon::parse($date)->toDateString(), 'status' => ScheduleSlotStatus::Empty]);
        $this->saveSlot($slot->id, $value);
        if ($slot->fresh()->employee_id === null) {
            $slot->delete(); // ditolak: jangan tinggalkan slot kosong baru
        }
    }

    /**
     * Sel grid cafe: kode shift satu karyawan di satu tanggal ("OP", "M4+1", "1+OP"; kosong / X = tidak masuk).
     */
    public function saveRosterCell(int $employeeId, string $date, ?string $value): void
    {
        abort_unless(PanelAccess::canWrite(), 403);
        $employee = Employee::query()->forLine(PanelLine::id())->findOrFail($employeeId);
        $date = Carbon::parse($date)->toDateString();

        $this->saveCell(fn (ScheduleEditor $editor) => $editor->setEmployeeDay($employee, $date, $value));
    }

    private function saveCell(\Closure $save): void
    {
        try {
            $save(app(ScheduleEditor::class));
        } catch (ValidationException $e) {
            $this->cellFailed(collect($e->errors())->flatten()->first() ?? $e->getMessage());

            return;
        }
        Notification::make()->title('Jadwal tersimpan')->success()->duration(1500)->send();
    }

    private function cellFailed(string $message): void
    {
        $this->gridVersion++;
        Notification::make()->title('Tidak tersimpan')->body($message)->danger()->send();
    }

    protected function getViewData(): array
    {
        $line = $this->line();
        $matrix = app(ScheduleMatrix::class);
        $roster = $line->usesStations() ? $matrix->roster($line, $this->year, $this->month, $this->dateFrom, $this->dateTo) : null;
        $grid = $roster ?? $matrix->build($this->year, $this->month, $this->outletFilter(), $this->dateFrom, $this->dateTo, $line);

        return [
            'grid' => $grid,
            'roster' => $roster,
            'outlets' => Outlet::active()->forLine($line)->ordered()->pluck('name', 'id'),
            'presets' => IndonesianCalendar::weekPresets($this->year, $this->month),
            'visibility' => ScheduleVisibility::forMonth($this->year, $this->month, $line),
            'noteCount' => ScheduleNote::query()->whereBetween('date', [$grid['from'], $grid['to']])->forLine($line)->count(),
            'notesUrl' => ScheduleNoteResource::getUrl('index'),
            'editable' => PanelAccess::canWrite(),
            'employeeOptions' => Employee::active()->forLine($line)->orderBy('code')->pluck('name', 'code'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('visibility')
                ->authorize(fn (): bool => PanelAccess::canWrite())
                ->label('Visibilitas karyawan')
                ->icon(Heroicon::OutlinedEye)
                ->color('gray')
                ->fillForm(function () {
                    $v = ScheduleVisibility::forMonth($this->year, $this->month, $this->line());

                    return ['mode' => $v->mode, 'date_from' => $v->date_from, 'date_to' => $v->date_to];
                })
                ->schema([
                    Radio::make('mode')->label('Jadwal bulan ini untuk karyawan')->options(VisibilityMode::class)->required()->live(),
                    DatePicker::make('date_from')->label('Dari')
                        ->visible(fn (Get $get) => $this->isRange($get('mode')))->required(fn (Get $get) => $this->isRange($get('mode')))
                        ->minDate(fn () => IndonesianCalendar::monthStart($this->year, $this->month))
                        ->maxDate(fn () => IndonesianCalendar::monthStart($this->year, $this->month)->endOfMonth()),
                    DatePicker::make('date_to')->label('Sampai')
                        ->visible(fn (Get $get) => $this->isRange($get('mode')))->required(fn (Get $get) => $this->isRange($get('mode')))
                        ->afterOrEqual('date_from')
                        ->maxDate(fn () => IndonesianCalendar::monthStart($this->year, $this->month)->endOfMonth()),
                ])
                ->action(function (array $data) {
                    $range = $this->isRange($data['mode']);
                    $line = $this->line();
                    ScheduleVisibility::put($this->year, $this->month, $line, [
                        'mode' => $data['mode'],
                        'date_from' => $range ? $data['date_from'] : null,
                        'date_to' => $range ? $data['date_to'] : null,
                        'updated_by' => auth()->id(),
                    ]);
                    AuditLog::record('visibility_set', sprintf('%04d-%02d', $this->year, $this->month).($line->isDefault() ? '' : " {$line->code}"), json_encode($data));
                    Notification::make()->title('Visibilitas jadwal disimpan')->success()->send();
                }),
            Action::make('export')
                ->label('Export CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->action(fn (ScheduleCsvExporter $exporter): StreamedResponse => $exporter->download($this->year, $this->month, $this->outletFilter(), $this->dateFrom, $this->dateTo, $this->line())),
            Action::make('generate')
                ->authorize(fn (): bool => GenerateSchedule::canAccess())
                ->label('Generate')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->url(fn () => GenerateSchedule::getUrl()),
            Action::make('clearMonth')
                ->authorize(fn (): bool => PanelAccess::canWrite())
                ->label('Hapus jadwal bulan ini')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading(fn () => 'Hapus jadwal '.$this->line()->name.' '.IndonesianCalendar::monthName($this->month).' '.$this->year.'?')
                ->modalDescription('Semua slot & catatan generate bulan ini (termasuk edit manual) dihapus dan jadwal disembunyikan dari karyawan. Request karyawan tetap tersimpan. Setelah itu karyawan bisa mengisi request lagi bila periode request dibuka, dan jadwal digenerate otomatis saat periode ditutup.')
                ->modalSubmitActionLabel('Ya, hapus')
                ->action(function (ScheduleEditor $editor) {
                    try {
                        $deleted = $editor->clearMonth($this->year, $this->month, $this->line());
                    } catch (ValidationException $e) {
                        Notification::make()->title('Tidak bisa dihapus')->body($e->getMessage())->danger()->send();

                        return;
                    }
                    Notification::make()->title("Jadwal dihapus ({$deleted} slot)")->success()->send();
                }),
        ];
    }

    private function outletFilter(): ?int
    {
        // Hanya outlet lini aktif (URL lama bisa membawa outlet lini lain).
        return $this->outletId && Outlet::query()->forLine(PanelLine::id())->whereKey((int) $this->outletId)->exists() ? (int) $this->outletId : null;
    }

    private function isRange(mixed $mode): bool
    {
        return ($mode instanceof VisibilityMode ? $mode : VisibilityMode::tryFrom((string) $mode)) === VisibilityMode::Range;
    }
}
