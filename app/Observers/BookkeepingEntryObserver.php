<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\BookkeepingEntry;

/**
 * Jejak perubahan pembukuan ke audit_logs (pelaku dari guard web maupun employee).
 */
class BookkeepingEntryObserver
{
    public function created(BookkeepingEntry $e): void
    {
        AuditLog::recordChange($e, 'created', null, $e->getAttributes());
    }

    public function updated(BookkeepingEntry $e): void
    {
        $changes = collect($e->getChanges())->except('updated_at')->all();
        if (! $changes) {
            return;
        }
        AuditLog::recordChange($e, 'updated', array_intersect_key($e->getOriginal(), $changes), $changes);
    }

    public function deleted(BookkeepingEntry $e): void
    {
        AuditLog::recordChange($e, 'deleted', $e->getOriginal(), null);
    }
}
