<?php

namespace App\Filament\Resources\LatePenaltyRules;

use App\Filament\Clusters\PayrollCluster;
use App\Filament\Concerns\ManagerPageAccess;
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

/**
 * Tingkat potongan gaji karena telat absen masuk (diatur sendiri oleh admin).
 */
class LatePenaltyRuleResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = LatePenaltyRule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $cluster = PayrollCluster::class;

    protected static ?int $navigationSort = 3;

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
                TextInput::make('amount')->label('Potongan')->integer()->minValue(0)->prefix('Rp')->required(),
                Toggle::make('per_minute')->label('Dikali jumlah menit telat')->inline(false)
                    ->helperText('Aktif: potongan = nominal × menit telat (mis. Rp1.000 × 16 menit = Rp16.000). Mati: nominal tetap per kejadian.'),
                Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        $tolerance = (int) config('absensi.late_tolerance_minutes');
        $toleranceText = $tolerance > 0 ? "Telat sampai {$tolerance} menit masih dianggap tepat waktu." : 'Telat dihitung sejak menit pertama (absen 08:30:59 untuk shift 08:30 belum telat).';

        return $table
            ->defaultSort('min_minutes')
            ->description("Tiap absen masuk yang telat dipotong SATU tingkat tertinggi yang tercapai (tidak dijumlah). {$toleranceText} Absen yang dibatalkan atau ditolak tidak dipotong; koreksi jam absen bila telatnya dimaafkan. Potongan yang sudah dibayar tidak berubah.")
            ->columns([
                TextColumn::make('min_minutes')->label('Telat ≥')->suffix(' menit'),
                TextColumn::make('amount')->label('Potongan')->money('IDR', decimalPlaces: 0)
                    ->suffix(fn (LatePenaltyRule $r) => $r->per_minute ? ' / menit' : ' / kejadian'),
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
