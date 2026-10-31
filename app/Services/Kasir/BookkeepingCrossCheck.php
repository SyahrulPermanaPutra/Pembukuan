<?php

namespace App\Services\Kasir;

use App\Models\AuditLog;
use App\Models\BookkeepingComment;
use App\Models\BookkeepingEntry;
use App\Models\PayrollPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Krosscek manajer atas rekap pembukuan:
 *  - manajer mencentang bagian rekap yang sudah cocok (lihat BookkeepingEntry::checkSections())
 *  - owner & manajer bisa saling berkomentar di rekap
 * Manajer tidak pernah mengubah angka rekap; centang & komentar tersimpan terpisah.
 */
class BookkeepingCrossCheck
{
    public static function canCheck(?User $user): bool
    {
        return $user !== null && $user->isManager() && $user->is_active;
    }

    /**
     * Samakan centang rekap dengan bagian yang dipilih manajer (yang tidak dipilih dilepas).
     *
     * @param  list<string>  $sections
     *
     * @throws ValidationException
     */
    public function sync(BookkeepingEntry $entry, User $manager, array $sections): void
    {
        if (! self::canCheck($manager)) {
            throw ValidationException::withMessages(['sections' => 'Hanya manajer yang bisa mencentang krosscek.']);
        }
        if (PayrollPayment::covers($entry->entry_date)) {
            throw ValidationException::withMessages(['sections' => 'Gaji tanggal ini sudah dibayar, krosscek terkunci.']);
        }

        $sections = array_values(array_intersect(array_keys(BookkeepingEntry::checkSections()), $sections));

        DB::transaction(function () use ($entry, $manager, $sections) {
            $current = $entry->checks()->pluck('section')->all();
            $removed = array_values(array_diff($current, $sections));
            $added = array_values(array_diff($sections, $current));

            $entry->checks()->whereIn('section', $removed)->delete();
            foreach ($added as $section) {
                $entry->checks()->create(['section' => $section, 'checked_by' => $manager->id, 'checked_at' => now()]);
            }

            if ($added || $removed) {
                AuditLog::record('bookkeeping_checked', "bookkeeping_entry:{$entry->id}", json_encode(['dicentang' => $added, 'dilepas' => $removed]));
            }
        });

        $entry->unsetRelation('checks');
    }

    public function comment(BookkeepingEntry $entry, User $author, string $body): BookkeepingComment
    {
        if (! $author->canViewPanel() || ! $author->is_active) {
            throw ValidationException::withMessages(['body' => 'Akun ini tidak bisa berkomentar.']);
        }

        $comment = $entry->comments()->create(['user_id' => $author->id, 'body' => trim($body)]);
        AuditLog::record('bookkeeping_commented', "bookkeeping_entry:{$entry->id}", "comment:{$comment->id}");

        return $comment;
    }
}
