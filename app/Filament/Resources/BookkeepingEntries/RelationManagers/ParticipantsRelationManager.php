<?php

namespace App\Filament\Resources\BookkeepingEntries\RelationManagers;

use App\Models\AuditLog;
use App\Models\BookkeepingEntryEmployee;
use App\Models\Employee;
use App\Services\Absensi\RecapAttendance;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Petugas rekap = shift kerja yang dibayar. Koreksi admin tercatat di audit log.
 */
class ParticipantsRelationManager extends RelationManager
{
    protected static string $relationship = 'participants';

    protected static ?string $title = 'Petugas';

    protected static ?string $modelLabel = 'petugas';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('employee_id')
                ->label('Karyawan')
                ->options(fn () => Employee::active()->forLine($this->getOwnerRecord()->outlet->business_line_id)->whereNotIn('id', $this->getOwnerRecord()->participants()->pluck('employee_id'))->orderBy('code')->pluck('code', 'id'))
                ->searchable()
                ->required(),
        ]);
    }

    /** @var array<int, array{state: string, label: string}>|null */
    private ?array $attendanceStatuses = null;

    /**
     * @return array{state: string, label: string}
     */
    private function attendanceStatus(BookkeepingEntryEmployee $participant): array
    {
        $this->attendanceStatuses ??= app(RecapAttendance::class)->statuses($this->getOwnerRecord());

        return $this->attendanceStatuses[$participant->employee_id] ?? ['state' => RecapAttendance::MISSING, 'label' => 'Belum absen'];
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['employee', 'outletShift']))
            ->columns([
                TextColumn::make('employee.code')->label('Kode')->weight('bold'),
                TextColumn::make('employee.name')->label('Nama'),
                TextColumn::make('outletShift.label')->label('Shift dikerjakan'),
                IconColumn::make('is_scheduled')->label('Terjadwal')->boolean(),
                TextColumn::make('attendance')->label('Absen')->badge()
                    ->state(fn (BookkeepingEntryEmployee $record) => $this->attendanceStatus($record)['label'])
                    ->color(fn (BookkeepingEntryEmployee $record) => match ($this->attendanceStatus($record)['state']) {
                        RecapAttendance::OK => 'success',
                        RecapAttendance::OTHER => 'warning',
                        default => 'danger',
                    })
                    ->tooltip(fn (BookkeepingEntryEmployee $record) => $this->attendanceStatus($record)['state'] === RecapAttendance::OTHER
                        ? 'Kemungkinan salah pilih shift: perbaiki lewat Absensi → "Salah pilih shift".' : null),
                TextColumn::make('confirmed_at')->label('Konfirmasi PIN')->dateTime('d M H:i')->placeholder('oleh admin'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->mutateDataUsing(function (array $data): array {
                        $entry = $this->getOwnerRecord();

                        return $data + [
                            'outlet_shift_id' => $entry->outlet_shift_id,
                            'work_date' => $entry->entry_date->toDateString(),
                            'is_scheduled' => false,
                        ];
                    })
                    ->after(function (BookkeepingEntryEmployee $record): void {
                        AuditLog::record('bookkeeping_participant_added', "bookkeeping_entry:{$record->bookkeeping_entry_id}", "employee:{$record->employee_id}");
                    }),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->after(function (BookkeepingEntryEmployee $record): void {
                        AuditLog::record('bookkeeping_participant_removed', "bookkeeping_entry:{$record->bookkeeping_entry_id}", "employee:{$record->employee_id}");
                    }),
            ]);
    }
}
