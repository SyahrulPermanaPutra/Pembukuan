<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoginLog extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    /**
     * @param  string  $guard  'web' (users) atau 'employee' (karyawan)
     */
    public static function record(string $event, ?int $userId, ?string $username, string $guard = 'web'): void
    {
        static::create([
            'guard' => $guard,
            'event' => $event,
            'user_id' => $userId,
            'username' => $username,
            'ip' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
        ]);
    }
}
