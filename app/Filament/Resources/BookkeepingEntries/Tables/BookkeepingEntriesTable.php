<?php

namespace App\Filament\Resources\BookkeepingEntries\Tables;

use App\Filament\Resources\BookkeepingEntries\Actions\ApproveAction;
use App\Filament\Resources\BookkeepingEntries\Actions\CrossCheckAction;
use App\Filament\Resources\BookkeepingEntries\Actions\SyncPosAction;
use App\Models\BookkeepingEntry;
use App\Services\Absensi\RecapAttendance;
use App\Support\PanelAccess;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BookkeepingEntriesTable
{
    public static function configure(Table $table): Table
    {
        $money = fn (string $name, string $label) => TextColumn::make($name)
            ->label($label)
            ->money('IDR', decimalPlaces: 0)
            ->alignEnd()
            ->sortable()
            ->summarize(Sum::make()->money('IDR', decimalPlaces: 0)->label(''));

        // Status absen petugas per rekap, dihitung sekali per baris (kolom & tooltip memakai hasil yang sama).
        $memo = new \WeakMap;
        $mismatches = fn (BookkeepingEntry $record) => $memo[$record] ??= collect(app(RecapAttendance::class)->statuses($record))
            ->reject(fn (array $s) => $s['state'] === RecapAttendance::OK);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['outlet', 'outletShift', 'participants.employee:id,code', 'creator', 'submitter:id,code', 'managerReviewer:id,name'])->withCount('checks'))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('entry_date')->orderByDesc('outlet_shift_id'))
            ->columns([
                TextColumn::make('entry_date')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('outlet.name')->label('Outlet')->searchable(),
                TextColumn::make('outletShift.label')->label('Shift')->badge(),
                TextColumn::make('participants')->label('Petugas')
                    ->state(fn (BookkeepingEntry $record) => $record->participants->pluck('employee.code')->implode(', ') ?: '—'),
                TextColumn::make('attendance_match')->label('Absen petugas')->badge()
                    ->state(fn (BookkeepingEntry $record) => $mismatches($record)->isEmpty() ? 'Lengkap' : $mismatches($record)->count().' tidak cocok')
                    ->color(fn (string $state) => $state === 'Lengkap' ? 'success' : 'danger')
                    ->tooltip(fn (BookkeepingEntry $record) => $mismatches($record)
                        ->map(fn (array $s, int $employeeId) => $record->participants->firstWhere('employee_id', $employeeId)?->employee?->code.': '.$s['label'])
                        ->implode(' · ') ?: null),
                TextColumn::make('submitter.code')->label('Dikirim oleh')->toggleable()
                    ->state(fn (BookkeepingEntry $record) => $record->submitter?->code ?? $record->creator?->username ?? '—')
                    ->description(fn (BookkeepingEntry $record) => $record->distance_m !== null ? "±{$record->distance_m} m dari outlet" : ($record->submitter ? 'lokasi tidak ada' : null)),
                IconColumn::make('is_flagged')->label('Tinjau')->boolean()->trueIcon('heroicon-o-exclamation-triangle')->trueColor('warning')->falseColor('gray')
                    ->tooltip(fn (BookkeepingEntry $record) => $record->flag_reason),
                IconColumn::make('warning_reason')->label('Peringatan')
                    ->state(fn (BookkeepingEntry $record) => $record->warning_reason !== null)->boolean()
                    ->trueIcon('heroicon-o-information-circle')->trueColor('info')->falseIcon('heroicon-o-minus')->falseColor('gray')
                    ->tooltip(fn (BookkeepingEntry $record) => $record->warning_reason),
                TextColumn::make('manager_reviewed_at')->label('Krosscek')->badge()
                    ->state(fn (BookkeepingEntry $record) => $record->isReviewed()
                        ? 'Ditinjau manajer'
                        : ($record->checks_count ? $record->checks_count.'/'.count(BookkeepingEntry::checkSections()).' cocok' : 'Belum'))
                    ->color(fn (BookkeepingEntry $record) => match (true) {
                        $record->isReviewed() => 'success',
                        $record->checks_count > 0 => 'warning',
                        default => 'gray',
                    })
                    ->description(fn (BookkeepingEntry $record) => $record->isReviewed()
                        ? "{$record->managerReviewer?->name} · {$record->manager_reviewed_at->translatedFormat('d M H:i')}"
                        : null),
                TextColumn::make('manager_notes')->label('Catatan manajer')->color('danger')->wrap()
                    ->state(fn (BookkeepingEntry $record) => collect($record->managerNotes())->map(fn (string $note, string $label) => "{$label}: {$note}")->values()->all() ?: null)
                    ->listWithLineBreaks()->placeholder('—'),
                TextColumn::make('start_time')->label('Jam')->formatStateUsing(fn (BookkeepingEntry $record) => substr((string) $record->start_time, 0, 5).'–'.substr((string) $record->end_time, 0, 5))->toggleable(),
                $money('transaksi', 'Transaksi')
                    ->description(fn (BookkeepingEntry $record) => $record->pos_synced_at ? "POS · {$record->pos_transaction_count} trx" : 'manual')
                    ->tooltip(fn (BookkeepingEntry $record) => $record->pos_synced_at ? 'Diambil dari POS '.$record->pos_synced_at->translatedFormat('d M H:i') : 'Diketik manual'),
                ...collect(BookkeepingEntry::RECEIPT_FIELDS)
                    ->map(fn (string $label, string $name) => $money($name, $label)->toggleable(isToggledHiddenByDefault: ! in_array($name, ['cash', 'qris']))
                        ->description(fn (BookkeepingEntry $record) => array_key_exists($name, BookkeepingEntry::checkSections()) ? $record->{"{$name}_note"} : null))
                    ->values()->all(),
                $money('selisih', 'Selisih')->color(fn (int $state) => $state === 0 ? 'success' : 'danger')->weight('bold'),
                TextColumn::make('creator.username')->label('Diisi oleh')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Diinput')->dateTime('d M H:i')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                // Outlet & bulan dipilih lewat bar di atas tabel (OutletMonthScope).
                Filter::make('is_flagged')->label('Hanya yang perlu ditinjau')->query(fn (Builder $query) => $query->where('is_flagged', true))->toggle(),
                Filter::make('not_reviewed')->label('Hanya yang belum ditinjau manajer')->query(fn (Builder $query) => $query->notReviewed())->toggle(),
                Filter::make('reviewed_pending')->label('Siap disetujui (sudah ditinjau, masih perlu ditinjau)')
                    ->query(fn (Builder $query) => $query->where('is_flagged', true)->whereNotNull('manager_reviewed_at'))->toggle(),
                Filter::make('attendance_mismatch')->label('Ada petugas belum absen / salah shift')
                    ->query(fn (Builder $query) => RecapAttendance::scopeEntriesWithMismatch($query))->toggle(),
                Filter::make('selisih')->label('Hanya yang ada selisih')->query(fn (Builder $query) => $query->where('selisih', '!=', 0))->toggle(),
            ])
            ->recordActions([
                CrossCheckAction::make(),
                ApproveAction::make(),
                SyncPosAction::make(),
                // Rekap pada tanggal yang gajinya sudah dibayar terkunci.
                EditAction::make()->hidden(fn (BookkeepingEntry $record) => $record->isPayrollLocked()),
                ViewAction::make()->visible(fn (BookkeepingEntry $record) => ! PanelAccess::isOwner() || $record->isPayrollLocked()),
            ])
            ->toolbarActions([
                ApproveAction::bulk(),
            ]);
    }
}
