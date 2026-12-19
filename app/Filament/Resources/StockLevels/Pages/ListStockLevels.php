<?php

namespace App\Filament\Resources\StockLevels\Pages;

use App\Enums\StockMovementType;
use App\Filament\Resources\StockLevels\StockLevelResource;
use App\Models\Outlet;
use App\Models\StockCategory;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Services\Stok\Quantity;
use App\Services\Stok\StockLedger;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class ListStockLevels extends ListRecords
{
    protected static string $resource = StockLevelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Lini berstasiun (cafe/Rubana): staff gudang mencatat barang dari supplier di panel (Degan tetap lewat PIC di portal).
            Action::make('stockIn')
                ->authorize(fn (): bool => PanelAccess::canWrite())
                ->visible(fn (): bool => PanelLine::current()->usesStations())
                ->label('Barang masuk')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->modalHeading('Barang masuk gudang')
                ->modalDescription('Tambah baris untuk tiap barang di nota supplier. Klik kotak Barang untuk melihat semua barang per kategori, atau ketik nama/kategori. Stok gudang bertambah dan tercatat di Riwayat Stok.')
                ->modalWidth(Width::ThreeExtraLarge)
                ->schema(fn () => [
                    Grid::make(2)->schema([
                        Select::make('outlet_id')->label('Gudang outlet')->options(Outlet::active()->forLine(PanelLine::id())->ordered()->pluck('name', 'id'))
                            ->default(fn () => Outlet::active()->forLine(PanelLine::id())->ordered()->value('id'))->required()->live(),
                        DatePicker::make('date')->label('Tanggal')->default(today())->maxDate(today())
                            ->minDate(today()->subDays(max(0, (int) config('stok.backdate_days'))))->required(),
                    ]),
                    Repeater::make('lines')->label('Barang')
                        ->table([
                            TableColumn::make('Barang'),
                            TableColumn::make('Jumlah')->width('140px'),
                        ])
                        ->schema([
                            Select::make('stock_item_id')->hiddenLabel()->required()->searchable()->searchDebounce(250)->optionsLimit(1000)
                                ->options(fn (Get $get) => $this->stockInOptions($get('../../outlet_id')))
                                ->getSearchResultsUsing(fn (?string $search, Get $get) => $this->stockInOptions($get('../../outlet_id'), $search))
                                ->getOptionLabelUsing(fn ($value) => StockItem::find($value)?->name)
                                ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                ->placeholder('Pilih / ketik barang')
                                ->noSearchResultsMessage('Barang tidak ada. Cek ejaan, atau tambahkan dulu di menu Barang.'),
                            TextInput::make('quantity')->hiddenLabel()->required()->numeric()->integer(PanelLine::wholeQuantities())->minValue(PanelLine::wholeQuantities() ? 1 : 0.01)
                                ->step(PanelLine::wholeQuantities() ? 1 : 0.01),
                        ])
                        ->defaultItems(1)->minItems(1)->addActionLabel('Tambah barang')->reorderable(false),
                    TextInput::make('note')->label('Catatan')->maxLength(255)->placeholder('mis. nota supplier #123'),
                ])
                ->action(function (array $data, StockLedger $ledger) {
                    try {
                        $count = $ledger->record(Outlet::query()->forLine(PanelLine::id())->findOrFail($data['outlet_id']), StockMovementType::In,
                            Carbon::parse($data['date']), collect($data['lines'] ?? [])->pluck('quantity', 'stock_item_id')->all(), auth()->user(), $data['note'] ?? null);
                    } catch (ValidationException $e) {
                        Notification::make()->title('Barang masuk tidak tersimpan')->body(collect($e->errors())->flatten()->first())->danger()->send();

                        return;
                    }
                    Notification::make()->title("Barang masuk {$count} barang tersimpan")->success()->send();
                }),
        ];
    }

    /**
     * Pilihan barang masuk: barang aktif lini ini dikelompokkan per kategori, label berisi satuan & stok gudang sekarang.
     * $search mencocokkan nama barang atau nama kategori (mis. "dairy" = semua barang Dairy).
     *
     * @return array<string, array<int, string>>
     */
    private function stockInOptions(mixed $outletId, ?string $search = null): array
    {
        $levels = StockLevel::where('outlet_id', (int) $outletId)->pluck('quantity', 'stock_item_id');
        // Tiap kata cukup ada di nama atau kategori, urutan bebas ("susu uht" = "UHT ... Susu").
        $words = preg_split('/\s+/', mb_strtolower((string) $search), -1, PREG_SPLIT_NO_EMPTY);
        $items = StockItem::active()->forLine(PanelLine::id())->with('category')->get()
            ->filter(fn (StockItem $item) => collect($words)->every(fn (string $word) => str_contains(
                mb_strtolower($item->name.' '.($item->category?->name ?? StockCategory::UNCATEGORIZED)), $word)));

        return StockCategory::group($items)
            ->map(fn ($group) => $group->mapWithKeys(fn (StockItem $item) => [
                $item->id => "{$item->name} ({$item->unit}) · stok ".Quantity::format($levels[$item->id] ?? 0),
            ])->all())
            ->all();
    }
}
