<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('outlet'))
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable(),
                TextColumn::make('username')->searchable(),
                TextColumn::make('role')->label('Peran')->badge(),
                TextColumn::make('outlet.name')->label('Outlet')->placeholder('—'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('updated_at')->label('Diubah')->dateTime('d M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                EditAction::make(),
                // Sama dengan `php artisan session:revoke`: mis. tablet outlet hilang.
                Action::make('revokeSessions')
                    ->label('Putus sesi')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Semua perangkat yang login dengan akun ini akan keluar.')
                    ->action(function (User $record) {
                        $n = DB::table('sessions')->where('user_id', $record->id)->delete();
                        Notification::make()->title("{$n} sesi diputus untuk {$record->username}")->success()->send();
                    }),
            ]);
    }
}
