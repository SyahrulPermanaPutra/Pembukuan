<?php

namespace App\Filament\Resources\Employees\Schemas;

use App\Rules\SecurePin;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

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
                        TextInput::make('employee_number')->label('NIP')->maxLength(30)->unique(ignoreRecord: true)->placeholder('DD07RMA'),
                        TextInput::make('position')->label('Jabatan')->maxLength(100)->placeholder('PIC Outlet 2'),
                        Toggle::make('is_fulltime')
                            ->label('Karyawan fulltime')
                            ->helperText('Fulltime terikat 1 outlet tetap dan otomatis mengisi shift outlet itu setiap hari.')
                            ->live(),
                        Select::make('outlet_id')
                            ->label('Outlet tetap')
                            ->relationship('outlet', 'name')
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
                Section::make('Pemetaan tim (penempatan jadwal)')
                    ->description('Prioritas penempatan: tim utama → tim sekunder → tim lain. Parttime tanpa tim tidak dijadwalkan.')
                    ->columns(2)
                    ->schema([
                        Select::make('team_outlet_id')->label('Tim utama')->relationship('teamOutlet', 'name'),
                        Select::make('secondary_outlet_id')->label('Tim sekunder')->relationship('secondaryOutlet', 'name'),
                        Toggle::make('is_pic')->label('PIC outlet (boleh lihat jadwal tim & bisa jadi penanggung jawab stok)')->live(),
                    ]),
                Section::make('Tanggung jawab stok')
                    ->visible(fn (Get $get): bool => (bool) $get('is_pic'))
                    ->description('Hanya untuk PIC. Hanya penanggung jawab yang bisa mencatat pemakaian, barang masuk, transfer, dan opname stok outlet tersebut di portal.')
                    ->schema([
                        Select::make('stockOutlets')->label('Penanggung jawab stok di outlet')
                            ->relationship('stockOutlets', 'name')->multiple()->preload(),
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
}
