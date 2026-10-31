<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Komentar owner / manajer pada satu rekap pembukuan. Tidak bisa diubah atau dihapus (jejak krosscek).
 */
class BookkeepingComment extends Model
{
    protected $fillable = ['bookkeeping_entry_id', 'user_id', 'body'];

    public function entry(): BelongsTo
    {
        return $this->belongsTo(BookkeepingEntry::class, 'bookkeeping_entry_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
