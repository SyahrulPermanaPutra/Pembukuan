<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ManagerPageAccess;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Outlet;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Role "Penanggung Jawab Stok" (= PIC outlet) per outlet: matriks karyawan aktif × outlet.
 * Satu-satunya tempat utama untuk menunjuk PIC; form Karyawan memakai relasi yang sama.
 * Hanya penanggung jawab yang melihat menu Stok di portal dan boleh mencatat
 * pemakaian, barang masuk, transfer, menerima transfer, dan opname outlet tersebut.
 */
class StockKeepers extends Page implements HasTable
{
    use InteractsWithTable;
    use ManagerPageAccess;

    protected string $view = 'filament.pages.stock-keepers';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = 'Stok';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Penanggung Jawab Stok';

    protected static ?string $title = 'Penanggung Jawab Stok';

    protected static ?string $slug = 'penanggung-jawab-stok';

    public function table(Table $table): Table
    {
        $outletColumns = Outlet::active()->forLine(PanelLine::id())->ordered()->get(['id', 'name', 'code'])->map(fn (Outlet $outlet) => ToggleColumn::make("keeper_{$outlet->id}")->disabled(fn (): bool => PanelAccess::isReadOnly())
            ->label($outlet->shortName())
            ->alignCenter()
            ->getStateUsing(fn (Employee $record) => $record->stockOutlets->contains('id', $outlet->id))
            ->updateStateUsing(function (Employee $record, bool $state) use ($outlet) {
                $state ? $record->stockOutlets()->syncWithoutDetaching([$outlet->id]) : $record->stockOutlets()->detach($outlet->id);
                AuditLog::record($state ? 'stock_keeper_assigned' : 'stock_keeper_removed', "employee:{$record->id}", $outlet->name);

                return $state;
            }))->all();

        return $table
            ->query(Employee::query()->active()->forLine(PanelLine::id())->with(['stockOutlets:outlets.id', 'teamOutlet:id,name']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('is_fulltime')->orderBy('code'))
            ->paginated(false)
            ->description('Penanggung jawab stok = PIC outlet. Nyalakan untuk menunjuk karyawan di outlet tersebut; hanya mereka yang bisa mencatat pemakaian, barang masuk, transfer, dan opname di portal. Disarankan minimal 2 orang per outlet agar transfer bisa dikonfirmasi oleh orang lain selain pengirim.')
            ->columns([
                TextColumn::make('code')->label('Kode')->weight('bold')->searchable(),
                TextColumn::make('name')->label('Nama')->searchable(),
                TextColumn::make('teamOutlet.name')->label('Tim utama')->placeholder('—')->toggleable(),
                ...$outletColumns,
            ])
            ->filters([
                TernaryFilter::make('keeper')
                    ->label('Penanggung jawab')
                    ->trueLabel('Sudah ditunjuk')
                    ->falseLabel('Belum ditunjuk')
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('stockOutlets'),
                        false: fn (Builder $query) => $query->whereDoesntHave('stockOutlets'),
                    ),
            ]);
    }

    protected function getViewData(): array
    {
        return [
            'outlets' => Outlet::active()->forLine(PanelLine::id())->ordered()->withCount('stockKeepers')->get(['id', 'name', 'code']),
        ];
    }
}
