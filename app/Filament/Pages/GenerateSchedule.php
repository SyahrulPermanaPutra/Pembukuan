<?php

namespace App\Filament\Pages;

use App\Models\AuditLog;
use App\Models\BusinessLine;
use App\Models\Outlet;
use App\Models\ScheduleSlot;
use App\Models\Setting;
use App\Services\Jadwal\ScheduleGenerator;
use App\Support\IndonesianCalendar;
use App\Support\PanelAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Generate jadwal satu bulan untuk satu lini bisnis dari request karyawan + pemetaan tim
 * (lini berstasiun: kebutuhan per stasiun).
 */
class GenerateSchedule extends Page
{
    protected string $view = 'filament.pages.generate-schedule';

    /**
     * Manajer hanya melihat; halaman ini seluruhnya mengubah jadwal.
     */
    public static function canAccess(): bool
    {
        return PanelAccess::canWrite();
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static string|UnitEnum|null $navigationGroup = 'Jadwal';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Generate Jadwal';

    protected static ?string $title = 'Generate Jadwal';

    /** @var array{business_line_id?: int, year?: int, month?: int, leave_quota?: ?int} */
    public ?array $data = [];

    public function mount(): void
    {
        $next = now()->addMonthNoOverflow();

        $line = BusinessLine::resolve(request()->integer('line') ?: null);

        $this->form->fill([
            'business_line_id' => $line->id,
            'year' => $next->year,
            'month' => $next->month,
            'leave_quota' => Setting::leaveQuotaPerDay($line),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make()
                    ->columns(3)
                    ->schema([
                        Select::make('business_line_id')->label('Lini bisnis')->options(fn () => BusinessLine::options())->required()->live()
                            ->afterStateUpdated(fn (Set $set, $state) => $set('leave_quota', $state ? Setting::leaveQuotaPerDay(BusinessLine::find($state)) : null))
                            ->columnSpanFull(),
                        Select::make('month')->label('Bulan')->options(IndonesianCalendar::MONTHS)->required()->live(),
                        Select::make('year')
                            ->label('Tahun')
                            ->options(collect(range(now()->year - 1, now()->year + 1))->mapWithKeys(fn ($y) => [$y => (string) $y]))
                            ->required()
                            ->live(),
                        TextInput::make('leave_quota')
                            ->label('Kuota libur per hari (semua outlet lini ini)')
                            ->numeric()
                            ->minValue(1)
                            ->helperText('Maks. karyawan (total semua outlet) yang boleh libur di tanggal yang sama, siapa cepat dia dapat. Berlaku juga saat karyawan mengisi request; yang penuh harus lewat pengajuan perubahan. Kosong = tidak dibatasi.'),
                    ]),
            ]);
    }

    public function existingSlots(): int
    {
        $year = (int) ($this->data['year'] ?? 0);
        $month = (int) ($this->data['month'] ?? 0);
        $line = (int) ($this->data['business_line_id'] ?? 0);
        if (! $year || ! $month || ! $line) {
            return 0;
        }
        $start = IndonesianCalendar::monthStart($year, $month);

        return ScheduleSlot::query()->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->whereIn('outlet_id', Outlet::query()->select('id')->where('business_line_id', $line))->count();
    }

    public function generateAction(): Action
    {
        return Action::make('generate')
            ->label('Generate sekarang')
            ->icon(Heroicon::OutlinedArrowPath)
            ->requiresConfirmation()
            ->modalHeading('Generate jadwal?')
            ->modalDescription(fn () => $this->existingSlots() > 0
                ? 'Jadwal & catatan bulan ini yang sudah ada (termasuk edit manual & request dadakan) akan DIHAPUS dan disusun ulang.'
                : 'Jadwal akan disusun dari request karyawan dan pemetaan tim.')
            ->action(function (ScheduleGenerator $generator) {
                $data = $this->form->getState();
                $line = BusinessLine::findOrFail($data['business_line_id']);
                Setting::put(Setting::leaveQuotaKey($line), $data['leave_quota'] ? (string) (int) $data['leave_quota'] : null);

                $result = $generator->generateMonth((int) $data['year'], (int) $data['month'], $line);
                AuditLog::record('schedule_generated', sprintf('%04d-%02d', $data['year'], $data['month']).($line->isDefault() ? '' : " {$line->code}"), "{$result['slots']} slot, {$result['notes']} catatan");

                Notification::make()
                    ->title('Jadwal '.IndonesianCalendar::monthName((int) $data['month'])." {$data['year']} berhasil digenerate")
                    ->body("{$result['slots']} slot terisi/kosong, {$result['notes']} catatan (cek menu Catatan Generate).")
                    ->success()
                    ->send();

                $this->redirect(ScheduleOverview::getUrl(['year' => $data['year'], 'month' => $data['month'], 'line' => $line->id]));
            });
    }
}
