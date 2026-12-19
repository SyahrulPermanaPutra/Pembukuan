<?php

namespace App\Filament\Resources\StockCounts\Pages;

use App\Filament\Concerns\OutletDateScope;
use App\Filament\Resources\StockCounts\StockCountResource;
use App\Models\Outlet;
use App\Models\StockCategory;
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
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Hasil opname per outlet & bulan/tanggal.
 */
class ListStockCounts extends ListRecords
{
    use OutletDateScope;

    protected static string $resource = StockCountResource::class;

    protected string $dateColumn = 'count_date';

    protected function getHeaderActions(): array
    {
        return [
            // Opname oleh admin kapan saja (mis. susulan yang terlewat atau audit mendadak).
            Action::make('adminCount')
                ->authorize(fn (): bool => PanelAccess::canWrite())
                // Lini berstasiun: opname gudang dilakukan staff gudang (manajer) dari sini.
                ->label(fn (): string => PanelLine::current()->usesStations() ? 'Opname gudang' : 'Opname oleh admin')
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->modalHeading(fn (): string => PanelLine::current()->usesStations() ? 'Opname gudang' : 'Opname oleh admin')
                ->modalWidth(Width::ThreeExtraLarge)
                ->modalDescription('Isi jumlah fisik semua barang aktif per kategori (0 bila habis; buka tiap kategori), kecuali barang "Hitung harian" seperti degan yang dihitung lewat rekap. Stok outlet disetel ke angka ini dan selisihnya dicatat.')
                ->schema(fn () => [
                    Grid::make(2)->schema([
                        Select::make('outlet_id')->label('Outlet')->options(Outlet::active()->forLine(PanelLine::id())->ordered()->pluck('name', 'id'))->required(),
                        DatePicker::make('count_date')->label('Tanggal opname')->default(today())->maxDate(today())->required(),
                    ]),
                    // Per kategori (urutan menu Kategori Barang), terlipat kecuali yang pertama; kelompok dengan isian kosong terbuka sendiri saat disimpan.
                    ...StockCategory::group(StockItem::active()->weeklyCounted()->forLine(PanelLine::id())->with('category')->get())
                        ->map(fn ($items, string $category) => Section::make($category)->description($items->count().' barang')
                            ->collapsible()->compact()
                            ->schema([Grid::make(2)->schema($items->map(fn (StockItem $item) => TextInput::make("items.{$item->id}")
                                ->label("{$item->name} ({$item->unit})")->numeric()->integer(PanelLine::wholeQuantities())->minValue(0)->step(PanelLine::wholeQuantities() ? 1 : 0.01)->required())->all())]))
                        ->values()->map(fn (Section $section, int $i) => $section->collapsed($i > 0))->all(),
                    TextInput::make('note')->label('Catatan')->maxLength(255),
                ])
                ->action(function (array $data, StockLedger $ledger) {
                    try {
                        $ledger->submitCount(Outlet::findOrFail($data['outlet_id']), Carbon::parse($data['count_date']), $data['items'] ?? [], auth()->user(), $data['note'] ?? null);
                    } catch (ValidationException $e) {
                        Notification::make()->title('Opname tidak tersimpan')->body(collect($e->errors())->flatten()->first())->danger()->send();

                        return;
                    }
                    Notification::make()->title('Opname tersimpan')->success()->send();
                }),
        ];
    }
}
