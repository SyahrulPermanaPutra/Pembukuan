<?php

namespace App\Filament\Resources\BookkeepingEntries\Actions;

use App\Models\BookkeepingEntry;
use App\Models\PayrollPayment;
use App\Services\Kasir\BookkeepingCrossCheck;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Manajer mencentang bagian rekap yang sudah cocok setelah dicocokkan dengan bukti (struk, mutasi, aplikasi ojol).
 * Hanya manajer; terkunci bila gaji tanggal rekap sudah dibayar.
 */
class CrossCheckAction
{
    public static function make(): Action
    {
        return Action::make('crossCheck')
            ->authorize(fn (BookkeepingEntry $record): bool => BookkeepingCrossCheck::canCheck(Filament::auth()->user())
                && ! PayrollPayment::covers($record->entry_date))
            ->label('Krosscek')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->color(fn (BookkeepingEntry $record) => $record->isFullyChecked() ? 'success' : 'warning')
            ->modalHeading(fn (BookkeepingEntry $record) => "Krosscek {$record->outlet->name} · {$record->outletShift->label} · {$record->entry_date->translatedFormat('d M Y')}")
            ->modalDescription('Centang bagian yang sudah cocok. Rekap dianggap sudah dicek bila semua bagian dicentang. Tulis temuan di tab Komentar.')
            ->fillForm(fn (BookkeepingEntry $record) => ['sections' => $record->checks()->pluck('section')->all()])
            ->schema(fn (BookkeepingEntry $record) => [
                CheckboxList::make('sections')
                    ->label('Bagian yang cocok')
                    ->options(self::sectionOptions($record))
                    ->bulkToggleable(),
            ])
            ->action(function (BookkeepingEntry $record, array $data, BookkeepingCrossCheck $crossCheck) {
                $crossCheck->sync($record, Filament::auth()->user(), $data['sections'] ?? []);
                Notification::make()
                    ->title($record->isFullyChecked() ? 'Rekap sudah dicek lengkap' : 'Krosscek disimpan')
                    ->success()
                    ->send();
            });
    }

    /**
     * @return array<string, string> bagian => label beserta nilainya
     */
    private static function sectionOptions(BookkeepingEntry $record): array
    {
        $record->loadMissing('participants.employee:id,code');

        return collect(BookkeepingEntry::checkSections())->map(fn (string $label, string $section) => $section === 'participants'
            ? "{$label}: ".($record->participants->pluck('employee.code')->implode(', ') ?: '—')
            : "{$label}: Rp".number_format((int) $record->{$section}, 0, ',', '.'))->all();
    }
}
