<?php

namespace App\Observers;

use App\Models\BookkeepingEntry;
use App\Models\EntryAudit;

class BookkeepingEntryObserver
{
    public function created(BookkeepingEntry $e): void
    {
        $this->log('created', $e, null, $e->getAttributes());
    }

    public function updated(BookkeepingEntry $e): void
    {
        $changes = collect($e->getChanges())->except('updated_at')->all();
        if (! $changes) {
            return;
        }
        $old = array_intersect_key($e->getOriginal(), $changes);
        $this->log('updated', $e, $old, $changes);
    }

    public function deleted(BookkeepingEntry $e): void
    {
        $this->log('deleted', $e, $e->getOriginal(), null);
    }

    private function log(string $action, BookkeepingEntry $e, ?array $old, ?array $new): void
    {
        EntryAudit::create([
            'entry_id'   => $e->id,
            'user_id'    => auth()->id(),
            'action'     => $action,
            'old_values' => $old,
            'new_values' => $new,
            'ip'         => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
        ]);
    }
}
