<?php

namespace App\Filament\Resources\Employees\Schemas;

use App\Filament\Pages\StockKeepers;
use App\Filament\Pages\TeamMapping;
use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\Station;
use App\Rules\SecurePin;
use App\Support\PanelLine;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class EmployeeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Data karyawan')
                    ->columns(2)
                    ->schema([
                        TextInput::make('code')
                            ->label('Kode karyawan')
                            ->helperText('2–16 huruf besar/angka/tanda hubung, mis. SGH. Dipakai untuk login.')
                            ->required()
                            ->minLength(2)
                            ->maxLength(16)
                            ->regex('/^[A-Za-z0-9\-]+$/')
                            ->extraInputAttributes(['style' => 'text-transform:uppercase'])
                            ->dehydrateStateUsing(fn (?string $state) => strtoupper((string) $state))
                            ->unique(ignoreRecord: true),
                        TextInput::make('name')->label('Nama')->required()->maxLength(100),
                        Select::make('business_line_id')
                            ->label('Lini bisnis')
                            ->options(fn () => BusinessLine::options())
                            ->default(fn () => PanelLine::id())
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('station_id', null))
                            ->helperText('Menentukan portal login, outlet, dan jadwal karyawan ini.'),
                        // Stasiun awal hanya saat membuat karyawan; setelahnya diubah di Jadwal → Pemetaan Tim.
                        Select::make('station_id')
                            ->label('Stasiun')
                            ->options(fn (Get $get) => Station::query()->where('business_line_id', $get('business_line_id'))->orderBy('sort_order')->pluck('name', 'id'))
                            ->visible(fn (Get $get, string $operation) => $operation === 'create' && Station::query()->where('business_line_id', $get('business_line_id'))->exists())
                            ->required(fn (Get $get, string $operation) => $operation === 'create' && Station::query()->where('business_line_id', $get('business_line_id'))->exists())
                            ->helperText('Karyawan hanya dijadwalkan di slot stasiunnya. Selanjutnya diubah di Pemetaan Tim.'),
                        TextInput::make('employee_number')->label('NIP')->maxLength(30)->unique(ignoreRecord: true)->placeholder('DD07RMA'),
                        TextInput::make('position')->label('Jabatan')->maxLength(100)->placeholder('PIC Outlet 2'),
                        Toggle::make('is_fulltime')
                            ->label('Karyawan fulltime')
                            ->helperText('Fulltime terikat 1 outlet tetap dan otomatis mengisi shift outlet itu setiap hari.')
                            ->live(),
                        Select::make('outlet_id')
                            ->label('Outlet tetap')
                            ->relationship('outlet', 'name', fn ($query, Get $get) => $query->where('business_line_id', $get('business_line_id')))
                            ->visible(fn (Get $get) => $get('is_fulltime'))
                            ->required(fn (Get $get) => $get('is_fulltime')),
                        Toggle::make('is_active')->label('Aktif')->default(true),
                        TextInput::make('pin')
                            ->label('PIN awal')
                            ->password()
                            ->revealable()
                            ->required()
                            ->rule(new SecurePin)
                            ->visibleOn('create')
                            ->helperText('Minimal 6 digit. Bisa diganti lewat aksi "Atur PIN".'),
                    ]),
                Section::make('Tim, stasiun & PIC')
                    ->schema([
                        Text::make(fn (?Employee $record) => self::placementSummary($record)),
                    ]),
                Section::make('Gaji khusus')
                    ->description('Kosongkan untuk aturan umum: upah per shift dari Rekap Gaji. Tunjangan PIC outlet diatur di Stok → PIC Outlet.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('meal_allowance_per_shift')->label('Uang makan/transport per shift')->integer()->minValue(0)->prefix('Rp')
                            ->helperText('Hanya bila berbeda dari umum, mis. 20.000 (upah shift naik sebesar selisihnya).'),
                        TextInput::make('monthly_salary')->label('Gaji bulanan')->integer()->minValue(0)->prefix('Rp')
                            ->helperText('Berlaku bila jumlah shift ≥ jumlah hari periode − jatah libur; shift kelebihan dibayar per shift. Bila kurang, dibayar per shift biasa.'),
                        TextInput::make('monthly_days_off')->label('Jatah libur per periode')->integer()->minValue(0)->maxValue(31)->default(3)->suffix('hari'),
                        TextInput::make('fixed_allowance')->label('Tunjangan tetap per periode')->integer()->minValue(0)->prefix('Rp')
                            ->helperText('Mis. PIC semua outlet. Dibayar sekali per periode gaji, di luar upah shift.'),
                        TextInput::make('fixed_allowance_label')->label('Keterangan tunjangan tetap')->maxLength(100)->placeholder('Tunjangan PIC semua outlet'),
                    ]),
                Section::make('Biodata')
                    ->collapsed()
                    ->columns(2)
                    ->schema([
                        TextInput::make('birth_place')->label('Tempat lahir')->maxLength(100),
                        DatePicker::make('birth_date')->label('Tanggal lahir'),
                        TextInput::make('domicile')->label('Domisili')->maxLength(255),
                        TextInput::make('phone')->label('No. HP')->tel()->maxLength(30),
                        TextInput::make('email')->email()->maxLength(255),
                        TextInput::make('latitude')->numeric()->minValue(-90)->maxValue(90)->step('any'),
                        TextInput::make('longitude')->numeric()->minValue(-180)->maxValue(180)->step('any'),
                    ]),
            ]);
    }

    /**
     * Tim, stasiun, dan PIC hanya diubah di satu tempat masing-masing (Pemetaan Tim, PIC Outlet);
     * form karyawan cukup menampilkan ringkasan + tautannya.
     */
    private static function placementSummary(?Employee $record): HtmlString
    {
        $link = fn (string $url, string $label) => '<a href="'.e($url).'" style="text-decoration:underline; font-weight:600">'.e($label).'</a>';
        $where = 'Ubah tim'.($record?->businessLine?->usesStations() ? ' & stasiun' : '').' di '.$link(TeamMapping::getUrl(), 'Jadwal → Pemetaan Tim')
            .'; PIC / penanggung jawab stok di '.$link(StockKeepers::getUrl(), 'Stok → PIC Outlet').'.';
        if ($record === null) {
            return new HtmlString('Setelah disimpan: '.$where);
        }

        $facts = array_filter([
            $record->station ? 'Stasiun: '.e($record->station->name) : null,
            'Tim utama: '.e($record->teamOutlet?->name ?? 'belum dipetakan'),
            $record->secondaryOutlet ? 'Tim sekunder: '.e($record->secondaryOutlet->name) : null,
            'PJ stok: '.e($record->stockOutlets->pluck('name')->implode(', ') ?: '—'),
        ]);

        return new HtmlString(implode(' · ', $facts).'<br>'.$where);
    }
}
