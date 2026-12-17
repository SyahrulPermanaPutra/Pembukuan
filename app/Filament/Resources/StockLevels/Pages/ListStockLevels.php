<?php

namespace App\Filament\Resources\StockLevels\Pages;

use App\Enums\StockMovementType;
use App\Filament\Resources\StockLevels\StockLevelResource;
use App\Models\Outlet;
use App\Models\StockItem;
use App\Services\Stok\StockLedger;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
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
                ->modalDescription('Isi jumlah barang yang datang dari supplier; barang lain biarkan kosong. Stok gudang bertambah dan tercatat di Riwayat Stok.')
                ->schema(fn () => [
                    Grid::make(2)->schema([
                        Select::make('outlet_id')->label('Gudang outlet')->options(Outlet::active()->forLine(PanelLine::id())->ordered()->pluck('name', 'id'))
                            ->default(fn () => Outlet::active()->forLine(PanelLine::id())->ordered()->value('id'))->required(),
                        DatePicker::make('date')->label('Tanggal')->default(today())->maxDate(today())
                            ->minDate(today()->subDays(max(0, (int) config('stok.backdate_days'))))->required(),
                    ]),
                    Grid::make(2)->schema(
                        StockItem::active()->forLine(PanelLine::id())->ordered()->get()->map(fn (StockItem $item) => TextInput::make("items.{$item->id}")
                            ->label("{$item->name} ({$item->unit})")->numeric()->integer(PanelLine::wholeQuantities())->minValue(0)->step(PanelLine::wholeQuantities() ? 1 : 0.01))->all()
                    ),
                    TextInput::make('note')->label('Catatan')->maxLength(255)->placeholder('mis. nota supplier #123'),
                ])
                ->action(function (array $data, StockLedger $ledger) {
                    try {
                        $count = $ledger->record(Outlet::query()->forLine(PanelLine::id())->findOrFail($data['outlet_id']), StockMovementType::In,
                            Carbon::parse($data['date']), $data['items'] ?? [], auth()->user(), $data['note'] ?? null);
                    } catch (ValidationException $e) {
                        Notification::make()->title('Barang masuk tidak tersimpan')->body(collect($e->errors())->flatten()->first())->danger()->send();

                        return;
                    }
                    Notification::make()->title("Barang masuk {$count} barang tersimpan")->success()->send();
                }),
        ];
    }
}
