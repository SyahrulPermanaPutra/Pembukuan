<?php

namespace App\Filament\Resources\BookkeepingEntries\RelationManagers;

use App\Models\BookkeepingComment;
use App\Services\Kasir\BookkeepingCrossCheck;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Diskusi krosscek antara owner & manajer pada satu rekap (tidak terlihat karyawan).
 * Tetap bisa ditulis di halaman lihat (manajer) maupun edit (owner).
 */
class CommentsRelationManager extends RelationManager
{
    protected static string $relationship = 'comments';

    protected static ?string $title = 'Komentar';

    protected static ?string $modelLabel = 'komentar';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->comments()->count();

        return $count ? (string) $count : null;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Textarea::make('body')->label('Komentar')->required()->maxLength(1000)->rows(4)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('author:id,name,role'))
            ->defaultSort('created_at')
            ->paginated(false)
            ->emptyStateHeading('Belum ada komentar')
            ->columns([
                TextColumn::make('author.name')->label('Dari')->weight('bold')->placeholder('akun dihapus')
                    ->description(fn (BookkeepingComment $record) => $record->author?->role?->getLabel()),
                TextColumn::make('body')->label('Komentar')->wrap(),
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Tulis komentar')
                    ->createAnother(false)
                    ->using(fn (array $data) => app(BookkeepingCrossCheck::class)
                        ->comment($this->getOwnerRecord(), Filament::auth()->user(), $data['body'])),
            ]);
    }
}
