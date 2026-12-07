<?php

namespace App\Filament\Resources\ShiftChangeRequests;

use App\Enums\ShiftChangeStatus;
use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\ShiftChangeRequests\Pages\ListShiftChangeRequests;
use App\Models\Employee;
use App\Models\ShiftChangeRequest;
use App\Services\Jadwal\ShiftChangeService;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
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
 * Pengajuan perubahan jadwal dari karyawan (libur dadakan / pindah shift) yang perlu diputuskan.
 */
class ShiftChangeRequestResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = ShiftChangeRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static string|UnitEnum|null $navigationGroup = 'Jadwal';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Pengajuan Perubahan';

    protected static ?string $modelLabel = 'pengajuan';

    protected static ?string $pluralModelLabel = 'pengajuan perubahan';

    public static function getNavigationBadge(): ?string
    {
        $pending = static::getEloquentQuery()->where('status', ShiftChangeStatus::Pending)->count();

        return $pending ? (string) $pending : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['employee.teamOutlet', 'substitute']))
            ->defaultSort('date')
            ->columns([
                TextColumn::make('date')->label('Tanggal')->date('D, d M Y')->sortable(),
                TextColumn::make('employee.code')->label('Karyawan')->weight('bold')->searchable(),
                TextColumn::make('employee.teamOutlet.name')->label('Tim')->placeholder('—'),
                TextColumn::make('requested_shift')->label('Menjadi')->badge()->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->color(fn (string $state) => $state === 'libur' ? 'danger' : 'info'),
                TextColumn::make('reason')->label('Alasan')->wrap()->limit(60),
                TextColumn::make('status')->badge(),
                TextColumn::make('substitute.code')->label('Pengganti')->placeholder('—'),
                TextColumn::make('created_at')->label('Diajukan')->since()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(ShiftChangeStatus::class)->default(ShiftChangeStatus::Pending->value),
            ])
            ->recordActions([
                Action::make('approve')
                    ->authorize(fn (): bool => PanelAccess::canWrite())
                    ->label('Setujui')
                    ->color('success')
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->visible(fn (ShiftChangeRequest $r) => $r->isPending() && $r->date->toDateString() >= today()->toDateString())
                    ->fillForm(fn (ShiftChangeRequest $r) => ['substitute_employee_id' => app(ShiftChangeService::class)->suggestedSubstitute($r)?->id])
                    ->schema([
                        Select::make('substitute_employee_id')
                            ->label('Pengganti untuk slot yang ditinggal')
                            ->helperText('Terisi otomatis dengan kandidat terbaik (free, tidak bentrok KRS, satu tim). Kosongkan bila slot dibiarkan kosong / pengganti dipilih otomatis.')
                            ->options(fn (ShiftChangeRequest $r) => Employee::active()->forLine($r->employee->business_line_id)->whereKeyNot($r->employee_id)->orderBy('code')->pluck('code', 'id'))
                            ->searchable(),
                        TextInput::make('note')->label('Catatan')->maxLength(255),
                    ])
                    ->action(function (ShiftChangeRequest $record, array $data) {
                        try {
                            app(ShiftChangeService::class)->approve($record, auth()->user(), $data['substitute_employee_id'] ?? null, $data['note'] ?? null);
                        } catch (ValidationException $e) {
                            Notification::make()->title('Tidak bisa disetujui')->body(collect($e->errors())->flatten()->first())->danger()->send();

                            return;
                        }
                        Notification::make()->title('Pengajuan disetujui, jadwal diperbarui')->success()->send();
                    }),
                Action::make('reject')
                    ->authorize(fn (): bool => PanelAccess::canWrite())
                    ->label('Tolak')
                    ->color('danger')
                    ->visible(fn (ShiftChangeRequest $r) => $r->isPending())
                    ->schema([TextInput::make('note')->label('Alasan penolakan')->maxLength(255)])
                    ->action(function (ShiftChangeRequest $record, array $data) {
                        try {
                            app(ShiftChangeService::class)->reject($record, auth()->user(), $data['note'] ?? null);
                        } catch (ValidationException $e) {
                            Notification::make()->title('Tidak bisa ditolak')->body(collect($e->errors())->flatten()->first())->danger()->send();

                            return;
                        }
                        Notification::make()->title('Pengajuan ditolak')->success()->send();
                    }),
            ]);
    }

    /**
     * Hanya data lini bisnis yang sedang dipilih di panel (PanelLine).
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('employee_id', PanelLine::employeeIds());
    }

    public static function getPages(): array
    {
        return [
            'index' => ListShiftChangeRequests::route('/'),
        ];
    }
}
