<?php

namespace App\Filament\Resources\StationUsages;

use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\StationUsages\Pages\ListStationUsages;
use App\Models\StationCountItem;
use App\Services\Stok\Quantity;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Pemakaian Stasiun (lini berstasiun saja): hasil hitung sisa per stasiun per hari per barang.
 * Pakai = sisa awal + diterima - spoiled - wasted - sisa fisik; minus = sisa fisik lebih banyak dari catatan.
 * Hanya dibaca; diisi karyawan lewat portal (StationStock::submit).
 */
class StationUsageResource extends Resource
{
    use ManagerPageAccess {
        canAccess as managerCanAccess;
    }

    protected static ?string $model = StationCountItem::class;

    protected static ?string $slug = 'pemakaian-stasiun';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Stok';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Pemakaian Stasiun';

    protected static ?string $modelLabel = 'pemakaian stasiun';

    protected static ?string $pluralModelLabel = 'pemakaian stasiun';

    public static function canAccess(): bool
    {
        return static::managerCanAccess() && PanelLine::current()->usesStations();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $q = fn (string $field) => fn (StationCountItem $r) => Quantity::format($r->{$field});

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['item:id,name,unit', 'stationCount.station:id,name', 'stationCount.employee:id,code,name']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('station_counts.count_date')->orderBy('station_counts.station_id')->orderBy('station_count_items.id'))
            ->columns([
                TextColumn::make('stationCount.count_date')->label('Tanggal')->date('D, d M'),
                TextColumn::make('stationCount.station.name')->label('Stasiun'),
                TextColumn::make('item.name')->label('Barang')->weight('bold')
                    ->description(fn (StationCountItem $r) => $r->item->unit),
                TextColumn::make('opening')->label('Awal')->state($q('opening'))->alignEnd(),
                TextColumn::make('received')->label('Diterima')->state($q('received'))->alignEnd(),
                TextColumn::make('spoiled')->label('Spoiled')->state($q('spoiled'))->alignEnd()
                    ->color(fn (StationCountItem $r) => $r->spoiled > 0 ? 'danger' : null),
                TextColumn::make('wasted')->label('Wasted')->state($q('wasted'))->alignEnd()
                    ->color(fn (StationCountItem $r) => $r->wasted > 0 ? 'warning' : null),
                TextColumn::make('closing')->label('Sisa')->state($q('closing'))->alignEnd(),
                TextColumn::make('usage')->label('Pakai')->state($q('usage'))->alignEnd()->weight('bold')
                    ->color(fn (StationCountItem $r) => $r->usage < 0 ? 'danger' : null)
                    ->tooltip(fn (StationCountItem $r) => $r->usage < 0 ? 'Sisa fisik lebih banyak dari catatan (mis. barang diambil tanpa permintaan di aplikasi).' : null),
                TextColumn::make('stationCount.employee.name')->label('Dihitung')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('station')->label('Stasiun')
                    ->options(fn () => PanelLine::current()->stations()->orderBy('sort_order')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, $id) => $q->where('station_counts.station_id', $id))),
                SelectFilter::make('stock_item_id')->label('Barang')->relationship('item', 'name', fn ($query) => $query->forLine(PanelLine::id()))->searchable()->preload(),
            ])
            ->emptyStateHeading('Belum ada hitung sisa stasiun');
    }

    /**
     * Baris barang hitung sisa lini aktif; join station_counts untuk tanggal & outlet (bar tanggal di atas tabel).
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->join('station_counts', 'station_counts.id', '=', 'station_count_items.station_count_id')
            ->whereIn('station_counts.outlet_id', PanelLine::outletIds())
            ->select('station_count_items.*');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStationUsages::route('/'),
        ];
    }
}
