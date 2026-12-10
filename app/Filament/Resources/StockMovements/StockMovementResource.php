<?php

namespace App\Filament\Resources\StockMovements;

use App\Enums\StockMovementType;
use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\StockMovements\Pages\ListStockMovements;
use App\Models\StockMovement;
use App\Services\Stok\Quantity;
use App\Services\Stok\StockLedger;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Buku stok: semua pemakaian, barang masuk, transfer, selisih opname, dan penyesuaian.
 */
class StockMovementResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = StockMovement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static string|UnitEnum|null $navigationGroup = 'Stok';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Riwayat Stok';

    protected static ?string $modelLabel = 'pergerakan stok';

    protected static ?string $pluralModelLabel = 'riwayat stok';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['outlet', 'item', 'employee', 'user', 'outletShift']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('movement_date')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('outlet.name')->label('Outlet')
                    ->description(fn (StockMovement $r) => $r->outletShift?->label),
                TextColumn::make('item.name')->label('Barang')->searchable(),
                TextColumn::make('type')->label('Jenis')->badge(),
                TextColumn::make('quantity')->label('Jumlah')->alignEnd()
                    ->formatStateUsing(fn (StockMovement $r) => Quantity::signed($r->quantity).' '.$r->item->unit)
                    ->color(fn (StockMovement $r) => $r->quantity < 0 ? 'danger' : 'success'),
                TextColumn::make('actor')->label('Oleh')->state(fn (StockMovement $r) => $r->actorLabel()),
                TextColumn::make('note')->label('Catatan')->placeholder('—')->limit(40)->wrap(),
                TextColumn::make('created_at')->label('Dicatat')->dateTime('d M H:i')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('outlet_id')->label('Outlet')->relationship('outlet', 'name', fn ($query) => $query->forLine(PanelLine::id())),
                SelectFilter::make('stock_item_id')->label('Barang')->relationship('item', 'name')->searchable()->preload(),
                SelectFilter::make('type')->label('Jenis')->options(StockMovementType::class)->multiple(),
                Filter::make('date')
                    ->schema([
                        DatePicker::make('from')->label('Dari'),
                        DatePicker::make('until')->label('Sampai'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->where('movement_date', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->where('movement_date', '<=', $d))),
            ])
            ->recordActions([
                Action::make('delete')
                    ->authorize(fn (): bool => PanelAccess::canWrite())
                    ->visible(fn (StockMovement $r): bool => in_array($r->type, [StockMovementType::In, StockMovementType::Usage, StockMovementType::Waste], true))
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (StockMovement $r) => "Hapus {$r->type->getLabel()} {$r->item->name}?")
                    ->modalDescription('Untuk catatan dobel / salah input. Stok outlet dikembalikan seperti sebelum catatan ini dibuat. Tidak bisa jika outlet sudah opname sesudahnya.')
                    ->schema([
                        TextInput::make('reason')->label('Alasan')->required()->maxLength(255)->default('Double input'),
                    ])
                    ->action(function (StockMovement $record, array $data, StockLedger $ledger) {
                        try {
                            $ledger->deleteByAdmin($record, auth()->user(), $data['reason']);
                        } catch (ValidationException $e) {
                            Notification::make()->title('Gagal menghapus')->body(collect($e->errors())->flatten()->first())->danger()->send();

                            return;
                        }
                        Notification::make()->title('Catatan dihapus, stok dikembalikan')->success()->send();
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
            'index' => ListStockMovements::route('/'),
        ];
    }
}
