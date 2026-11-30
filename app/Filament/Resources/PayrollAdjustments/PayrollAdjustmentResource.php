<?php

namespace App\Filament\Resources\PayrollAdjustments;

use App\Filament\Resources\PayrollAdjustments\Pages\ManagePayrollAdjustments;
use App\Models\Employee;
use App\Models\PayrollAdjustment;
use App\Models\PayrollPayment;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Bonus / potongan manual per karyawan, mis. bonus performa menurut penilaian owner.
 */
class PayrollAdjustmentResource extends Resource
{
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
                    ->options(fn () => Employee::active()->orderBy('code')->get()->mapWithKeys(fn (Employee $e) => [$e->id => "{$e->code} – {$e->name}"]))
                    ->searchable()->required(),
                DatePicker::make('date')->label('Tanggal')->default(today())->required()
                    ->helperText('Masuk ke gaji periode yang memuat tanggal ini.')
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) {
                        if (PayrollPayment::covers($value)) {
                            $fail('Gaji untuk tanggal ini sudah dibayar.');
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
                TextColumn::make('date')->label('Tanggal')->date('d M Y')->sortable(),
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
                SelectFilter::make('employee_id')->label('Karyawan')->relationship('employee', 'code')->searchable(),
            ])
            ->recordActions([
                EditAction::make()->hidden(fn (PayrollAdjustment $r) => PayrollPayment::covers($r->date)),
                DeleteAction::make()->hidden(fn (PayrollAdjustment $r) => PayrollPayment::covers($r->date)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePayrollAdjustments::route('/'),
        ];
    }
}
