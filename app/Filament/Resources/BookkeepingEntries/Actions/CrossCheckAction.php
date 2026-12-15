<?php

namespace App\Filament\Resources\BookkeepingEntries\Actions;

use App\Models\BookkeepingEntry;
use App\Services\Kasir\BookkeepingCrossCheck;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;

/**
 * Manajer krosscek satu shift bila total harinya tidak cocok: centang yang cocok, tulis nominal sebenarnya di catatan
 * (dibaca owner). Selesai ditinjau dinyatakan per hari (Pembukuan > Per hari, BookkeepingCrossCheck::reviewDay).
 * Hanya manajer; terkunci bila gaji tanggal rekap sudah dibayar.
 */
class CrossCheckAction
{
    public static function make(): Action
    {
        return Action::make('crossCheck')
            ->authorize(fn (BookkeepingEntry $record): bool => BookkeepingCrossCheck::canCheck(Filament::auth()->user())
                && ! $record->isPayrollLocked())
            ->label('Krosscek')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->color(fn (BookkeepingEntry $record) => $record->isReviewed() ? 'success' : 'warning')
            ->modalHeading(fn (BookkeepingEntry $record) => "Krosscek {$record->outlet->name} · {$record->outletShift->label} · {$record->entry_date->translatedFormat('d M Y')}")
            ->modalDescription('Centang yang nominalnya cocok. Bila berbeda, tulis nominal sebenarnya di catatan untuk owner. Tandai ditinjau tetap dilakukan per hari di tampilan Per hari.')
            ->fillForm(fn (BookkeepingEntry $record) => [
                'sections' => $record->checks()->pluck('section')->all(),
                'notes' => collect(BookkeepingEntry::checkSections())->map(fn ($label, string $section) => $record->{"{$section}_note"})->all(),
            ])
            ->schema(fn (BookkeepingEntry $record) => [
                CheckboxList::make('sections')
                    ->label('Nominal yang cocok')
                    ->options(self::sectionOptions($record))
                    ->bulkToggleable(),
                Grid::make(2)->schema(collect(BookkeepingEntry::checkSections())
                    ->map(fn (string $label, string $section) => TextInput::make("notes.{$section}")
                        ->label("Catatan {$label}")
                        ->placeholder('mis. di aplikasi Rp120.000')
                        ->maxLength(255))
                    ->values()->all()),
            ])
            ->action(function (BookkeepingEntry $record, array $data, BookkeepingCrossCheck $crossCheck) {
                $crossCheck->sync($record, Filament::auth()->user(), $data['sections'] ?? [], $data['notes'] ?? []);
                Notification::make()
                    ->title('Krosscek disimpan')
                    ->success()
                    ->send();
            });
    }

    /**
     * @return array<string, string> bagian => label beserta nilainya
     */
    private static function sectionOptions(BookkeepingEntry $record): array
    {
        return collect(BookkeepingEntry::checkSections())
            ->map(fn (string $label, string $section) => "{$label}: Rp".number_format((int) $record->{$section}, 0, ',', '.'))
            ->all();
    }
}
