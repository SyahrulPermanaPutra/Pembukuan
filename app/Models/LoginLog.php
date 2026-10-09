<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoginLog extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    public static function record(string $event, ?int $userId, ?string $username): void
    {
        static::create([
            'event'      => $event,
            'user_id'    => $userId,
            'username'   => $username,
            'ip'         => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
        ]);
    }
}
