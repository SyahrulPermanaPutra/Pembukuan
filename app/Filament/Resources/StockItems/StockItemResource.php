<?php

namespace App\Filament\Resources\StockItems;

use App\Filament\Resources\PosMenus\PosMenuResource;
use App\Filament\Resources\StockItems\Pages\ManageStockItems;
use App\Models\StockItem;
use App\Support\PanelAccess;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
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
                TextInput::make('recipe_unit')->label('Satuan di resep')->maxLength(20)->placeholder('Kosong = sama dengan satuan stok')
                    ->datalist(['pcs', 'gram', 'ml'])->live(onBlur: true)
                    ->helperText('Satuan kecil untuk takaran resep, mis. gram untuk gula, pcs untuk sedotan.'),
                TextInput::make('recipe_unit_per_unit')->label('Isi 1 satuan stok')->numeric()->minValue(0.0001)
                    ->required(fn (Get $get): bool => filled($get('recipe_unit')))
                    ->visible(fn (Get $get): bool => filled($get('recipe_unit')))
                    ->suffix(fn (Get $get): string => (string) $get('recipe_unit'))
                    ->helperText('Mis. gula 1 kg = 1000 gram, sedotan 1 pack = 100 pcs.'),
                TextInput::make('category')->label('Kategori')->maxLength(50)->placeholder('Bahan baku / Kemasan'),
                TextInput::make('default_min_quantity')->label('Stok minimum default')->numeric()->minValue(0)->default(0)
                    ->helperText('Dipakai untuk outlet yang belum punya batas minimum sendiri (saat barang/outlet baru dibuat).'),
                TextInput::make('sort_order')->label('Urutan tampil')->numeric()->default(0),
                Toggle::make('is_active')->label('Aktif (tampil di portal & opname)')->default(true)->inline(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn ($query) => $query->orderBy('sort_order')->orderBy('name'))
            ->columns([
                TextColumn::make('name')->label('Barang')->weight('bold')->searchable(),
                TextColumn::make('unit')->label('Satuan'),
                TextColumn::make('recipe_unit')->label('Satuan resep')->placeholder('—')
                    ->formatStateUsing(fn (StockItem $record): string => "{$record->recipe_unit} (1 {$record->unit} = ".PosMenuResource::number((float) $record->recipe_unit_per_unit)." {$record->recipe_unit})"),
                TextColumn::make('category')->label('Kategori')->placeholder('—')->searchable(),
                TextColumn::make('default_min_quantity')->label('Min. default')->numeric(decimalPlaces: 2, locale: 'id')->alignEnd(),
                ToggleColumn::make('is_active')->disabled(fn (): bool => PanelAccess::isReadOnly())->label('Aktif'),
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
