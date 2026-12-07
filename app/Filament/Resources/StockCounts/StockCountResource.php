<?php

namespace App\Filament\Resources\StockCounts;

use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\StockCounts\Pages\ListStockCounts;
use App\Models\StockCount;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Hasil stok opname mingguan: stok catatan vs fisik per barang, dan pemakaian sejak opname sebelumnya.
 */
class StockCountResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = StockCount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Stok';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Hasil Opname';

    protected static ?string $modelLabel = 'opname';

    protected static ?string $pluralModelLabel = 'hasil opname';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['outlet', 'employee', 'user'])
                ->withCount(['items', 'items as mismatched_count' => fn ($q) => $q->where('difference', '!=', 0)])
                ->withCount(['items as missing_count' => fn ($q) => $q->where('difference', '<', 0)]))
            ->defaultSort('count_date', 'desc')
            ->columns([
                TextColumn::make('count_date')->label('Tanggal')->date('l, d M Y')->sortable(),
                TextColumn::make('outlet.name')->label('Outlet'),
                TextColumn::make('counter')->label('Dihitung oleh')->state(fn (StockCount $r) => $r->counterLabel()),
                TextColumn::make('items_count')->label('Barang')->alignCenter(),
                TextColumn::make('mismatched_count')->label('Ada selisih')->alignCenter()->badge()
                    ->color(fn (int $state) => $state ? 'warning' : 'success'),
                TextColumn::make('missing_count')->label('Fisik kurang')->alignCenter()->badge()
                    ->color(fn (int $state) => $state ? 'danger' : 'success'),
                TextColumn::make('note')->label('Catatan')->placeholder('—')->limit(40)->toggleable(),
            ])
            ->filters([
                SelectFilter::make('outlet_id')->label('Outlet')->relationship('outlet', 'name', fn ($query) => $query->forLine(PanelLine::id())),
                Filter::make('mismatched')->label('Hanya yang ada selisih')
                    ->query(fn (Builder $query) => $query->whereHas('items', fn ($q) => $q->where('difference', '!=', 0))),
            ])
            ->recordActions([
                Action::make('details')
                    ->label('Rincian')
                    ->icon(Heroicon::OutlinedEye)
                    ->modalHeading(fn (StockCount $r) => "Opname {$r->outlet->name} · {$r->count_date->translatedFormat('d M Y')}")
                    ->modalWidth('4xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalContent(fn (StockCount $r) => view('filament.stock-count-details', [
                        'count' => $r->load('items.item'),
                    ])),
            ]);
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
            'index' => ListStockCounts::route('/'),
        ];
    }
}
