<?php

namespace App\Filament\Resources\PosMenus;

use App\Filament\Resources\PosMenus\Pages\ManagePosMenus;
use App\Models\PosMenu;
use App\Models\RecipeLine;
use App\Models\StockItem;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Resep per menu POS (sama untuk semua outlet). Menu muncul sendiri dari penjualan POS
 * (`stok:sync-pos-sales`); admin hanya mengisi bahan & takaran per porsi.
 */
class PosMenuResource extends Resource
{
    protected static ?string $model = PosMenu::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static string|UnitEnum|null $navigationGroup = 'Stok';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Resep Menu';

    protected static ?string $modelLabel = 'resep menu';

    protected static ?string $pluralModelLabel = 'resep menu';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Repeater::make('recipeLines')
                ->label('Bahan per 1 porsi')
                ->relationship()
                ->columns(2)
                ->defaultItems(0)
                ->addActionLabel('Tambah bahan')
                ->schema([
                    Select::make('stock_item_id')->label('Barang')->required()
                        ->options(fn (): array => self::stockItemOptions())
                        ->searchable()
                        ->distinct()
                        ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                    TextInput::make('quantity')->label('Takaran')->required()->numeric()->minValue(0.001)
                        ->helperText('Dalam satuan di kurung pada nama barang.'),
                ]),
        ]);
    }

    /**
     * Pilihan barang aktif, berlabel satuan resepnya, mis. "Gula (g)".
     *
     * @return array<int, string>
     */
    public static function stockItemOptions(): array
    {
        return StockItem::active()->ordered()->get()
            ->mapWithKeys(fn (StockItem $i) => [$i->id => "{$i->name} ({$i->recipeUnit()})"])->all();
    }

    /**
     * Angka takaran tanpa nol di belakang koma, format Indonesia (0,5 / 1.000).
     */
    public static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, ',', '.'), '0'), ',');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('recipeLines.stockItem'))
            ->defaultSort(fn (Builder $query) => $query->orderBy('category_name')->orderBy('name')->orderBy('variant_name'))
            ->columns([
                TextColumn::make('name')->label('Menu')->weight('bold')->searchable()
                    ->formatStateUsing(fn (PosMenu $record): string => $record->fullName()),
                TextColumn::make('category_name')->label('Kategori')->placeholder('—')->searchable(),
                TextColumn::make('recipe')->label('Resep')->wrap()
                    ->state(fn (PosMenu $record): ?string => $record->recipeLines
                        ->map(fn (RecipeLine $l) => $l->stockItem->name.' '.self::number($l->quantity).' '.$l->stockItem->recipeUnit())
                        ->implode(', ') ?: null)
                    ->placeholder('Belum diisi'),
                TextColumn::make('last_sold_on')->label('Terakhir terjual')->date('d M Y')->sortable(),
            ])
            ->filters([
                Filter::make('no_recipe')->label('Belum ada resep')
                    ->query(fn (Builder $query) => $query->doesntHave('recipeLines')),
                Filter::make('recently_sold')->label('Terjual 30 hari terakhir')->default()
                    ->query(fn (Builder $query) => $query->where('last_sold_on', '>=', today()->subDays(30)->toDateString())),
                SelectFilter::make('category_name')->label('Kategori')
                    ->options(fn (): array => PosMenu::query()->whereNotNull('category_name')->distinct()->orderBy('category_name')
                        ->pluck('category_name', 'category_name')->all()),
            ])
            ->recordActions([
                EditAction::make()->label('Atur resep')
                    ->modalHeading(fn (PosMenu $record): string => 'Resep: '.$record->fullName()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePosMenus::route('/'),
        ];
    }
}
