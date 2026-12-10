<?php

namespace App\Filament\Resources\BookkeepingEntries\Schemas;

use App\Models\BookkeepingEntry;
use App\Models\Employee;
use App\Models\OutletShift;
use App\Services\Stok\Quantity;
use App\Support\PanelLine;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class BookkeepingEntryForm
{
    public static function configure(Schema $schema): Schema
    {
        $money = fn (string $name, string $label) => TextInput::make($name)
            ->label($label)
            ->numeric()
            ->minValue(0)
            ->maxValue(999_999_999)
            ->prefix('Rp')
            ->default(0)
            ->required();

        return $schema
            ->components([
                Section::make('Shift')
                    ->columns(3)
                    ->schema([
                        Select::make('outlet_id')->label('Outlet')->relationship('outlet', 'name', fn ($query) => $query->forLine(PanelLine::id()))->required()->live()
                            ->afterStateUpdated(fn (Set $set) => $set('outlet_shift_id', null)),
                        DatePicker::make('entry_date')->label('Tanggal kerja')->required()->default(today()),
                        Select::make('outlet_shift_id')
                            ->label('Shift')
                            ->options(fn (Get $get) => OutletShift::query()->where('outlet_id', $get('outlet_id'))->orderBy('sort_order')->pluck('label', 'id'))
                            ->required()
                            ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule
                                ->where('outlet_id', $get('outlet_id'))
                                ->where('entry_date', $get('entry_date')))
                            ->validationMessages(['unique' => 'Shift ini sudah direkap pada tanggal tersebut.']),
                        TimePicker::make('start_time')->label('Jam mulai')->seconds(false),
                        TimePicker::make('end_time')->label('Jam selesai')->seconds(false),
                        Select::make('participant_ids')
                            ->label('Petugas (dibayar per shift)')
                            ->helperText('Diisi admin tanpa konfirmasi PIN. Ubah petugas rekap yang sudah ada lewat tab Petugas.')
                            ->multiple()
                            ->options(fn () => Employee::active()->forLine(PanelLine::id())->orderBy('code')->pluck('code', 'id'))
                            ->required()
                            ->dehydrated(false)
                            ->visibleOn('create'),
                    ]),
                Section::make('Nominal')
                    ->description('Selisih dihitung otomatis: total penerimaan − total transaksi.')
                    ->columns(3)
                    ->schema([
                        $money('transaksi', 'Total transaksi'),
                        // Online food dari POS: tidak bisa diubah; admin memberi catatan di bagian bawah.
                        ...collect(BookkeepingEntry::RECEIPT_FIELDS)->map(fn (string $label, string $name) => array_key_exists($name, BookkeepingEntry::ONLINE_FIELDS)
                            ? $money($name, $label)->disabled(fn (?BookkeepingEntry $record) => $record?->pos_synced_at !== null)
                                ->helperText(fn (?BookkeepingEntry $record) => $record?->pos_synced_at ? 'Dari POS (ubah lewat "Ambil dari POS")' : null)
                            : $money($name, $label))->values()->all(),
                    ]),
                Section::make('Catatan cash, QRIS & online food')
                    ->description('Hasil krosscek manajer atas uang cash yang diterima, mutasi QRIS / aplikasi GoFood / GrabFood / ShopeeFood (mis. selisih nominal). Koreksi angkanya di bagian Nominal.')
                    ->columns(4)
                    ->schema(collect(BookkeepingEntry::checkSections())->map(fn (string $method, string $field) => TextInput::make("{$field}_note")
                        ->label("Catatan {$method}")->maxLength(255))->values()->all())
                    ->hiddenOn('create'),
                Section::make('Krosscek manajer')
                    ->description('Bagian yang sudah dicentang cocok oleh manajer. Centang bagian yang angkanya diedit akan dihapus agar dicek ulang.')
                    ->schema([
                        TextEntry::make('manager_reviewed_at')->label('Status tinjauan manajer')
                            ->state(fn (?BookkeepingEntry $record) => $record?->isReviewed()
                                ? "Selesai ditinjau — {$record->managerReviewer?->name} · {$record->manager_reviewed_at->translatedFormat('d M H:i')}"
                                : 'Belum selesai ditinjau')
                            ->color(fn (?BookkeepingEntry $record) => $record?->isReviewed() ? 'success' : 'warning')
                            ->badge(),
                        TextEntry::make('cross_check')
                            ->hiddenLabel()
                            ->state(function (?BookkeepingEntry $record): array {
                                $checks = $record?->checks()->with('checker:id,name')->get()->keyBy('section') ?? collect();

                                return collect(BookkeepingEntry::checkSections())->map(fn (string $label, string $section) => ($check = $checks->get($section))
                                    ? "✓ {$label} — {$check->checker?->name} · {$check->checked_at->translatedFormat('d M H:i')}"
                                    : "✗ {$label} — belum dicek")->values()->all();
                            })
                            ->color(fn (string $state) => str_starts_with($state, '✓') ? 'success' : 'gray')
                            ->badge(),
                    ])
                    ->hiddenOn('create'),
                Section::make('Tinjauan')
                    ->columns(2)
                    ->schema([
                        Toggle::make('is_flagged')->label('Perlu ditinjau'),
                        TextInput::make('flag_reason')->label('Alasan')->maxLength(255),
                        TextEntry::make('warning_reason')->label('Peringatan (shift tetap masuk gaji)')->placeholder('—')->columnSpanFull(),
                        TextEntry::make('physical_info')->label('Fisik dari petugas (info, stok tidak berubah)')->placeholder('—')
                            ->state(fn ($record) => collect($record?->physical_info)->map(fn ($qty, $name) => $name.': '.Quantity::format((float) $qty))->implode(' · ') ?: null)
                            ->columnSpanFull(),
                        TextEntry::make('stock_summary')->label('Stok shift (terpakai · sisa sistem · fisik)')->placeholder('—')
                            ->state(fn ($record) => collect($record?->stock_summary)->map(fn (array $r, string $name) => "{$name}: pakai ".Quantity::format($r['terpakai'])
                                .(empty($r['susut']) ? '' : ' · minus (rusak/susut) '.Quantity::format($r['susut']))
                                .' · sisa '.Quantity::format($r['sisa']).' · fisik '.($r['fisik'] === null ? '–' : Quantity::format($r['fisik']).(isset($r['pack']) ? ' (slop meja)' : '')))->values()->all() ?: null)
                            ->listWithLineBreaks()
                            ->columnSpanFull(),
                    ])
                    ->visibleOn('edit'),
            ]);
    }
}
