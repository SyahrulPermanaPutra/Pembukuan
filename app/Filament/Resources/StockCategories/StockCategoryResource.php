<?php

namespace App\Filament\Resources\StockCategories;

use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\StockCategories\Pages\ManageStockCategories;
use App\Models\StockCategory;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/**
 * Kategori barang lini aktif di panel. Urutan (geser baris) = urutan kelompok di form barang masuk & opname.
 * Hapus kategori: barangnya tetap ada, pindah ke kelompok "Lainnya".
 */
class StockCategoryResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = StockCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Stok';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Kategori Barang';

    protected static ?string $modelLabel = 'kategori barang';

    protected static ?string $pluralModelLabel = 'kategori barang';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Hidden::make('business_line_id')->default(fn () => PanelLine::id()),
            Hidden::make('sort_order')->default(fn () => (int) StockCategory::where('business_line_id', PanelLine::id())->max('sort_order') + 1),
            TextInput::make('name')->label('Nama kategori')->required()->maxLength(50)->placeholder('Dairy / Sirup / Kemasan')
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, ?StockCategory $record) => $rule->where('business_line_id', $record?->business_line_id ?? PanelLine::id())),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description('Geser baris untuk mengatur urutan kelompok di form barang masuk & opname (mis. sesuai susunan rak gudang).')
            ->reorderable('sort_order', fn (): bool => PanelAccess::canWrite())
            ->defaultSort('sort_order')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Kategori')->weight('bold')->searchable(),
                TextColumn::make('items_count')->counts('items')->label('Jumlah barang')->alignEnd(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->modalDescription('Barang di kategori ini tidak terhapus; barang pindah ke kelompok "Lainnya".'),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('business_line_id', PanelLine::id());
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageStockCategories::route('/'),
        ];
    }
}
