<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Satu jejak audit untuk semua modul: aksi admin/karyawan dan perubahan data
 * (pembukuan, gaji). Pelaku dikenali dari guard web maupun employee.
 */
class AuditLog extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    /**
     * Catat aksi oleh akun yang sedang login (admin/outlet atau karyawan).
     */
    public static function record(string $action, ?string $target = null, ?string $detail = null): self
    {
        return static::create(self::actor() + [
            'action' => $action,
            'target' => $target,
            'detail' => $detail,
            'ip' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
        ]);
    }

    /**
     * Catat perubahan data sebuah model (sebelum → sesudah).
     *
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public static function recordChange(Model $subject, string $action, ?array $old, ?array $new): self
    {
        $type = str($subject::class)->classBasename()->snake()->value();

        return static::create(self::actor() + [
            'action' => "{$type}_{$action}",
            'target' => "{$type}:{$subject->getKey()}",
            'subject_type' => $type,
            'subject_id' => $subject->getKey(),
            'old_values' => $old,
            'new_values' => $new,
            'ip' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
        ]);
    }

    /**
     * @return array{actor_type: string, actor_id: ?int, actor_label: ?string}
     */
    private static function actor(): array
    {
        $user = Auth::guard('web')->user();
        $employee = Auth::guard('employee')->user();

        [$type, $id, $label] = match (true) {
            $user !== null => ['user', $user->id, $user->username],
            $employee !== null => ['employee', $employee->id, $employee->code],
            default => ['system', null, null],
        };

        return ['actor_type' => $type, 'actor_id' => $id, 'actor_label' => $label];
    }
}
