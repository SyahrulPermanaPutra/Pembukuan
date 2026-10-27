<?php

namespace App\Filament\Resources\LoginLogs;

use App\Filament\Resources\LoginLogs\Pages\ListLoginLogs;
use App\Models\LoginLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class LoginLogResource extends Resource
{
    protected static ?string $model = LoginLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static string|UnitEnum|null $navigationGroup = 'Keamanan';

    protected static ?string $navigationLabel = 'Log Login';

    protected static ?string $pluralModelLabel = 'log login';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i:s')->sortable(),
                TextColumn::make('guard')->label('Akun')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'employee' ? 'Karyawan' : 'Admin/Outlet')
                    ->color(fn (string $state) => $state === 'employee' ? 'info' : 'gray'),
                TextColumn::make('username')->label('Username / kode')->searchable(),
                TextColumn::make('event')->label('Kejadian')->badge()
                    ->color(fn (string $state) => match ($state) {
                        'login_success' => 'success',
                        'login_failed', 'login_locked' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('ip')->label('IP')->searchable(),
                TextColumn::make('user_agent')->label('Perangkat')->limit(40)->tooltip(fn (LoginLog $record) => $record->user_agent)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('event')->label('Kejadian')->options([
                    'login_success' => 'Login berhasil',
                    'login_failed' => 'Login gagal',
                    'login_locked' => 'Akun terkunci',
                    'logout' => 'Logout',
                    'session_expired' => 'Sesi habis',
                    'session_revoked' => 'Sesi diputus',
                ]),
                SelectFilter::make('guard')->label('Akun')->options(['web' => 'Admin/Outlet', 'employee' => 'Karyawan']),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLoginLogs::route('/'),
        ];
    }
}
