<?php

namespace App\Filament\Resources\PinChangeRequests;

use App\Enums\PinRequestStatus;
use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\PinChangeRequests\Pages\ListPinChangeRequests;
use App\Models\AuditLog;
use App\Models\PinChangeRequest;
use App\Services\Auth\EmployeePinVerifier;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Approval pengajuan ganti PIN dari portal karyawan.
 */
class PinChangeRequestResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = PinChangeRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Approval PIN';

    protected static ?string $modelLabel = 'pengajuan PIN';

    protected static ?string $pluralModelLabel = 'pengajuan ganti PIN';

    public static function getNavigationBadge(): ?string
    {
        $pending = static::getEloquentQuery()->where('status', PinRequestStatus::Pending)->count();

        return $pending ? (string) $pending : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['employee', 'decider']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('employee.code')->label('Kode')->weight('bold')->searchable(),
                TextColumn::make('employee.name')->label('Nama')
                    ->description(fn (PinChangeRequest $record): ?string => $record->employee?->is_active ? null : 'Karyawan nonaktif'),
                TextColumn::make('status')->badge(),
                TextColumn::make('created_at')->label('Diajukan')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('decided_at')->label('Diputuskan')->dateTime('d M Y H:i')->placeholder('—'),
                TextColumn::make('decider.username')->label('Oleh')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(PinRequestStatus::class)->default(PinRequestStatus::Pending->value),
            ])
            ->recordActions([
                Action::make('approve')
                    ->authorize(fn (): bool => PanelAccess::canWrite())
                    ->label('Setujui')
                    ->color('success')
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->visible(fn (PinChangeRequest $record) => $record->status === PinRequestStatus::Pending)
                    ->requiresConfirmation()
                    ->action(fn (PinChangeRequest $record) => self::decide($record, PinRequestStatus::Approved)),
                Action::make('reject')
                    ->authorize(fn (): bool => PanelAccess::canWrite())
                    ->label('Tolak')
                    ->color('danger')
                    ->visible(fn (PinChangeRequest $record) => $record->status === PinRequestStatus::Pending)
                    ->requiresConfirmation()
                    ->action(fn (PinChangeRequest $record) => self::decide($record, PinRequestStatus::Rejected)),
            ]);
    }

    public static function decide(PinChangeRequest $request, PinRequestStatus $decision): void
    {
        // Karyawan nonaktif tetap ditolak saat login meski PIN-nya sudah diganti; jangan biarkan admin mengira masalah selesai.
        if ($decision === PinRequestStatus::Approved && ! $request->employee->is_active) {
            Notification::make()
                ->title("{$request->employee->code} sedang nonaktif")
                ->body('Aktifkan karyawan dulu di menu Karyawan, lalu setujui pengajuan ini.')
                ->danger()
                ->send();

            return;
        }

        $decided = DB::transaction(function () use ($request, $decision): bool {
            // Kunci & cek ulang agar dua admin yang memutuskan bersamaan tidak memprosesnya dua kali.
            $locked = PinChangeRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PinRequestStatus::Pending) {
                return false;
            }
            if ($decision === PinRequestStatus::Approved) {
                $locked->employee->forceFill(['pin' => $locked->new_pin_hash])->save();
                app(EmployeePinVerifier::class)->clearFailures($locked->employee);
            }
            $locked->update(['status' => $decision, 'decided_at' => now(), 'decided_by' => auth()->id()]);

            return true;
        });
        if (! $decided) {
            Notification::make()->title('Pengajuan ini sudah diputuskan')->warning()->send();

            return;
        }

        AuditLog::record($decision === PinRequestStatus::Approved ? 'pin_change_approved' : 'pin_change_rejected', "employee:{$request->employee_id}");
        Notification::make()
            ->title($decision === PinRequestStatus::Approved ? "PIN {$request->employee->code} diperbarui" : 'Pengajuan ditolak')
            ->success()
            ->send();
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
            'index' => ListPinChangeRequests::route('/'),
        ];
    }
}
