<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\UserRole;
use App\Models\BusinessLine;
use App\Models\User;
use App\Support\PanelAccess;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        $isManager = fn (Get $get): bool => UserRole::tryFrom((string) ($get('role') instanceof UserRole ? $get('role')->value : $get('role'))) === UserRole::Manager;

        return $schema
            ->components([
                Section::make('Akun')
                    ->description('Akun username/password untuk panel ini: admin / owner (akses penuh) atau manajer (sesuai halaman yang dicentang). Karyawan memakai kode + PIN (menu Karyawan).')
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
                        Select::make('role')->label('Peran')->options(UserRole::class)->default(UserRole::Admin->value)->required()->live()
                            // Akun sendiri tidak bisa diturunkan perannya (cegah owner terkunci dari panel).
                            ->disabled(fn (?User $record) => $record?->is(auth()->user()) ?? false)
                            ->helperText('Manajer bisa mengubah data di halaman & lini bisnis yang dicentang di bawah. Pembukuan: hanya krosscek & catatan. Akun Login, upah per shift, potongan telat, dan bonus "Semua outlet": hanya melihat.'),
                        Toggle::make('is_active')->label('Aktif')->default(true)
                            // Akun sendiri tidak bisa dinonaktifkan (cegah owner terkunci dari panel).
                            ->disabled(fn (?User $record) => $record?->is(auth()->user()) ?? false),
                    ]),
                Section::make('Akses manajer')
                    ->description('Halaman yang tidak dicentang hilang dari menu dan tidak bisa dibuka lewat link. Admin selalu bisa membuka semuanya.')
                    ->visible($isManager)
                    ->schema([
                        CheckboxList::make('business_line_ids')
                            ->label('Lini bisnis yang boleh diakses')
                            ->options(fn () => BusinessLine::options())
                            ->default(fn () => array_map('strval', array_keys(BusinessLine::options())))
                            // Kolom null (akun lama) = semua lini. Filament sudah mengubah null jadi [], jadi baca dari record.
                            ->afterStateHydrated(fn (CheckboxList $component, ?User $record) => $record && $component->state(array_map('strval', $record->business_line_ids ?? array_keys(BusinessLine::options()))))
                            ->dehydrateStateUsing(fn ($state) => array_values(array_map('intval', $state ?? [])))
                            ->required($isManager)
                            ->columns(3),
                        CheckboxList::make('panel_pages')
                            ->label('Halaman yang boleh dibuka')
                            ->options(fn () => self::pageOptions())
                            ->default(fn () => array_keys(self::pageOptions()))
                            // Kolom null (akun lama) = semua halaman.
                            ->afterStateHydrated(fn (CheckboxList $component, ?User $record) => $record && $component->state($record->panel_pages ?? array_keys(self::pageOptions())))
                            ->dehydrateStateUsing(fn ($state) => array_values($state ?? []))
                            ->bulkToggleable()
                            ->columns(2),
                    ]),
            ]);
    }

    /**
     * @return array<class-string, string> class => "Grup · Halaman"
     */
    private static function pageOptions(): array
    {
        $options = [];
        foreach (PanelAccess::pageOptions() as $group => $pages) {
            foreach ($pages as $class => $label) {
                $options[$class] = "{$group} · {$label}";
            }
        }

        return $options;
    }
}
