<?php

namespace App\Filament\Resources\BookkeepingEntries\Actions;

use App\Exceptions\PosUnavailableException;
use App\Models\BookkeepingEntry;
use App\Models\PayrollPayment;
use App\Services\Kasir\PosSales;
use App\Support\PanelAccess;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Admin mengisi ulang total transaksi & GoFood/GrabFood/ShopeeFood rekap dari POS XenPOS (mis. rekap dikirim saat POS gagal,
 * atau kasir menutup shift POS setelah rekap). Terkunci bila gaji tanggal rekap sudah dibayar.
 */
class SyncPosAction
{
    public static function make(): Action
    {
        return Action::make('syncPos')
            ->authorize(fn (BookkeepingEntry $record): bool => PanelAccess::canWrite() && ! PayrollPayment::covers($record->entry_date))
            ->visible(fn (BookkeepingEntry $record): bool => PosSales::isEnabledFor($record->outlet))
            ->label('Ambil dari POS')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(fn (BookkeepingEntry $record) => "Ambil transaksi dari POS · {$record->outlet->name} · {$record->outletShift->label} · {$record->entry_date->translatedFormat('d M Y')}")
            ->modalDescription(fn (BookkeepingEntry $record) => 'Total transaksi sekarang Rp'.number_format((int) $record->transaksi, 0, ',', '.').' serta GoFood, GrabFood, ShopeeFood akan diganti dengan angka POS, dan selisih dihitung ulang.')
            ->action(function (BookkeepingEntry $record, PosSales $posSales) {
                $old = (int) $record->transaksi;
                try {
                    $posSales->sync($record);
                } catch (PosUnavailableException $e) {
                    Notification::make()->title('Gagal mengambil dari POS')->body($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()
                    ->title('Transaksi diperbarui dari POS')
                    ->body('Rp'.number_format($old, 0, ',', '.').' → Rp'.number_format((int) $record->transaksi, 0, ',', '.')." ({$record->pos_transaction_count} transaksi)")
                    ->success()
                    ->send();
            });
    }
}
