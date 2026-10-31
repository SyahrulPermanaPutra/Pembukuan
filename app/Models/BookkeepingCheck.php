<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu bagian rekap (lihat BookkeepingEntry::CHECK_SECTIONS) yang sudah dicentang cocok oleh manajer.
 * Centang bagian yang angkanya kemudian diedit owner dihapus (lihat EditBookkeepingEntry).
 */
class BookkeepingCheck extends Model
{
    public $timestamps = false;

    protected $fillable = ['bookkeeping_entry_id', 'section', 'checked_by', 'checked_at'];

    protected function casts(): array
    {
        return [
            'checked_at' => 'datetime',
        ];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(BookkeepingEntry::class, 'bookkeeping_entry_id');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }
}
