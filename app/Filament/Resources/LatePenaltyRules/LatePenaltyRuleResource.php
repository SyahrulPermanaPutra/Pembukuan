<?php

namespace App\Filament\Resources\LatePenaltyRules;

use App\Filament\Resources\LatePenaltyRules\Pages\ManageLatePenaltyRules;
use App\Models\LatePenaltyRule;
use App\Support\PanelAccess;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Tingkat potongan gaji karena telat absen masuk (diatur sendiri oleh admin).
 */
class LatePenaltyRuleResource extends Resource
{
    protected static ?string $model = LatePenaltyRule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Penggajian';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Potongan Telat';

    protected static ?string $modelLabel = 'tingkat potongan telat';

    protected static ?string $pluralModelLabel = 'tingkat potongan telat';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('min_minutes')->label('Telat minimal')->integer()->minValue(1)->maxValue(1440)->suffix('menit')->required()
                    ->unique(ignoreRecord: true)
                    ->helperText('Menit telat dihitung dari jam mulai shift.'),
                TextInput::make('amount')->label('Potongan per kejadian')->integer()->minValue(0)->prefix('Rp')->required(),
                Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        $tolerance = (int) config('absensi.late_tolerance_minutes');

        return $table
            ->defaultSort('min_minutes')
            ->description("Tiap absen masuk yang telat dipotong SATU tingkat tertinggi yang tercapai (tidak dijumlah). Telat sampai {$tolerance} menit masih dianggap tepat waktu. Absen yang dibatalkan atau ditolak tidak dipotong; koreksi jam absen bila telatnya dimaafkan. Potongan yang sudah dibayar tidak berubah.")
            ->columns([
                TextColumn::make('min_minutes')->label('Telat ≥')->suffix(' menit'),
                TextColumn::make('amount')->label('Potongan')->money('IDR', decimalPlaces: 0),
                ToggleColumn::make('is_active')->disabled(fn (): bool => PanelAccess::isReadOnly())->label('Aktif'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageLatePenaltyRules::route('/'),
        ];
    }
}
