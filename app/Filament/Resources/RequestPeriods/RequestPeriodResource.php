<?php

namespace App\Filament\Resources\RequestPeriods;

use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\RequestPeriods\Pages\ManageRequestPeriods;
use App\Models\BusinessLine;
use App\Models\RequestPeriod;
use App\Support\IndonesianCalendar;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/**
 * Jendela waktu karyawan mengisi request untuk satu bulan jadwal, per lini bisnis.
 */
class RequestPeriodResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = RequestPeriod::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Jadwal';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Periode Request';

    protected static ?string $modelLabel = 'periode request';

    protected static ?string $pluralModelLabel = 'periode request';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('business_line_id')->label('Lini bisnis')->options(fn () => BusinessLine::options())
                    ->default(fn () => PanelLine::id())->required()->live()->columnSpanFull(),
                Select::make('month')->label('Bulan jadwal')->options(IndonesianCalendar::MONTHS)->required()->default(now()->addMonthNoOverflow()->month),
                Select::make('year')->label('Tahun')
                    ->options(collect(range(now()->year - 1, now()->year + 1))->mapWithKeys(fn ($y) => [$y => (string) $y]))
                    ->required()
                    ->default(now()->addMonthNoOverflow()->year)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('month', $get('month'))->where('business_line_id', $get('business_line_id')))
                    ->validationMessages(['unique' => 'Periode bulan ini sudah ada.']),
                DateTimePicker::make('opens_at')->label('Dibuka')->seconds(false)->required()->default(now()->startOfDay()),
                DateTimePicker::make('closes_at')->label('Ditutup')->seconds(false)->required()->after('opens_at')->default(now()->addDays(7)->endOfDay()),
                TextInput::make('note')->label('Catatan untuk karyawan')->maxLength(255)->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn ($query) => $query->orderByDesc('year')->orderByDesc('month'))
            ->columns([
                TextColumn::make('businessLine.name')->label('Lini bisnis')->badge()->color('gray'),
                TextColumn::make('month')->label('Bulan')->formatStateUsing(fn (RequestPeriod $r) => IndonesianCalendar::monthName($r->month).' '.$r->year),
                TextColumn::make('opens_at')->label('Dibuka')->dateTime('d M Y H:i'),
                TextColumn::make('closes_at')->label('Ditutup')->dateTime('d M Y H:i'),
                TextColumn::make('status')->badge()->state(fn (RequestPeriod $r) => $r->statusLabel())
                    ->color(fn (string $state) => match ($state) {
                        'Dibuka' => 'success', 'Belum dibuka' => 'gray', default => 'warning'
                    }),
            ])
            ->recordActions([
                Action::make('closeNow')
                    ->authorize(fn (): bool => PanelAccess::canWrite())
                    ->label('Tutup sekarang')
                    ->color('warning')
                    ->visible(fn (RequestPeriod $r) => $r->isOpenAt(now()))
                    ->requiresConfirmation()
                    ->action(fn (RequestPeriod $r) => $r->update(['closes_at' => now(), 'updated_by' => auth()->id()])),
                EditAction::make()->mutateDataUsing(fn (array $data) => $data + ['updated_by' => auth()->id()]),
                DeleteAction::make(),
            ]);
    }

    /**
     * Hanya data lini bisnis yang sedang dipilih di panel (PanelLine).
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('business_line_id', PanelLine::id());
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageRequestPeriods::route('/'),
        ];
    }
}
