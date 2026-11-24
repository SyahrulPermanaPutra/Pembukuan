<?php

namespace App\Filament\Resources\PosModifiers;

use App\Filament\Resources\PosMenus\PosMenuResource;
use App\Filament\Resources\PosModifiers\Pages\ManagePosModifiers;
use App\Models\ModifierEffect;
use App\Models\PosModifier;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Efek modifier POS ke resep, berlaku untuk semua menu: per porsi bermodifier,
 * takaran bahan × pengali lalu + tambahan. Modifier tanpa efek = resep tidak berubah.
 */
class PosModifierResource extends Resource
{
    protected static ?string $model = PosModifier::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Stok';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Efek Modifier';

    protected static ?string $modelLabel = 'modifier';

    protected static ?string $pluralModelLabel = 'modifier';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Repeater::make('effects')
                ->label('Efek per 1 porsi')
                ->helperText('Contoh: Tanpa Gula = Gula, pengali 0. Sedikit Gula = Gula, pengali 0,5. Kantong Plastik = Kresek, pengali 1, tambahan 1.')
                ->relationship()
                ->columns(3)
                ->defaultItems(0)
                ->addActionLabel('Tambah efek')
                ->schema([
                    Select::make('stock_item_id')->label('Barang')->required()
                        ->options(fn (): array => PosMenuResource::stockItemOptions())
                        ->searchable()
                        ->distinct()
                        ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                    TextInput::make('multiplier')->label('Pengali takaran resep')->required()->numeric()->minValue(0)->default(1)->prefix('×'),
                    TextInput::make('extra_quantity')->label('Tambahan')->required()->numeric()->minValue(0)->default(0)->prefix('+')
                        ->helperText('Satuan di kurung pada nama barang.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('effects.stockItem'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Modifier')->weight('bold')->searchable(),
                TextColumn::make('effect')->label('Efek ke resep')->wrap()
                    ->state(fn (PosModifier $record): ?string => $record->effects->map(fn (ModifierEffect $e) => self::describe($e))->implode(', ') ?: null)
                    ->placeholder('Tidak mengubah resep'),
            ])
            ->recordActions([
                EditAction::make()->label('Atur efek')
                    ->modalHeading(fn (PosModifier $record): string => 'Efek modifier: '.$record->name),
            ]);
    }

    private static function describe(ModifierEffect $effect): string
    {
        $text = $effect->stockItem->name.' ×'.PosMenuResource::number($effect->multiplier);
        if ($effect->extra_quantity > 0) {
            $text .= ' +'.PosMenuResource::number($effect->extra_quantity).' '.$effect->stockItem->recipeUnit();
        }

        return $text;
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePosModifiers::route('/'),
        ];
    }
}
