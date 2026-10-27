<?php

namespace App\Filament\Resources\StockTransfers;

use App\Enums\StockTransferStatus;
use App\Filament\Resources\StockTransfers\Pages\ListStockTransfers;
use App\Models\StockTransfer;
use App\Services\Stok\Quantity;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Transfer barang antar outlet (dikirim & dikonfirmasi oleh karyawan di portal).
 */
class StockTransferResource extends Resource
{
    protected static ?string $model = StockTransfer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Stok';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Transfer Antar Outlet';

    protected static ?string $modelLabel = 'transfer';

    protected static ?string $pluralModelLabel = 'transfer antar outlet';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $open = StockTransfer::where('status', StockTransferStatus::Sent)->count();

        return $open ? (string) $open : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Belum dikonfirmasi penerima';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['fromOutlet', 'toOutlet', 'sender', 'closer', 'items.item']))
            ->defaultSort('sent_at', 'desc')
            ->columns([
                TextColumn::make('sent_at')->label('Dikirim')->dateTime('d M Y H:i')->sortable()
                    ->description(fn (StockTransfer $r) => 'oleh '.($r->sender?->code ?? '—')),
                TextColumn::make('fromOutlet.name')->label('Dari'),
                TextColumn::make('toOutlet.name')->label('Ke'),
                TextColumn::make('items')->label('Barang')->wrap()
                    ->state(fn (StockTransfer $r) => $r->items->map(fn ($l) => $l->item->name.' '.Quantity::format($l->quantity).' '.$l->item->unit)->implode(', ')),
                TextColumn::make('status')->badge()
                    ->description(fn (StockTransfer $r) => $r->closed_at ? $r->closed_at->translatedFormat('d M H:i').' · '.($r->closer?->code ?? '—') : null),
                TextColumn::make('note')->label('Catatan')->placeholder('—')->limit(40)->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(StockTransferStatus::class),
                SelectFilter::make('from_outlet_id')->label('Dari')->relationship('fromOutlet', 'name'),
                SelectFilter::make('to_outlet_id')->label('Ke')->relationship('toOutlet', 'name'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockTransfers::route('/'),
        ];
    }
}
