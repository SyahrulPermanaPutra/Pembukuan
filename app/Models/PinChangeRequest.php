<?php

namespace App\Models;

use App\Enums\PinRequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PinChangeRequest extends Model
{
    protected $fillable = ['employee_id', 'new_pin_hash', 'status', 'decided_at', 'decided_by'];

    protected $hidden = ['new_pin_hash'];

    protected function casts(): array
    {
        return [
            'status' => PinRequestStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
