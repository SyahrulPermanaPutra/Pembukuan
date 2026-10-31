<?php

namespace App\Filament\Resources\BonusTiers;

use App\Filament\Resources\BonusTiers\Pages\ManageBonusTiers;
use App\Models\BonusTier;
use App\Support\PanelAccess;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Target omset per shift dan bonusnya (per orang yang bertugas).
 */
class BonusTierResource extends Resource
{
    protected static ?string $model = BonusTier::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Penggajian';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Bonus Omset';

    protected static ?string $modelLabel = 'tingkat bonus';

    protected static ?string $pluralModelLabel = 'tingkat bonus omset';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('outlet_id')->label('Outlet')->relationship('outlet', 'name')->placeholder('Semua outlet')
                    ->helperText('Bila sebuah outlet punya tingkat sendiri, tingkat "semua outlet" tidak dipakai untuk outlet itu.'),
                Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
                TextInput::make('min_sales')->label('Total transaksi shift minimal')->numeric()->minValue(0)->prefix('Rp')->required(),
                TextInput::make('amount')->label('Bonus per orang per shift')->numeric()->minValue(0)->prefix('Rp')->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('outlet'))
            ->defaultSort(fn ($query) => $query->orderBy('outlet_id')->orderBy('min_sales'))
            ->description('Bonus per shift = SATU tingkat tertinggi yang tercapai (tidak dijumlah dengan tingkat di bawahnya). Omset yang dipakai = total transaksi dikurangi minus selisih rekap, mis. 2.150.000 dengan minus 50.000 dihitung 2.100.000.')
            ->columns([
                TextColumn::make('outlet.name')->label('Outlet')->placeholder('Semua outlet'),
                TextColumn::make('min_sales')->label('Transaksi ≥')->money('IDR', decimalPlaces: 0),
                TextColumn::make('amount')->label('Bonus / orang')->money('IDR', decimalPlaces: 0),
                ToggleColumn::make('is_active')->disabled(fn (): bool => PanelAccess::isReadOnly())->label('Aktif'),
            ])
            ->filters([
                SelectFilter::make('outlet_id')->label('Outlet')->relationship('outlet', 'name'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageBonusTiers::route('/'),
        ];
    }
}
