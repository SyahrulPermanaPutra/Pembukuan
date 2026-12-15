<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ManagerPageAccess;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Outlet;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Notifications\Notification;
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
 * PIC Outlet: SATU-SATUNYA tempat mengatur semua urusan PIC per outlet (form Karyawan & Outlet hanya menampilkan).
 *  - kartu per outlet: tunjangan PIC per periode gaji + karyawan penerimanya (outlets.pic_allowance / pic_employee_id);
 *  - matriks karyawan aktif × outlet: role "Penanggung Jawab Stok" (outlet_employee stock_keeper).
 * Penerima tunjangan terpisah dari penanggung jawab stok (boleh orang berbeda). Hanya penanggung jawab yang melihat menu Stok di portal dan boleh mencatat
 * pemakaian, barang masuk, transfer, menerima transfer, dan opname outlet tersebut.
 */
class StockKeepers extends Page implements HasTable
{
    use InteractsWithTable;
    use ManagerPageAccess {
        canAccess as managerCanAccess;
    }

    /**
     * Khusus lini tanpa stasiun (Degan): lini cafe punya 1 outlet = 1 gudang, tanpa PIC outlet & transfer.
     */
    public static function canAccess(): bool
    {
        return static::managerCanAccess() && ! PanelLine::current()->usesStations();
    }

    protected string $view = 'filament.pages.stock-keepers';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = 'Stok';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'PIC Outlet';

    protected static ?string $title = 'PIC Outlet';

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

    public function setPicEmployee(int $outletId, ?string $employeeId): void
    {
        abort_unless(PanelAccess::canWrite(), 403);
        $outlet = Outlet::query()->forLine(PanelLine::id())->findOrFail($outletId);
        $employee = $employeeId ? Employee::active()->forLine(PanelLine::id())->findOrFail((int) $employeeId) : null;

        $outlet->update(['pic_employee_id' => $employee?->id]);
        AuditLog::record('pic_allowance_recipient_set', "outlet:{$outlet->id}", $employee?->code ?? '-');
        Notification::make()->title("Penerima tunjangan PIC {$outlet->shortName()}: ".($employee?->code ?? 'tidak ada'))->success()->send();
    }

    public function setPicAllowance(int $outletId, mixed $amount): void
    {
        abort_unless(PanelAccess::canWrite(), 403);
        $outlet = Outlet::query()->forLine(PanelLine::id())->findOrFail($outletId);
        $amount = max(0, min(100_000_000, (int) preg_replace('/\D/', '', (string) $amount)));

        $outlet->update(['pic_allowance' => $amount]);
        AuditLog::record('pic_allowance_set', "outlet:{$outlet->id}", (string) $amount);
        Notification::make()->title("Tunjangan PIC {$outlet->shortName()} disimpan")->success()->send();
    }

    protected function getViewData(): array
    {
        return [
            'outlets' => Outlet::active()->forLine(PanelLine::id())->ordered()->withCount('stockKeepers')->get(['id', 'name', 'code', 'pic_allowance', 'pic_employee_id']),
            'employees' => Employee::active()->forLine(PanelLine::id())->orderBy('code')->get(['id', 'code', 'name']),
            'readOnly' => PanelAccess::isReadOnly(),
        ];
    }
}
