<?php

namespace App\Filament\Resources\StockLosses;

use App\Enums\StockLossType;
use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\StockLosses\Pages\ListStockLosses;
use App\Models\StockLoss;
use App\Services\Stok\Quantity;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Rusak & Terbuang (lini berstasiun saja): laporan Spoiled / Wasted dari karyawan stasiun, lengkap dengan
 * alasan & foto bukti. Hanya dibaca; laporan dibuat dari portal (StationLoss).
 */
class StockLossResource extends Resource
{
    use ManagerPageAccess {
        canAccess as managerCanAccess;
    }

    protected static ?string $model = StockLoss::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrash;

    protected static string|UnitEnum|null $navigationGroup = 'Stok';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Rusak & Terbuang';

    protected static ?string $modelLabel = 'laporan rusak/terbuang';

    protected static ?string $pluralModelLabel = 'rusak & terbuang';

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
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['item:id,name,unit', 'station:id,name', 'employee:id,code,name', 'outletShift:id,label']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M H:i')->sortable()
                    ->description(fn (StockLoss $r) => $r->outletShift?->label),
                TextColumn::make('type')->label('Jenis')->badge(),
                TextColumn::make('item.name')->label('Barang')->weight('bold')->searchable()
                    ->description(fn (StockLoss $r) => Quantity::format($r->quantity).' '.$r->item->unit),
                TextColumn::make('station.name')->label('Stasiun'),
                TextColumn::make('employee.name')->label('Karyawan')->searchable()
                    ->description(fn (StockLoss $r) => $r->employee->code),
                TextColumn::make('reason')->label('Alasan')->wrap(),
                ImageColumn::make('photo')->label('Foto')
                    ->state(fn (StockLoss $r) => $r->photoUrl())
                    ->imageHeight(48)->checkFileExistence(false)
                    ->url(fn (StockLoss $r) => $r->photoUrl(), shouldOpenInNewTab: true),
            ])
            ->filters([
                SelectFilter::make('type')->label('Jenis')->options(StockLossType::class),
                SelectFilter::make('station_id')->label('Stasiun')->relationship('station', 'name', fn ($query) => $query->where('business_line_id', PanelLine::id())),
                SelectFilter::make('employee_id')->label('Karyawan')->relationship('employee', 'name', fn ($query) => $query->whereIn('employees.id', PanelLine::employeeIds()))->searchable()->preload(),
                SelectFilter::make('stock_item_id')->label('Barang')->relationship('item', 'name', fn ($query) => $query->forLine(PanelLine::id()))->searchable()->preload(),
            ])
            ->emptyStateHeading('Belum ada laporan rusak/terbuang');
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
            'index' => ListStockLosses::route('/'),
        ];
    }
}
