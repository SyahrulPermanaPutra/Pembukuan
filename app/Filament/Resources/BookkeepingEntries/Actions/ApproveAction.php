<?php

namespace App\Filament\Resources\BookkeepingEntries\Actions;

use App\Models\BookkeepingEntry;
use App\Services\Kasir\BookkeepingCrossCheck;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/**
 * Owner menyetujui rekap "perlu ditinjau" (biasanya setelah manajer selesai meninjau): shift masuk slip gaji.
 */
class ApproveAction
{
    public static function make(): Action
    {
        return Action::make('approve')
            ->authorize(fn (BookkeepingEntry $record): bool => BookkeepingCrossCheck::canApprove(Filament::auth()->user())
                && $record->is_flagged && ! $record->isPayrollLocked())
            ->label('Setujui')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('Setujui rekap?')
            ->modalDescription(fn (BookkeepingEntry $record) => ($record->isReviewed() ? '' : 'Rekap ini BELUM ditinjau manajer. ')
                .'Tanda "perlu ditinjau" dimatikan dan shift petugas masuk slip gaji.')
            ->action(function (BookkeepingEntry $record, BookkeepingCrossCheck $crossCheck) {
                $crossCheck->approve($record, Filament::auth()->user());
                Notification::make()->title('Rekap disetujui')->success()->send();
            });
    }

    public static function bulk(): BulkAction
    {
        return BulkAction::make('approveSelected')
            ->authorize(fn (): bool => BookkeepingCrossCheck::canApprove(Filament::auth()->user()))
            ->label('Setujui yang dipilih')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('Setujui rekap yang dipilih?')
            ->modalDescription('Hanya rekap yang sudah ditinjau manajer yang disetujui; sisanya dilewati.')
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records, BookkeepingCrossCheck $crossCheck) {
                $approved = $records->filter(fn (BookkeepingEntry $r) => $r->is_flagged && $r->isReviewed() && ! $r->isPayrollLocked())
                    ->each(fn (BookkeepingEntry $r) => $crossCheck->approve($r, Filament::auth()->user()));
                $skipped = $records->filter(fn (BookkeepingEntry $r) => $r->is_flagged)->count() - $approved->count();

                Notification::make()
                    ->title("{$approved->count()} rekap disetujui")
                    ->body($skipped ? "{$skipped} rekap dilewati (belum ditinjau manajer)." : null)
                    ->success()
                    ->send();
            });
    }
}
