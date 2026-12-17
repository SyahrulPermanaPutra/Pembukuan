<?php

namespace App\Filament\Pages;

use App\Enums\StockRequestStatus;
use App\Filament\Concerns\ManagerPageAccess;
use App\Models\StockLevel;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\Stok\StationSupply;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Permintaan Barang (staff gudang, lini berstasiun saja): kartu per permintaan stasiun. Jumlah diberikan terisi
 * sama dengan diminta dan bisa diubah; "Serahkan" mengurangi stok gudang dan menetapkan status
 * (Diterima / Diterima Sebagian / Kosong). Staff gudang = manajer dengan akses lini ini + halaman ini dicentang di Akun Login.
 */
class StockRequests extends Page
{
    use ManagerPageAccess {
        canAccess as managerCanAccess;
    }

    protected string $view = 'filament.pages.stock-requests';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = 'Stok';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Permintaan Barang';

    protected static ?string $title = 'Permintaan Barang';

    protected static ?string $slug = 'permintaan-barang';

    public string $tab = 'open';

    /** @var array<int, array<int, mixed>> request id => [stock_item_id => jumlah diberikan] */
    public array $given = [];

    public static function canAccess(): bool
    {
        return static::managerCanAccess() && PanelLine::current()->usesStations();
    }

    public static function getNavigationBadge(): ?string
    {
        $open = StockRequest::query()->whereIn('outlet_id', PanelLine::outletIds())->where('status', StockRequestStatus::Prepared)->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public function handOver(int $requestId, StationSupply $supply): void
    {
        abort_unless(PanelAccess::canWrite(), 403);
        $request = StockRequest::query()->whereIn('outlet_id', PanelLine::outletIds())->findOrFail($requestId);
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $given = $this->given[$requestId] ?? [];
        // Lini Tiada Tara: jumlah diberikan hanya bilangan bulat.
        if (PanelLine::wholeQuantities() && collect($given)->contains(fn ($qty) => filled($qty) && filter_var($qty, FILTER_VALIDATE_INT) === false)) {
            Notification::make()->title('Belum bisa diserahkan')->body('Jumlah diberikan harus bilangan bulat (tanpa desimal).')->danger()->send();

            return;
        }

        try {
            $status = $supply->handOver($request, $given, $user);
        } catch (ValidationException $e) {
            Notification::make()->title('Belum bisa diserahkan')->body(collect($e->errors())->flatten()->implode(' '))->danger()->send();

            return;
        }
        unset($this->given[$requestId]);
        Notification::make()->title("Diserahkan: {$status->label()}")->success()->send();
    }

    protected function getViewData(): array
    {
        $base = StockRequest::query()->whereIn('outlet_id', PanelLine::outletIds())
            ->with(['items.item:id,name,unit', 'station:id,name', 'employee:id,code,name', 'outletShift:id,label', 'handler:id,name']);

        $open = (clone $base)->where('status', StockRequestStatus::Prepared)->oldest()->get();
        // Jumlah diberikan bawaan = jumlah diminta.
        foreach ($open as $request) {
            foreach ($request->items as $line) {
                $this->given[$request->id][$line->stock_item_id] ??= $line->quantity_requested;
            }
        }

        return [
            'open' => $open,
            'done' => $this->tab === 'done'
                ? (clone $base)->where('status', '!=', StockRequestStatus::Prepared)->latest('updated_at')->limit(50)->get()
                : collect(),
            'stock' => StockLevel::query()->whereIn('outlet_id', PanelLine::outletIds())
                ->get(['outlet_id', 'stock_item_id', 'quantity'])
                ->mapWithKeys(fn (StockLevel $l) => ["{$l->outlet_id}-{$l->stock_item_id}" => $l->quantity])->all(),
            'readOnly' => PanelAccess::isReadOnly(),
            'whole' => PanelLine::wholeQuantities(),
        ];
    }
}
