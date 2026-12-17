<?php

namespace App\Filament\Resources\OvertimeRequests;

use App\Enums\OvertimeStatus;
use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\OvertimeRequests\Pages\ListOvertimeRequests;
use App\Models\OvertimeRequest;
use App\Services\Absensi\OvertimeReview;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Approval lembur dadakan yang diajukan karyawan saat absen pulang (lini dengan absen pulang: Rubana, Tiada Tara).
 * Owner menyetujui (menit boleh dikurangi) atau menolak; manajer hanya melihat. Lihat OvertimeReview.
 */
class OvertimeRequestResource extends Resource
{
    use ManagerPageAccess {
        canAccess as managerCanAccess;
    }

    /**
     * Lini Degan tidak memakai absen pulang, jadi tidak ada lembur dadakan.
     */
    public static function canAccess(): bool
    {
        return static::managerCanAccess() && ! PanelLine::current()->isDefault();
    }

    protected static ?string $model = OvertimeRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Absensi';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Approval Lembur';

    protected static ?string $modelLabel = 'lembur';

    protected static ?string $pluralModelLabel = 'lembur';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->pending()->count();

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Lembur menunggu persetujuan owner';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'outlet', 'outletShift', 'orderer', 'decider', 'attendance']))
            ->defaultSort(fn (Builder $query) => $query
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('work_date')->orderByDesc('id'))
            ->columns([
                TextColumn::make('work_date')->label('Tanggal')->date('D, d M Y')->sortable()
                    ->description(fn (OvertimeRequest $r) => $r->outletShift->label.' · '.$r->outlet->name),
                TextColumn::make('employee.name')->label('Karyawan')->weight('bold')->searchable()
                    ->description(fn (OvertimeRequest $r) => 'Pulang '.$r->attendance->recorded_at->format('H:i')),
                TextColumn::make('minutes')->label('Lembur')
                    ->formatStateUsing(fn (int $state) => OvertimeRequest::duration($state))
                    ->description(fn (OvertimeRequest $r) => $r->approved_minutes !== null && $r->approved_minutes !== $r->minutes
                        ? 'Disetujui '.OvertimeRequest::duration($r->approved_minutes) : null),
                TextColumn::make('orderer.name')->label('Disuruh oleh'),
                TextColumn::make('reason')->label('Alasan')->wrap(),
                TextColumn::make('status')->label('Status')->badge()
                    ->description(fn (OvertimeRequest $r) => $r->decided_at
                        ? trim($r->decider?->name.' · '.$r->decided_at->translatedFormat('d M H:i').($r->decision_note ? ' · '.$r->decision_note : ''), ' ·')
                        : null),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(OvertimeStatus::class),
                SelectFilter::make('employee_id')->label('Karyawan')
                    ->relationship('employee', 'name', fn ($query) => $query->whereIn('employees.id', PanelLine::employeeIds()))->searchable()->preload(),
            ])
            ->recordActions([
                Action::make('approve')
                    ->authorize(fn (): bool => PanelAccess::isOwner())
                    ->visible(fn (OvertimeRequest $r): bool => $r->status === OvertimeStatus::Pending)
                    ->label('Setujui')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->modalHeading('Setujui lembur')
                    ->fillForm(fn (OvertimeRequest $r) => ['minutes' => $r->minutes])
                    ->schema([
                        TextInput::make('minutes')->label('Menit lembur yang disetujui')->integer()->required()->minValue(1)
                            ->maxValue(fn (OvertimeRequest $r) => $r->minutes)
                            ->helperText(fn (OvertimeRequest $r) => 'Diajukan '.OvertimeRequest::duration($r->minutes).'. Kurangi bila lemburnya tidak selama itu.'),
                        TextInput::make('note')->label('Catatan (opsional, dilihat karyawan)')->maxLength(255),
                    ])
                    ->action(fn (OvertimeRequest $record, array $data) => static::run(
                        fn () => app(OvertimeReview::class)->approve($record, auth()->user(), (int) $data['minutes'], $data['note'] ?: null),
                        'Lembur disetujui',
                    )),
                Action::make('reject')
                    ->authorize(fn (): bool => PanelAccess::isOwner())
                    ->visible(fn (OvertimeRequest $r): bool => $r->status === OvertimeStatus::Pending)
                    ->label('Tolak')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('danger')
                    ->modalHeading('Tolak lembur')
                    ->schema([TextInput::make('note')->label('Alasan penolakan (dilihat karyawan)')->required()->maxLength(255)])
                    ->action(fn (OvertimeRequest $record, array $data) => static::run(
                        fn () => app(OvertimeReview::class)->reject($record, auth()->user(), $data['note']),
                        'Lembur ditolak',
                    )),
            ])
            ->emptyStateHeading('Belum ada pengajuan lembur');
    }

    /**
     * Jalankan keputusan owner; pesan penolakan (mis. gaji sudah dibayar) tampil sebagai notifikasi.
     */
    private static function run(callable $decide, string $success): void
    {
        try {
            $decide();
            Notification::make()->title($success)->success()->send();
        } catch (ValidationException $e) {
            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
        }
    }

    /**
     * Hanya data lini bisnis yang sedang dipilih di panel (PanelLine).
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('outlet_id', PanelLine::outletIds());
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOvertimeRequests::route('/'),
        ];
    }
}
