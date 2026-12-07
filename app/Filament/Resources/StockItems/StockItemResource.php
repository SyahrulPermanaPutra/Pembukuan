<?php

namespace App\Filament\Resources\StockItems;

use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\StockItems\Pages\ManageStockItems;
use App\Models\StockItem;
use App\Support\PanelAccess;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Master barang stok. Barang baru otomatis punya saldo 0 di semua outlet.
 */
class StockItemResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = StockItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Stok';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Barang';

    protected static ?string $modelLabel = 'barang';

    protected static ?string $pluralModelLabel = 'barang';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->label('Nama barang')->required()->maxLength(100)->unique(ignoreRecord: true),
                TextInput::make('unit')->label('Satuan')->required()->maxLength(20)->placeholder('pcs / kg / liter / pack')->datalist(['pcs', 'kg', 'gram', 'liter', 'ml', 'pack', 'botol', 'cup']),
                TextInput::make('category')->label('Kategori')->maxLength(50)->placeholder('Bahan baku / Kemasan'),
                TextInput::make('default_min_quantity')->label('Stok minimum default')->numeric()->minValue(0)->default(0)
                    ->helperText('Dipakai untuk outlet yang belum punya batas minimum sendiri (saat barang/outlet baru dibuat).'),
                TextInput::make('sort_order')->label('Urutan tampil')->numeric()->default(0),
                Toggle::make('is_active')->label('Aktif (tampil di portal & opname)')->default(true)->inline(false),
                Toggle::make('daily_count')->label('Hitung fisik harian (di form rekap, mis. degan)')->default(false)->inline(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn ($query) => $query->orderBy('sort_order')->orderBy('name'))
            ->columns([
                TextColumn::make('name')->label('Barang')->weight('bold')->searchable(),
                TextColumn::make('unit')->label('Satuan'),
                TextColumn::make('category')->label('Kategori')->placeholder('—')->searchable(),
                TextColumn::make('default_min_quantity')->label('Min. default')->numeric(decimalPlaces: 2, locale: 'id')->alignEnd(),
                ToggleColumn::make('is_active')->disabled(fn (): bool => PanelAccess::isReadOnly())->label('Aktif'),
                ToggleColumn::make('daily_count')->disabled(fn (): bool => PanelAccess::isReadOnly())->label('Hitung harian'),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Aktif'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageStockItems::route('/'),
        ];
    }
}
