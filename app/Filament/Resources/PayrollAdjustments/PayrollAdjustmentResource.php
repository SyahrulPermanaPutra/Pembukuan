<?php

namespace App\Filament\Resources\PayrollAdjustments;

use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\PayrollAdjustments\Pages\ManagePayrollAdjustments;
use App\Models\Employee;
use App\Models\PayrollAdjustment;
use App\Models\PayrollPayment;
use App\Services\Payroll\PayrollPeriod;
use App\Support\PanelLine;
use BackedEnum;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Bonus / potongan manual per karyawan, mis. bonus performa menurut penilaian owner.
 */
class PayrollAdjustmentResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = PayrollAdjustment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Penggajian';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Bonus & Potongan Lain';

    protected static ?string $modelLabel = 'bonus / potongan';

    protected static ?string $pluralModelLabel = 'bonus & potongan lain';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('employee_id')->label('Karyawan')
                    ->options(fn () => Employee::active()->forLine(PanelLine::id())->orderBy('code')->get()->mapWithKeys(fn (Employee $e) => [$e->id => "{$e->code} – {$e->name}"]))
                    ->searchable()->required(),
                // Disimpan sebagai tanggal tutup buku bulan itu (mis. Gaji November → 28 Nov).
                Select::make('date')->label('Gaji bulan')->required()
                    ->options(fn () => self::monthEndOptions())
                    ->default(fn () => PayrollPeriod::containing(today())[1]->toDateString())
                    ->afterStateHydrated(function (Select $component, $state) {
                        if ($state) {
                            $component->state(PayrollPeriod::containing(CarbonImmutable::parse($state))[1]->toDateString());
                        }
                    })
                    ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                        if (PayrollPayment::covers($value, PayrollPayment::lineOfEmployee((int) $get('employee_id')) ?? PanelLine::id())) {
                            $fail('Gaji bulan ini sudah dibayar.');
                        }
                    }),
                Select::make('type')->label('Jenis')->options(PayrollAdjustment::TYPES)->default(PayrollAdjustment::BONUS)->required()
                    ->helperText('Telat (manual): untuk telat yang tidak tercatat di absen aplikasi, mis. hasil cek CCTV.'),
                TextInput::make('amount')->label('Nominal')->integer()->minValue(1)->prefix('Rp')->required(),
                TextInput::make('note')->label('Keterangan')->placeholder('mis. Bonus performa – pelayanan bagus')->maxLength(255)->required()->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['employee:id,code,name', 'creator:id,username']))
            ->defaultSort('date', 'desc')
            ->description('Bonus atau potongan di luar perhitungan otomatis, mis. bonus performa dari owner atau kasbon. Tampil di rekap gaji dan slip karyawan beserta keterangannya. Jenis "Telat (manual)" (rekap kertas / cek CCTV) ikut mode Potongan Telat: selama mode hanya informasi, tidak memotong gaji dan tidak tampil di slip karyawan.')
            ->columns([
                TextColumn::make('date')->label('Gaji bulan')->sortable()
                    ->formatStateUsing(fn ($state) => PayrollPeriod::containing(CarbonImmutable::parse($state))[1]->translatedFormat('F Y')),
                TextColumn::make('employee.code')->label('Kode')->weight('bold')->searchable(),
                TextColumn::make('employee.name')->label('Nama')->searchable(),
                TextColumn::make('type')->label('Jenis')->badge()
                    ->formatStateUsing(fn (string $state) => PayrollAdjustment::TYPES[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        PayrollAdjustment::DEDUCTION => 'danger', PayrollAdjustment::LATE => 'warning', default => 'success'
                    }),
                TextColumn::make('amount')->label('Nominal')->money('IDR', decimalPlaces: 0),
                TextColumn::make('note')->label('Keterangan')->wrap(),
                TextColumn::make('creator.username')->label('Dibuat oleh')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')->label('Jenis')->options(PayrollAdjustment::TYPES),
                SelectFilter::make('employee_id')->label('Karyawan')->relationship('employee', 'code', fn ($query) => $query->forLine(PanelLine::id()))->searchable(),
            ])
            ->recordActions([
                EditAction::make()->hidden(fn (PayrollAdjustment $r) => PayrollPayment::covers($r->date, PayrollPayment::lineOfEmployee($r->employee_id))),
                DeleteAction::make()->hidden(fn (PayrollAdjustment $r) => PayrollPayment::covers($r->date, PayrollPayment::lineOfEmployee($r->employee_id))),
            ]);
    }

    /**
     * Bulan gaji → tanggal tutup bukunya, mis. "2026-11-28" => "November 2026".
     *
     * @return array<string, string>
     */
    private static function monthEndOptions(): array
    {
        $options = [];
        foreach (PayrollPeriod::monthOptions(12, 1) as $ym => $label) {
            [$y, $m] = array_map('intval', explode('-', $ym));
            $options[PayrollPeriod::forMonth($y, $m)[1]->toDateString()] = $label;
        }

        return $options;
    }

    /**
     * Hanya data lini bisnis yang sedang dipilih di panel (PanelLine).
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('employee_id', PanelLine::employeeIds());
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePayrollAdjustments::route('/'),
        ];
    }
}
