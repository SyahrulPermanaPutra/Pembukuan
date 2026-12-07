<?php

namespace App\Filament\Resources\StockLevels;

use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\StockLevels\Pages\ListStockLevels;
use App\Models\AuditLog;
use App\Models\StockLevel;
use App\Services\Stok\Quantity;
use App\Services\Stok\StockLedger;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Stok terkini per outlet & barang, dengan peringatan stok minimum.
 */
class StockLevelResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = StockLevel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Stok';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Stok Terkini';

    protected static ?string $modelLabel = 'stok';

    protected static ?string $pluralModelLabel = 'stok terkini';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $low = static::lowQuery()->count();

        return $low ? (string) $low : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Barang di bawah stok minimum';
    }

    /**
     * Stok menipis pada barang aktif di outlet aktif (lini bisnis aktif).
     */
    public static function lowQuery(): Builder
    {
        return StockLevel::query()->low()->whereIn('outlet_id', PanelLine::outletIds())
            ->whereHas('item', fn ($q) => $q->where('is_active', true))
            ->whereHas('outlet', fn ($q) => $q->where('is_active', true));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['outlet', 'item'])
                ->whereHas('item', fn ($q) => $q->where('is_active', true))
                ->whereHas('outlet', fn ($q) => $q->where('is_active', true)))
            ->defaultSort(fn (Builder $query) => $query
                ->orderByRaw('CASE WHEN min_quantity > 0 AND quantity <= min_quantity THEN 0 ELSE 1 END')
                ->orderBy('outlet_id')->orderBy('stock_item_id'))
            ->columns([
                TextColumn::make('item.name')->label('Barang')->weight('bold')->searchable()
                    ->description(fn (StockLevel $r) => $r->outlet->name),
                TextColumn::make('outlet.name')->label('Outlet')->sortable()->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('quantity')->label('Stok')->alignEnd()
                    ->formatStateUsing(fn (StockLevel $r) => Quantity::format($r->quantity).' '.$r->item->unit)
                    ->color(fn (StockLevel $r) => $r->isLow() ? 'danger' : null)
                    ->weight(fn (StockLevel $r) => $r->isLow() ? 'bold' : null),
                TextInputColumn::make('min_quantity')->disabled(fn (): bool => PanelAccess::isReadOnly())->label('Minimum')->type('number')
                    ->rules(['required', 'numeric', 'min:0'])->extraInputAttributes(['step' => '0.01', 'style' => 'text-align:right'])
                    ->afterStateUpdated(fn (StockLevel $record, $state) => AuditLog::record('stock_min_updated', "stock_level:{$record->id}", (string) $state)),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (StockLevel $r) => $r->isLow() ? 'Menipis' : 'Aman')
                    ->color(fn (string $state) => $state === 'Menipis' ? 'danger' : 'success'),
                TextColumn::make('updated_at')->label('Terakhir berubah')->since()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('outlet_id')->label('Outlet')->relationship('outlet', 'name', fn ($query) => $query->forLine(PanelLine::id())),
                SelectFilter::make('stock_item_id')->label('Barang')->relationship('item', 'name')->searchable()->preload(),
                Filter::make('low')->label('Hanya stok menipis')->query(fn (Builder $query) => $query->low()),
            ])
            ->recordActions([
                Action::make('adjust')
                    ->authorize(fn (): bool => PanelAccess::canWrite())
                    ->label('Atur stok')
                    ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                    ->modalHeading(fn (StockLevel $r) => "Atur stok {$r->item->name} · {$r->outlet->name}")
                    ->modalDescription('Untuk stok awal atau koreksi. Selisihnya tercatat di Riwayat Stok sebagai penyesuaian admin.')
                    ->fillForm(fn (StockLevel $r) => ['quantity' => $r->quantity])
                    ->schema([
                        TextInput::make('quantity')->label(fn (StockLevel $r) => "Stok sebenarnya ({$r->item->unit})")->numeric()->minValue(0)->step(0.01)->required(),
                        TextInput::make('note')->label('Alasan')->required()->maxLength(255)->placeholder('Stok awal / salah input / barang rusak'),
                    ])
                    ->action(function (StockLevel $record, array $data, StockLedger $ledger) {
                        $ledger->adjust($record, (float) $data['quantity'], auth()->user(), $data['note']);
                        Notification::make()->title('Stok diperbarui')->success()->send();
                    }),
            ]);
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
            'index' => ListStockLevels::route('/'),
        ];
    }
}
