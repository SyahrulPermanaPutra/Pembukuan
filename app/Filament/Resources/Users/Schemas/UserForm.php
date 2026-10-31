<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\UserRole;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Akun')
                    ->description('Akun username/password untuk panel ini: admin / owner (akses penuh) atau manajer (hanya melihat). Karyawan memakai kode + PIN (menu Karyawan).')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->label('Nama')->required()->maxLength(100),
                        TextInput::make('username')->required()->alphaDash()->maxLength(50)->unique(ignoreRecord: true),
                        TextInput::make('email')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
                        TextInput::make('password')
                            ->password()
                            ->revealable()
                            ->rule(Password::min(10))
                            ->required(fn (string $operation) => $operation === 'create')
                            ->dehydrated(fn (?string $state) => filled($state))
                            ->helperText(fn (string $operation) => $operation === 'edit' ? 'Kosongkan bila tidak diganti.' : null),
                        Select::make('role')->label('Peran')->options(UserRole::class)->default(UserRole::Admin->value)->required()
                            // Akun sendiri tidak bisa diturunkan perannya (cegah owner terkunci dari panel).
                            ->disabled(fn (?User $record) => $record?->is(auth()->user()) ?? false)
                            ->helperText('Manajer bisa membuka dashboard & semua menu, tetapi tidak bisa mengubah data.'),
                        Toggle::make('is_active')->label('Aktif')->default(true)
                            // Akun sendiri tidak bisa dinonaktifkan (cegah owner terkunci dari panel).
                            ->disabled(fn (?User $record) => $record?->is(auth()->user()) ?? false),
                    ]),
            ]);
    }
}
