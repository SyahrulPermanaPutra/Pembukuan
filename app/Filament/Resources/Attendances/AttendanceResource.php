<?php

namespace App\Filament\Resources\Attendances;

use App\Enums\AttendanceType;
use App\Filament\Resources\Attendances\Pages\ListAttendances;
use App\Models\Attendance;
use App\Models\AuditLog;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Absen masuk & pulang karyawan dari HP. Admin hanya melihat & meninjau (tidak mengubah jam).
 */
class AttendanceResource extends Resource
{
    protected static ?string $model = Attendance::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static string|UnitEnum|null $navigationGroup = 'Jadwal';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Absensi';

    protected static ?string $modelLabel = 'absen';

    protected static ?string $pluralModelLabel = 'absensi';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Attendance::flagged()->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee:id,code,name', 'outlet:id,name', 'outletShift:id,label', 'reviewer:id,username']))
            ->defaultSort('recorded_at', 'desc')
            ->columns([
                TextColumn::make('work_date')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('employee.code')->label('Karyawan')->searchable()
                    ->description(fn (Attendance $r) => $r->employee->name),
                TextColumn::make('outlet.name')->label('Outlet')
                    ->description(fn (Attendance $r) => $r->outletShift->label),
                TextColumn::make('type')->label('Jenis')->badge()
                    ->color(fn (Attendance $r) => $r->type === AttendanceType::CheckIn ? 'success' : 'gray'),
                TextColumn::make('recorded_at')->label('Jam')->dateTime('H:i')->sortable(),
                TextColumn::make('timing')->label('Ketepatan')
                    ->state(fn (Attendance $r) => $r->timingLabel() ?? 'Tepat waktu')
                    ->color(fn (Attendance $r) => $r->timingLabel() ? 'warning' : 'success')->badge(),
                TextColumn::make('distance_m')->label('Jarak')->suffix(' m')->placeholder('—')->alignEnd(),
                IconColumn::make('schedule_slot_id')->label('Terjadwal')->boolean()
                    ->state(fn (Attendance $r) => $r->schedule_slot_id !== null),
                IconColumn::make('is_flagged')->label('Tinjau')->boolean()
                    ->trueIcon('heroicon-o-exclamation-triangle')->trueColor('warning')->falseColor('gray')
                    ->tooltip(fn (Attendance $r) => $r->flag_reason ?? ($r->reviewed_at ? "Ditinjau {$r->reviewer?->username} {$r->reviewed_at->format('d M H:i')}" : null)),
            ])
            ->filters([
                Filter::make('is_flagged')->label('Hanya yang perlu ditinjau')->query(fn (Builder $query) => $query->where('is_flagged', true))->toggle(),
                SelectFilter::make('outlet_id')->label('Outlet')->relationship('outlet', 'name'),
                SelectFilter::make('employee_id')->label('Karyawan')->relationship('employee', 'code')->searchable()->preload(),
                SelectFilter::make('type')->label('Jenis')->options(AttendanceType::class),
                Filter::make('late')->label('Terlambat / pulang awal')
                    ->query(fn (Builder $query) => $query->where(fn ($q) => $q->whereNotNull('late_minutes')->orWhereNotNull('early_minutes')))->toggle(),
                Filter::make('date')
                    ->schema([
                        DatePicker::make('from')->label('Dari'),
                        DatePicker::make('until')->label('Sampai'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->where('work_date', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->where('work_date', '<=', $d))),
            ])
            ->recordActions([
                Action::make('review')
                    ->label('Tandai sudah ditinjau')
                    ->icon(Heroicon::OutlinedCheck)
                    ->visible(fn (Attendance $r) => $r->is_flagged)
                    ->requiresConfirmation()
                    ->modalDescription(fn (Attendance $r) => $r->flag_reason)
                    ->action(function (Attendance $record) {
                        $record->update(['is_flagged' => false, 'reviewed_by' => auth()->id(), 'reviewed_at' => now()]);
                        AuditLog::record('attendance_reviewed', "attendance:{$record->id}", $record->flag_reason);
                        Notification::make()->title('Absen ditandai sudah ditinjau')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAttendances::route('/'),
        ];
    }
}
