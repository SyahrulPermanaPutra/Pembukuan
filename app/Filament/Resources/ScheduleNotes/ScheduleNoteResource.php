<?php

namespace App\Filament\Resources\ScheduleNotes;

use App\Enums\ScheduleNoteType;
use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\ScheduleNotes\Pages\ListScheduleNotes;
use App\Models\ScheduleNote;
use App\Support\IndonesianCalendar;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Catatan generate jadwal: kekurangan staf, libur ditolak, request dadakan, edit admin, dst.
 */
class ScheduleNoteResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = ScheduleNote::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static string|UnitEnum|null $navigationGroup = 'Jadwal';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Catatan Generate';

    protected static ?string $modelLabel = 'catatan';

    protected static ?string $pluralModelLabel = 'catatan generate';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['outlet', 'employee']))
            ->defaultSort(fn (Builder $query) => $query->orderBy('date')->orderBy('type')->orderBy('id'))
            ->defaultGroup(Group::make('date')->label('Tanggal')->date())
            ->columns([
                TextColumn::make('type')->label('Tipe')->badge(),
                TextColumn::make('outlet.name')->label('Outlet')->placeholder('—'),
                TextColumn::make('employee.code')->label('Karyawan')->placeholder('—')->searchable(),
                TextColumn::make('message')->label('Keterangan')->wrap()->searchable(),
            ])
            ->filters([
                Filter::make('month')
                    ->schema([
                        Select::make('year')->label('Tahun')->options(fn () => collect(range(now()->year - 1, now()->year + 1))->mapWithKeys(fn ($y) => [$y => $y]))->default(now()->year),
                        Select::make('month')->label('Bulan')->options(IndonesianCalendar::MONTHS)->default(now()->month),
                    ])
                    ->query(function (Builder $query, array $data) {
                        if (! ($data['year'] ?? null) || ! ($data['month'] ?? null)) {
                            return $query;
                        }
                        $start = IndonesianCalendar::monthStart((int) $data['year'], (int) $data['month']);

                        return $query->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()]);
                    })
                    ->indicateUsing(fn (array $data) => ($data['year'] ?? null) && ($data['month'] ?? null)
                        ? IndonesianCalendar::monthName((int) $data['month']).' '.$data['year'] : null),
                SelectFilter::make('type')->label('Tipe')->options(ScheduleNoteType::class)->multiple(),
                SelectFilter::make('outlet_id')->label('Outlet')->relationship('outlet', 'name', fn ($query) => $query->forLine(PanelLine::id())),
            ]);
    }

    /**
     * Hanya data lini bisnis yang sedang dipilih di panel (PanelLine).
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->forLine(PanelLine::id());
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScheduleNotes::route('/'),
        ];
    }
}
