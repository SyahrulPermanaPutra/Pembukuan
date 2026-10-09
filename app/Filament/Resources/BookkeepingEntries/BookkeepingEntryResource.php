<?php

namespace App\Filament\Resources\BookkeepingEntries;

use App\Filament\Resources\BookkeepingEntries\Pages\CreateBookkeepingEntry;
use App\Filament\Resources\BookkeepingEntries\Pages\EditBookkeepingEntry;
use App\Filament\Resources\BookkeepingEntries\Pages\ListBookkeepingEntries;
use App\Filament\Resources\BookkeepingEntries\Schemas\BookkeepingEntryForm;
use App\Filament\Resources\BookkeepingEntries\Tables\BookkeepingEntriesTable;
use App\Models\BookkeepingEntry;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class BookkeepingEntryResource extends Resource
{
    protected static ?string $model = BookkeepingEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'php artisan make:filament-resource Employee --generate';

    public static function form(Schema $schema): Schema
    {
        return BookkeepingEntryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BookkeepingEntriesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBookkeepingEntries::route('/'),
            'create' => CreateBookkeepingEntry::route('/create'),
            'edit' => EditBookkeepingEntry::route('/{record}/edit'),
        ];
    }
}
