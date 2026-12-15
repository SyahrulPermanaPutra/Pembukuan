<?php

namespace App\Services\Kasir;

use App\Models\AuditLog;
use App\Models\BookkeepingEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alur tinjau rekap pembukuan:
 *  1. Rekap dari portal karyawan masuk berstatus "perlu ditinjau" (is_flagged) -> belum masuk gaji.
 *  2. Manajer mencocokkan total per hari (Pembukuan > Per hari) dengan aplikasi/mutasi. Cocok -> reviewDay()
 *     menandai semua shift hari itu selesai ditinjau. Tidak cocok -> buka shift yang berbeda, krosscek
 *     (centang yang cocok + catatan {bagian}_note untuk owner), lalu tetap reviewDay() untuk hari itu.
 *  3. Owner/admin "Setujui": tanda tinjau dimatikan, shift petugas masuk slip gaji.
 * Manajer tidak pernah mengubah angka rekap; koreksi nominal dilakukan owner berdasarkan catatan manajer.
 */
class BookkeepingCrossCheck
{
    public static function canCheck(?User $user): bool
    {
        return $user !== null && $user->isManager() && $user->is_active;
    }

    public static function canApprove(?User $user): bool
    {
        return $user !== null && $user->isAdmin() && $user->is_active;
    }

    /**
     * Simpan krosscek manajer: centang (yang tidak dipilih dilepas), catatan per bagian, dan status selesai ditinjau.
     *
     * @param  list<string>  $sections
     * @param  array<string, ?string>  $notes  bagian => catatan
     *
     * @throws ValidationException
     */
    public function sync(BookkeepingEntry $entry, User $manager, array $sections, array $notes = [], ?bool $reviewed = null): void
    {
        if (! self::canCheck($manager)) {
            throw ValidationException::withMessages(['sections' => 'Hanya manajer yang bisa mencentang krosscek.']);
        }
        if ($entry->isPayrollLocked()) {
            throw ValidationException::withMessages(['sections' => 'Gaji tanggal ini sudah dibayar, krosscek terkunci.']);
        }

        $keys = array_keys(BookkeepingEntry::checkSections());
        $sections = array_values(array_intersect($keys, $sections));

        DB::transaction(function () use ($entry, $manager, $sections, $notes, $reviewed, $keys) {
            $current = $entry->checks()->pluck('section')->all();
            $removed = array_values(array_diff($current, $sections));
            $added = array_values(array_diff($sections, $current));

            $entry->checks()->whereIn('section', $removed)->delete();
            foreach ($added as $section) {
                $entry->checks()->create(['section' => $section, 'checked_by' => $manager->id, 'checked_at' => now()]);
            }

            foreach (array_intersect_key($notes, array_flip($keys)) as $section => $note) {
                $entry->{"{$section}_note"} = filled($note) ? mb_substr(trim($note), 0, 255) : null;
            }
            if ($reviewed !== null && $reviewed !== $entry->isReviewed()) {
                $entry->forceFill($reviewed
                    ? ['manager_reviewed_by' => $manager->id, 'manager_reviewed_at' => now()]
                    : ['manager_reviewed_by' => null, 'manager_reviewed_at' => null]);
            }
            $dirty = array_keys($entry->getDirty());
            $entry->save();

            if ($added || $removed || $dirty) {
                AuditLog::record('bookkeeping_checked', "bookkeeping_entry:{$entry->id}", json_encode(['dicentang' => $added, 'dilepas' => $removed, 'diubah' => $dirty]));
            }
        });

        $entry->unsetRelation('checks');
    }

    /**
     * Tinjauan manajer per hari (satu outlet, satu tanggal): total harian dicocokkan dengan aplikasi/mutasi, lalu
     * semua rekap shift hari itu dinyatakan selesai ditinjau. Bagian yang punya catatan (selisih yang ditulis di
     * krosscek per shift) tidak ikut dicentang. Rekap yang gajinya sudah dibayar dilewati.
     *
     * @return int jumlah rekap yang diubah
     *
     * @throws ValidationException
     */
    public function reviewDay(int $outletId, string $date, User $manager, bool $reviewed = true): int
    {
        if (! self::canCheck($manager)) {
            throw ValidationException::withMessages(['sections' => 'Hanya manajer yang bisa meninjau rekap.']);
        }

        $entries = BookkeepingEntry::query()->with('checks')->where('outlet_id', $outletId)->where('entry_date', $date)->get()
            ->reject(fn (BookkeepingEntry $entry) => $entry->isPayrollLocked() || $entry->isReviewed() === $reviewed);
        foreach ($entries as $entry) {
            $sections = $reviewed
                ? array_keys(array_filter(BookkeepingEntry::checkSections(), fn ($label, string $section) => blank($entry->{"{$section}_note"}), ARRAY_FILTER_USE_BOTH))
                : $entry->checks->pluck('section')->all();
            $this->sync($entry, $manager, $sections, [], $reviewed);
        }

        return $entries->count();
    }

    /**
     * Owner menyetujui rekap: tanda "perlu ditinjau" dimatikan sehingga shift-nya masuk slip gaji.
     *
     * @throws ValidationException
     */
    public function approve(BookkeepingEntry $entry, User $owner): void
    {
        if (! self::canApprove($owner)) {
            throw ValidationException::withMessages(['entry' => 'Hanya owner/admin yang bisa menyetujui rekap.']);
        }
        if (! $entry->is_flagged) {
            return;
        }

        $entry->update(['is_flagged' => false]);
        AuditLog::record('bookkeeping_approved', "bookkeeping_entry:{$entry->id}", $entry->isReviewed() ? 'ditinjau manajer' : 'tanpa tinjauan manajer');
    }
}
