<?php

namespace App\Filament\Resources\BookkeepingEntries\Tables;

use App\Models\BookkeepingEntry;
use App\Models\PayrollPayment;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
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

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['outlet', 'outletShift', 'participants.employee:id,code', 'creator', 'submitter:id,code']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('entry_date')->orderByDesc('outlet_shift_id'))
            ->columns([
                TextColumn::make('entry_date')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('outlet.name')->label('Outlet')->searchable(),
                TextColumn::make('outletShift.label')->label('Shift')->badge(),
                TextColumn::make('participants')->label('Petugas')
                    ->state(fn (BookkeepingEntry $record) => $record->participants->pluck('employee.code')->implode(', ') ?: '—'),
                TextColumn::make('submitter.code')->label('Dikirim oleh')->toggleable()
                    ->state(fn (BookkeepingEntry $record) => $record->submitter?->code ?? $record->creator?->username ?? '—')
                    ->description(fn (BookkeepingEntry $record) => $record->distance_m !== null ? "±{$record->distance_m} m dari outlet" : ($record->submitter ? 'lokasi tidak ada' : null)),
                IconColumn::make('is_flagged')->label('Tinjau')->boolean()->trueIcon('heroicon-o-exclamation-triangle')->trueColor('warning')->falseColor('gray')
                    ->tooltip(fn (BookkeepingEntry $record) => $record->flag_reason),
                TextColumn::make('start_time')->label('Jam')->formatStateUsing(fn (BookkeepingEntry $record) => substr((string) $record->start_time, 0, 5).'–'.substr((string) $record->end_time, 0, 5))->toggleable(),
                $money('transaksi', 'Transaksi'),
                ...collect(BookkeepingEntry::RECEIPT_FIELDS)
                    ->map(fn (string $label, string $name) => $money($name, $label)->toggleable(isToggledHiddenByDefault: ! in_array($name, ['cash', 'qris'])))
                    ->values()->all(),
                $money('selisih', 'Selisih')->color(fn (int $state) => $state === 0 ? 'success' : 'danger')->weight('bold'),
                TextColumn::make('creator.username')->label('Diisi oleh')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Diinput')->dateTime('d M H:i')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('outlet_id')->label('Outlet')->relationship('outlet', 'name'),
                Filter::make('entry_date')
                    ->schema([
                        DatePicker::make('from')->label('Dari'),
                        DatePicker::make('until')->label('Sampai'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->where('entry_date', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->where('entry_date', '<=', $d))),
                Filter::make('is_flagged')->label('Hanya yang perlu ditinjau')->query(fn (Builder $query) => $query->where('is_flagged', true))->toggle(),
                Filter::make('selisih')->label('Hanya yang ada selisih')->query(fn (Builder $query) => $query->where('selisih', '!=', 0))->toggle(),
            ])
            ->recordActions([
                // Rekap pada tanggal yang gajinya sudah dibayar terkunci.
                EditAction::make()->hidden(fn (BookkeepingEntry $record) => PayrollPayment::covers($record->entry_date)),
            ]);
    }
}
