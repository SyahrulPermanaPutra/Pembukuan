<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ManagerPageAccess;
use App\Models\AuditLog;
use App\Models\Outlet;
use App\Models\RequestPeriod;
use App\Models\ScheduleSlot;
use App\Models\Setting;
use App\Services\Jadwal\ScheduleGenerator;
use App\Support\IndonesianCalendar;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Siapkan Jadwal: satu halaman untuk menyiapkan jadwal sebulan satu lini bisnis, berurutan:
 *  1. jendela request karyawan (request_periods), 2. kuota libur per hari, 3. generate, lalu buka Lihat Jadwal.
 * Generate memakai request karyawan + pemetaan tim (lini berstasiun: kebutuhan per stasiun).
 * Tombol dan isian untuk admin dan manajer yang boleh membuka halaman ini.
 */
class GenerateSchedule extends Page
{
    use ManagerPageAccess;

    protected string $view = 'filament.pages.generate-schedule';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static string|UnitEnum|null $navigationGroup = 'Jadwal';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Siapkan Jadwal';

    protected static ?string $title = 'Siapkan Jadwal';

    /** @var array{year?: int, month?: int} */
    public ?array $data = [];

    /** @var array{opens_at?: string, closes_at?: string, note?: ?string} */
    public ?array $periodData = [];

    /** @var array{leave_quota?: ?int} */
    public ?array $quotaData = [];

    public function mount(): void
    {
        $next = now()->addMonthNoOverflow();

        $this->form->fill(['year' => $next->year, 'month' => $next->month]);
        $this->quotaForm->fill(['leave_quota' => Setting::leaveQuotaPerDay(PanelLine::current())]);
        $this->loadPeriod();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(2)
            ->components([
                Select::make('month')->label('Bulan jadwal')->options(IndonesianCalendar::MONTHS)->required()->selectablePlaceholder(false)
                    ->live()->afterStateUpdated(fn () => $this->loadPeriod()),
                Select::make('year')
                    ->label('Tahun')
                    ->options(collect(range(now()->year - 1, now()->year + 1))->mapWithKeys(fn ($y) => [$y => (string) $y]))
                    ->required()
                    ->selectablePlaceholder(false)
                    ->live()->afterStateUpdated(fn () => $this->loadPeriod()),
            ]);
    }

    public function periodForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('periodData')
            ->disabled(PanelAccess::isReadOnly())
            ->columns(2)
            ->components([
                DateTimePicker::make('opens_at')->label('Dibuka')->seconds(false)->required(),
                DateTimePicker::make('closes_at')->label('Ditutup')->seconds(false)->required()->after('opens_at'),
                TextInput::make('note')->label('Catatan untuk karyawan')->maxLength(255)->columnSpanFull(),
            ]);
    }

    public function quotaForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('quotaData')
            ->disabled(PanelAccess::isReadOnly())
            ->components([
                TextInput::make('leave_quota')
                    ->label('Maks. karyawan libur per hari (semua outlet lini ini)')
                    ->integer()
                    ->minValue(1)
                    ->helperText('Siapa cepat dia dapat. Berlaku juga saat karyawan mengisi request; yang penuh harus lewat pengajuan perubahan. Berlaku untuk semua bulan. Kosong = tidak dibatasi.'),
            ]);
    }

    /** Jendela request bulan yang sedang dipilih (null = belum dibuat). */
    public function period(): ?RequestPeriod
    {
        return RequestPeriod::forMonth((int) ($this->data['year'] ?? 0), (int) ($this->data['month'] ?? 0), PanelLine::id());
    }

    private function loadPeriod(): void
    {
        $period = $this->period();

        $this->resetValidation();
        $this->periodForm->fill([
            'opens_at' => $period?->opens_at ?? now()->startOfDay(),
            'closes_at' => $period?->closes_at ?? now()->addDays(7)->endOfDay(),
            'note' => $period?->note,
        ]);
    }

    public function savePeriodAction(): Action
    {
        return Action::make('savePeriod')
            ->authorize(fn (): bool => PanelAccess::canWrite())
            ->label(fn (): string => $this->period() ? 'Simpan jendela request' : 'Buat jendela request')
            ->action(function () {
                ['year' => $year, 'month' => $month] = $this->form->getState();
                RequestPeriod::updateOrCreate(
                    ['business_line_id' => PanelLine::id(), 'year' => (int) $year, 'month' => (int) $month],
                    [...$this->periodForm->getState(), 'updated_by' => auth()->id()],
                );
                Notification::make()->title('Jendela request '.IndonesianCalendar::monthName((int) $month)." {$year} disimpan")->success()->send();
            });
    }

    public function closePeriodAction(): Action
    {
        return Action::make('closePeriod')
            ->authorize(fn (): bool => PanelAccess::canWrite())
            ->label('Tutup sekarang')
            ->color('warning')
            ->visible(fn (): bool => $this->period()?->isOpenAt(now()) ?? false)
            ->requiresConfirmation()
            ->action(function () {
                $this->period()?->update(['closes_at' => now(), 'updated_by' => auth()->id()]);
                $this->loadPeriod();
            });
    }

    public function deletePeriodAction(): Action
    {
        return Action::make('deletePeriod')
            ->authorize(fn (): bool => PanelAccess::canWrite())
            ->label('Hapus')
            ->color('danger')
            ->link()
            ->visible(fn (): bool => $this->period() !== null)
            ->requiresConfirmation()
            ->modalHeading('Hapus jendela request bulan ini?')
            ->modalDescription('Karyawan tidak bisa mengisi request bulan ini sampai jendelanya dibuat lagi. Request yang sudah masuk tidak terhapus.')
            ->action(function () {
                $this->period()?->delete();
                $this->loadPeriod();
            });
    }

    public function saveQuotaAction(): Action
    {
        return Action::make('saveQuota')
            ->authorize(fn (): bool => PanelAccess::canWrite())
            ->label('Simpan kuota')
            ->action(function () {
                $this->storeQuota();
                Notification::make()->title('Kuota libur disimpan')->success()->send();
            });
    }

    private function storeQuota(): void
    {
        $quota = $this->quotaForm->getState()['leave_quota'] ?? null;
        Setting::put(Setting::leaveQuotaKey(PanelLine::current()), $quota ? (string) (int) $quota : null);
    }

    public function existingSlots(): int
    {
        $year = (int) ($this->data['year'] ?? 0);
        $month = (int) ($this->data['month'] ?? 0);
        $line = PanelLine::id();
        if (! $year || ! $month) {
            return 0;
        }
        $start = IndonesianCalendar::monthStart($year, $month);

        return ScheduleSlot::query()->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->whereIn('outlet_id', Outlet::query()->select('id')->where('business_line_id', $line))->count();
    }

    public function generateAction(): Action
    {
        return Action::make('generate')
            ->authorize(fn (): bool => PanelAccess::canWrite())
            ->label('Generate sekarang')
            ->icon(Heroicon::OutlinedArrowPath)
            ->requiresConfirmation()
            ->modalHeading('Generate jadwal?')
            ->modalDescription(fn () => ($this->period()?->isOpenAt(now()) ? 'Jendela request bulan ini MASIH DIBUKA: request yang masuk setelah ini tidak ikut. ' : '').($this->existingSlots() > 0
                ? 'Jadwal & catatan bulan ini yang sudah ada (termasuk edit manual & request dadakan) akan DIHAPUS dan disusun ulang.'
                : 'Jadwal akan disusun dari request karyawan dan pemetaan tim.'))
            ->action(function (ScheduleGenerator $generator) {
                $data = $this->form->getState();
                $line = PanelLine::current();
                $this->storeQuota();

                $result = $generator->generateMonth((int) $data['year'], (int) $data['month'], $line);
                AuditLog::record('schedule_generated', sprintf('%04d-%02d', $data['year'], $data['month']).($line->isDefault() ? '' : " {$line->code}"), "{$result['slots']} slot, {$result['notes']} catatan");

                Notification::make()
                    ->title('Jadwal '.IndonesianCalendar::monthName((int) $data['month'])." {$data['year']} berhasil digenerate")
                    ->body("{$result['slots']} slot terisi/kosong, {$result['notes']} catatan (cek menu Catatan Generate).")
                    ->success()
                    ->send();

                $this->redirect(ScheduleOverview::getUrl(['year' => $data['year'], 'month' => $data['month']]));
            });
    }
}
