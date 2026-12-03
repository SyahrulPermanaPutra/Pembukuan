<?php

namespace App\Filament\Resources\Outlets\Tables;

use App\Models\Outlet;
use App\Support\PanelAccess;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class OutletsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('shifts')->withCount(['teamMembers', 'fulltimeEmployees']))
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->label('Outlet')->searchable()->sortable(),
                TextColumn::make('code')->label('Kode')->badge()->color('gray'),
                TextColumn::make('businessLine.name')->label('Lini bisnis')->badge(),
                TextColumn::make('shifts')
                    ->label('Shift (kapasitas)')
                    ->state(fn (Outlet $record) => $record->shifts->map(fn ($s) => str_replace('Shift ', '', $s->label)." ({$s->capacity})")->implode(', ') ?: '—'),
                TextColumn::make('fulltime_employees_count')->label('Fulltime')->alignCenter(),
                TextColumn::make('team_members_count')->label('Anggota tim')->alignCenter(),
                IconColumn::make('has_location')
                    ->label('Koordinat')
                    ->boolean()
                    ->state(fn (Outlet $record) => $record->hasCoordinates()),
                IconColumn::make('website_visible')
                    ->label('Website')
                    ->boolean()
                    ->tooltip(fn (Outlet $record) => $record->website_photo_path ? 'Foto lokasi sudah ada' : 'Belum ada foto lokasi'),
                ToggleColumn::make('is_active')->disabled(fn (): bool => PanelAccess::isReadOnly())->label('Aktif'),
            ])
            ->recordActions([
                EditAction::make(),
                ViewAction::make()->visible(fn (): bool => PanelAccess::isReadOnly()),
            ]);
    }
}
