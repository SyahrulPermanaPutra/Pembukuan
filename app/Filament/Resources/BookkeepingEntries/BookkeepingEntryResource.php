<?php

namespace App\Filament\Resources\BookkeepingEntries;

use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\BookkeepingEntries\Pages\CreateBookkeepingEntry;
use App\Filament\Resources\BookkeepingEntries\Pages\EditBookkeepingEntry;
use App\Filament\Resources\BookkeepingEntries\Pages\ListBookkeepingEntries;
use App\Filament\Resources\BookkeepingEntries\Pages\ViewBookkeepingEntry;
use App\Filament\Resources\BookkeepingEntries\RelationManagers\CommentsRelationManager;
use App\Filament\Resources\BookkeepingEntries\RelationManagers\ParticipantsRelationManager;
use App\Filament\Resources\BookkeepingEntries\Schemas\BookkeepingEntryForm;
use App\Filament\Resources\BookkeepingEntries\Tables\BookkeepingEntriesTable;
use App\Models\BookkeepingEntry;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class BookkeepingEntryResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = BookkeepingEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Kasir';

    protected static ?string $navigationLabel = 'Pembukuan';

    protected static ?string $modelLabel = 'pembukuan';

    protected static ?string $pluralModelLabel = 'pembukuan';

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
            ParticipantsRelationManager::class,
            CommentsRelationManager::class,
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        $flagged = static::getEloquentQuery()->where('is_flagged', true)->count();

        return $flagged ? (string) $flagged : null;
    }

    /**
     * Hanya data lini bisnis yang sedang dipilih di panel (PanelLine).
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('outlet_id', PanelLine::outletIds());
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBookkeepingEntries::route('/'),
            'create' => CreateBookkeepingEntry::route('/create'),
            'view' => ViewBookkeepingEntry::route('/{record}'),
            'edit' => EditBookkeepingEntry::route('/{record}/edit'),
        ];
    }
}
