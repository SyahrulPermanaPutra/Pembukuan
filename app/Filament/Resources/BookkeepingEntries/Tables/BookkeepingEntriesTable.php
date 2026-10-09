<?php

namespace App\Filament\Resources\BookkeepingEntries\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BookkeepingEntriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('outlet.name')
                    ->searchable(),
                TextColumn::make('entry_date')
                    ->date()
                    ->sortable(),
                TextColumn::make('shift')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('employee.name')
                    ->searchable(),
                TextColumn::make('start_time')
                    ->time()
                    ->sortable(),
                TextColumn::make('end_time')
                    ->time()
                    ->sortable(),
                TextColumn::make('transaksi')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('cash')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('qris')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('gofood')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('grabfood')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('spfood')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('tf_pesanan')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('selisih')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('created_by')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
