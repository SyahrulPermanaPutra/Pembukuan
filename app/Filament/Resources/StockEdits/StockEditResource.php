<?php

namespace App\Filament\Resources\StockEdits;

use App\Enums\StockEditAction;
use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\StockEdits\Pages\ListStockEdits;
use App\Models\StockEdit;
use App\Services\Stok\Quantity;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

/**
 * Pemberitahuan edit stok oleh PIC (atur stok, batalkan catatan) untuk mencegah penyalahgunaan akses.
 * Badge menu & dashboard menyala sampai admin menandai ditinjau; manajer hanya melihat.
 */
class StockEditResource extends Resource
{
    use ManagerPageAccess {
        canAccess as managerCanAccess;
    }

    /**
     * Khusus lini tanpa stasiun (Degan): lini cafe tidak punya PIC outlet, alur stoknya lewat gudang → stasiun.
     */
    public static function canAccess(): bool
    {
        return static::managerCanAccess() && ! PanelLine::current()->usesStations();
    }

    protected static ?string $model = StockEdit::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|UnitEnum|null $navigationGroup = 'Stok';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Edit Stok PIC';

    protected static ?string $modelLabel = 'edit stok PIC';

    protected static ?string $pluralModelLabel = 'edit stok PIC';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::notReviewedQuery()->count();

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Edit stok PIC belum ditinjau';
    }

    /**
     * Edit yang belum ditinjau admin (lini bisnis aktif).
     */
    public static function notReviewedQuery(): Builder
    {
        return static::getEloquentQuery()->notReviewed();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['outlet', 'item', 'employee', 'user', 'reviewer']))
            ->defaultSort(fn (Builder $query) => $query
                ->orderByRaw('CASE WHEN reviewed_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('id'))
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M H:i')->sortable(),
                TextColumn::make('employee.name')->label('PIC')->state(fn (StockEdit $r) => $r->editorName())->weight('bold')->searchable()
                    ->description(fn (StockEdit $r) => $r->outlet->name),
                TextColumn::make('item.name')->label('Barang')->searchable()
                    ->description(fn (StockEdit $r) => $r->action->getLabel()),
                TextColumn::make('change')->label('Stok')
                    ->state(fn (StockEdit $r) => Quantity::format($r->quantity_before).' → '.Quantity::format($r->quantity_after).' '.$r->item->unit)
                    ->color(fn (StockEdit $r) => $r->difference() < 0 ? 'danger' : 'success')
                    ->description(fn (StockEdit $r) => 'Selisih '.Quantity::signed($r->difference())),
                TextColumn::make('reason')->label('Alasan')->wrap(),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (StockEdit $r) => $r->reviewed_at ? 'Ditinjau' : 'Belum ditinjau')
                    ->color(fn (string $state) => $state === 'Ditinjau' ? 'success' : 'danger')
                    ->description(fn (StockEdit $r) => $r->reviewed_at ? trim($r->reviewer?->username.' · '.$r->reviewed_at->translatedFormat('d M H:i'), ' ·') : null),
            ])
            ->filters([
                Filter::make('not_reviewed')->label('Belum ditinjau')->query(fn (Builder $query) => $query->notReviewed()),
                // Outlet & tanggal dipilih lewat bar di atas tabel (OutletDateScope).
                SelectFilter::make('employee_id')->label('PIC')->relationship('employee', 'name', fn ($query) => $query->whereIn('employees.id', PanelLine::employeeIds()))->searchable()->preload(),
                SelectFilter::make('action')->label('Aksi')->options(StockEditAction::class),
            ])
            ->recordActions([
                Action::make('review')
                    ->authorize(fn (): bool => PanelAccess::isOwner())
                    ->visible(fn (StockEdit $r): bool => $r->reviewed_at === null)
                    ->label('Tandai ditinjau')
                    ->icon(Heroicon::OutlinedCheck)
                    ->iconButton()
                    ->tooltip('Tandai ditinjau')
                    ->action(fn (StockEdit $record) => $record->markReviewed(auth()->user())),
            ])
            ->toolbarActions([
                BulkAction::make('reviewSelected')
                    ->authorize(fn (): bool => PanelAccess::isOwner())
                    ->label('Tandai ditinjau')
                    ->icon(Heroicon::OutlinedCheck)
                    ->action(fn (Collection $records) => $records->each(fn (StockEdit $edit) => $edit->markReviewed(auth()->user())))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading('Belum ada edit stok oleh PIC');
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
            'index' => ListStockEdits::route('/'),
        ];
    }
}
