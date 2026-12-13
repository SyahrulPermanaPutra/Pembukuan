<?php

namespace App\Filament\Resources\LoginLogs;

use App\Filament\Clusters\LogCluster;
use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\LoginLogs\Pages\ListLoginLogs;
use App\Models\LoginLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class LoginLogResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = LoginLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static ?string $cluster = LogCluster::class;

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Login';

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
                    ->formatStateUsing(fn (string $state): string => self::eventLabels()[$state] ?? $state)
                    ->description(fn (LoginLog $record): ?string => $record->guard === 'employee' && $record->user_id === null && str_ends_with($record->event, '_failed') ? 'Kode tidak terdaftar' : null)
                    ->color(fn (string $state) => match (true) {
                        $state === 'login_success' => 'success',
                        str_ends_with($state, '_inactive'), str_ends_with($state, '_no_pin'), str_ends_with($state, '_throttled') => 'warning',
                        str_ends_with($state, '_failed'), str_ends_with($state, '_locked') => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('ip')->label('IP')->searchable(),
                TextColumn::make('user_agent')->label('Perangkat')->limit(40)->tooltip(fn (LoginLog $record) => $record->user_agent)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('event')->label('Kejadian')->options(self::eventLabels()),
                SelectFilter::make('guard')->label('Akun')->options(['web' => 'Admin/Outlet', 'employee' => 'Karyawan']),
            ]);
    }

    /**
     * Label kejadian. Kegagalan karyawan dicatat per alasan oleh EmployeePinVerifier
     * (prefix login_ = halaman login, recap_ = konfirmasi PIN rekan saat rekap).
     *
     * @return array<string, string>
     */
    public static function eventLabels(): array
    {
        return [
            'login_success' => 'Login berhasil',
            'login_failed' => 'Login gagal: kode/PIN atau sandi salah',
            'login_no_pin' => 'Login gagal: PIN belum diatur',
            'login_inactive' => 'Login gagal: akun nonaktif',
            'login_wrong_portal' => 'Login gagal: portal lini bisnis lain',
            'login_locked' => 'Login gagal: akun terkunci',
            'login_throttled' => 'Login gagal: terlalu banyak percobaan',
            'recap_failed' => 'Rekap: kode/PIN rekan salah',
            'recap_no_pin' => 'Rekap: PIN rekan belum diatur',
            'recap_inactive' => 'Rekap: rekan nonaktif',
            'recap_locked' => 'Rekap: akun rekan terkunci',
            'recap_throttled' => 'Rekap: terlalu banyak percobaan',
            'logout' => 'Logout',
            'session_expired' => 'Sesi habis',
            'session_revoked' => 'Sesi diputus',
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLoginLogs::route('/'),
        ];
    }
}
