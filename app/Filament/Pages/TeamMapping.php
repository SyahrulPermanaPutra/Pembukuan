<?php

namespace App\Filament\Pages;

use App\Models\AuditLog;
use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\Outlet;
use App\Support\PanelAccess;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Pemetaan tim: tim utama & tim sekunder per karyawan. PIC (penanggung jawab stok) diatur di Stok → Penanggung Jawab Stok.
 * Perubahan tersimpan langsung dan berlaku pada generate jadwal berikutnya.
 */
class TeamMapping extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.team-mapping';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Jadwal';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Pemetaan Tim';

    protected static ?string $title = 'Pemetaan Tim';

    protected static ?string $slug = 'pemetaan-tim';

    public function table(Table $table): Table
    {
        $outlets = Outlet::active()->ordered()->pluck('name', 'id')->all();
        $log = fn (string $field) => fn (Employee $record, $state) => AuditLog::record('team_mapping_updated', "employee:{$record->id}", "{$field}=".json_encode($state));

        return $table
            ->query(Employee::query()->active())
            ->defaultSort(fn ($query) => $query->orderByDesc('is_fulltime')->orderBy('code'))
            ->paginated(false)
            ->columns([
                TextColumn::make('code')->label('Kode')->weight('bold')->searchable(),
                TextColumn::make('name')->label('Nama')->searchable(),
                TextColumn::make('station.name')->label('Stasiun')->placeholder('—')->toggleable(),
                TextColumn::make('is_fulltime')->label('Tipe')->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? 'Fulltime' : 'Parttime')
                    ->color(fn (bool $state) => $state ? 'primary' : 'info'),
                SelectColumn::make('team_outlet_id')->disabled(fn (): bool => PanelAccess::isReadOnly())->label('Tim utama')->options($outlets)->placeholder('— belum dipetakan —')
                    ->afterStateUpdated($log('team_outlet_id')),
                SelectColumn::make('secondary_outlet_id')->disabled(fn (): bool => PanelAccess::isReadOnly())->label('Tim sekunder')->options($outlets)->placeholder('—')
                    ->afterStateUpdated($log('secondary_outlet_id')),
            ])
            ->filters([
                SelectFilter::make('business_line_id')->label('Lini bisnis')->options(fn () => BusinessLine::options())
                    ->default(fn () => (string) BusinessLine::defaultId()),
                TernaryFilter::make('mapped')
                    ->label('Pemetaan')
                    ->trueLabel('Sudah dipetakan')
                    ->falseLabel('Belum dipetakan')
                    ->queries(
                        true: fn ($query) => $query->where(fn ($q) => $q->whereNotNull('team_outlet_id')->orWhereNotNull('secondary_outlet_id')),
                        false: fn ($query) => $query->whereNull('team_outlet_id')->whereNull('secondary_outlet_id')->where('is_fulltime', false),
                    ),
            ]);
    }

    protected function getViewData(): array
    {
        $employees = Employee::active()->orderBy('code')->get(['id', 'code', 'is_fulltime', 'team_outlet_id', 'secondary_outlet_id']);

        return [
            'teams' => Outlet::active()->ordered()->with('stockKeepers:id,code,is_active')->get(['id', 'name'])->map(fn (Outlet $o) => [
                'outlet' => $o,
                'members' => $employees->where('team_outlet_id', $o->id),
                'pics' => $o->stockKeepers->where('is_active', true)->sortBy('code'),
            ]),
            'unmapped' => $employees->reject(fn (Employee $e) => $e->isMapped()),
        ];
    }
}
