<?php

namespace App\Filament\Resources\Outlets\RelationManagers;

use App\Enums\ShiftFillMode;
use App\Models\OutletShift;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class ShiftsRelationManager extends RelationManager
{
    protected static string $relationship = 'shifts';

    protected static ?string $title = 'Shift';

    protected static ?string $modelLabel = 'shift';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')
                    ->label('Kode shift')
                    ->helperText('pagi / middle / sore, atau nama lain')
                    ->datalist(['pagi', 'middle', 'sore'])
                    ->required()
                    ->alphaDash()
                    ->maxLength(20)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('outlet_id', $this->getOwnerRecord()->id)),
                TextInput::make('label')->required()->maxLength(50)->placeholder('Shift Pagi'),
                TimePicker::make('start_time')->label('Jam masuk')->seconds(false)->required(),
                TimePicker::make('end_time')->label('Jam pulang')->seconds(false)->required(),
                TextInput::make('capacity')->label('Kapasitas (orang)')->numeric()->minValue(0)->maxValue(20)->default(2)->required()
                    ->helperText(fn () => $this->usesStations() ? 'Tidak dipakai di lini berstasiun: isi Minimal orang per stasiun di bawah.' : null),
                Select::make('fill_mode')->label('Cara pengisian')->options(ShiftFillMode::class)->default(ShiftFillMode::Request)->required(),
                Toggle::make('requires_recap')->label('Wajib rekap pembukuan sendiri')
                    ->helperText('Matikan untuk shift yang ikut rekap shift lain (mis. middle). Shift boleh melewati tengah malam, mis. 16:00–00:30.')
                    ->default(true)
                    ->live(),
                Select::make('recap_opens_before_end_minutes')
                    ->label('Rekap mulai bisa dikirim')
                    ->options(OutletShift::recapOpeningOptions())
                    ->placeholder(fn () => 'Default ('.(OutletShift::recapOpeningOptions()[(int) config('kasir.recap_opens_before_end_minutes')] ?? config('kasir.recap_opens_before_end_minutes').' menit sebelum selesai').')')
                    ->helperText('Sebelum jam ini shift tampil "Belum dibuka" di HP karyawan. Batas akhir rekap tetap '.((int) config('kasir.recap_grace_minutes') / 60).' jam setelah shift selesai, lalu susulan sampai '.(config('kasir.late_recap_until') ?: '-').' besoknya.')
                    ->visible(fn (Get $get) => (bool) $get('requires_recap')),
                Repeater::make('stationCapacities')
                    ->label('Minimal orang per stasiun')
                    ->relationship()
                    ->visible(fn () => $this->usesStations())
                    ->columns(3)
                    ->schema([
                        Select::make('station_id')->label('Stasiun')
                            ->options(fn () => $this->getOwnerRecord()->businessLine->stations()->pluck('name', 'id'))
                            ->required()
                            ->distinct()
                            ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                        TextInput::make('weekday_capacity')->label('Senin–Jumat')->numeric()->minValue(0)->maxValue(20)->default(1)->required(),
                        TextInput::make('weekend_capacity')->label('Sabtu–Minggu')->numeric()->minValue(0)->maxValue(20)->default(1)->required(),
                    ])
                    ->defaultItems(0)
                    ->addActionLabel('Tambah stasiun')
                    ->helperText('Minimal orang tiap stasiun di shift ini, wajib terisi (mis. OP 1, CL 1); diisi dari yang me-request, lalu staf tanpa request. Total per hari diatur di data Outlet. Stasiun yang tidak dicantumkan = 0.')
                    ->columnSpanFull(),
            ]);
    }

    private function usesStations(): bool
    {
        return $this->getOwnerRecord()->businessLine?->usesStations() ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('stationCapacities.station'))
            ->recordTitleAttribute('label')
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('label'),
                TextColumn::make('name')->label('Kode')->badge()->color('gray'),
                TextColumn::make('start_time')->label('Masuk')->time('H:i'),
                TextColumn::make('end_time')->label('Pulang')->time('H:i'),
                TextColumn::make('capacity')->label('Kapasitas')->alignCenter()
                    ->state(fn (OutletShift $record) => $this->usesStations()
                        ? $record->stationCapacities->map(fn ($c) => "{$c->station->name} {$c->weekday_capacity}/{$c->weekend_capacity}")->implode(', ') ?: '—'
                        : $record->capacity)
                    ->tooltip(fn () => $this->usesStations() ? 'Per stasiun: Senin–Jumat / Sabtu–Minggu' : null),
                TextColumn::make('fill_mode')->label('Pengisian')->badge(),
                IconColumn::make('requires_recap')->label('Rekap')->boolean(),
                TextColumn::make('recap_opens_before_end_minutes')->label('Rekap dibuka')
                    ->state(fn (OutletShift $record) => $record->requires_recap ? $record->recapOpeningLabel() : '—')
                    ->color(fn (OutletShift $record) => $record->recap_opens_before_end_minutes === null ? 'gray' : null),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
                // Shift yang sudah dipakai jadwal/rekap tidak boleh dihapus (jadwal & gaji ikut hilang).
                DeleteAction::make()
                    ->disabled(fn (OutletShift $record) => $record->isInUse())
                    ->tooltip(fn (OutletShift $record) => $record->isInUse() ? 'Sudah dipakai jadwal atau rekap. Ubah jam/kapasitas, atau matikan "Rekap" bila tidak dipakai lagi.' : null),
            ]);
    }
}
