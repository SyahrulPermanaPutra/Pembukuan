<?php

namespace App\Filament\Resources\AuditLogs;

use App\Filament\Clusters\LogCluster;
use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Models\AuditLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Satu jejak audit untuk semua modul (aksi & perubahan data, termasuk pembukuan).
 */
class AuditLogResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $cluster = LogCluster::class;

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Aktivitas';

    protected static ?string $pluralModelLabel = 'audit log';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $summary = fn (?array $values) => collect($values ?? [])
            ->except(['created_at', 'updated_at'])
            ->map(fn ($v, $k) => "{$k}: ".(is_scalar($v) || $v === null ? var_export($v, true) : json_encode($v)))
            ->implode(' · ');

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i:s')->sortable(),
                TextColumn::make('actor_label')->label('Oleh')->description(fn (AuditLog $r) => $r->actor_type)->placeholder('sistem')->searchable(),
                TextColumn::make('action')->label('Aksi')->badge()->searchable(),
                TextColumn::make('target')->searchable(),
                TextColumn::make('detail')->limit(60)->wrap()->toggleable(),
                TextColumn::make('old_values')->label('Sebelum')->formatStateUsing(fn (AuditLog $r) => $summary($r->old_values))->wrap()->placeholder('—')->toggleable(),
                TextColumn::make('new_values')->label('Sesudah')->formatStateUsing(fn (AuditLog $r) => $summary($r->new_values))->wrap()->placeholder('—')->toggleable(),
                TextColumn::make('ip')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('subject_type')->label('Data')->options([
                    'bookkeeping_entry' => 'Pembukuan',
                ]),
                SelectFilter::make('actor_type')->label('Pelaku')->options(['user' => 'Admin/Outlet', 'employee' => 'Karyawan', 'system' => 'Sistem']),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditLogs::route('/'),
        ];
    }
}
