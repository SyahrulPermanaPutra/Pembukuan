<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Satu tabel audit untuk semua modul. Riwayat entry_audits dipindahkan ke audit_logs
 * (subject_type = bookkeeping_entry) lalu tabel lama dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $t) {
            $t->string('subject_type', 50)->nullable()->after('target');
            $t->unsignedBigInteger('subject_id')->nullable()->after('subject_type');
            $t->json('old_values')->nullable()->after('detail');
            $t->json('new_values')->nullable()->after('old_values');
            $t->string('user_agent')->nullable()->after('ip');

            $t->index(['subject_type', 'subject_id']);
        });

        if (Schema::hasTable('entry_audits')) {
            $usernames = DB::table('users')->pluck('username', 'id');
            foreach (DB::table('entry_audits')->orderBy('id')->get() as $a) {
                DB::table('audit_logs')->insert([
                    'actor_type' => $a->user_id ? 'user' : 'system',
                    'actor_id' => $a->user_id,
                    'actor_label' => $a->user_id ? ($usernames[$a->user_id] ?? null) : null,
                    'action' => 'bookkeeping_'.$a->action,
                    'target' => "bookkeeping_entry:{$a->entry_id}",
                    'subject_type' => 'bookkeeping_entry',
                    'subject_id' => $a->entry_id,
                    'old_values' => $a->old_values,
                    'new_values' => $a->new_values,
                    'ip' => $a->ip,
                    'user_agent' => $a->user_agent,
                    'created_at' => $a->created_at,
                ]);
            }
            Schema::drop('entry_audits');
        }
    }

    public function down(): void
    {
        Schema::create('entry_audits', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('entry_id')->nullable()->index();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('action', 20);
            $t->json('old_values')->nullable();
            $t->json('new_values')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        foreach (DB::table('audit_logs')->where('subject_type', 'bookkeeping_entry')->get() as $a) {
            DB::table('entry_audits')->insert([
                'entry_id' => $a->subject_id,
                'user_id' => $a->actor_type === 'user' ? $a->actor_id : null,
                'action' => str_replace('bookkeeping_', '', $a->action),
                'old_values' => $a->old_values,
                'new_values' => $a->new_values,
                'ip' => $a->ip,
                'user_agent' => $a->user_agent,
                'created_at' => $a->created_at,
            ]);
        }
        DB::table('audit_logs')->where('subject_type', 'bookkeeping_entry')->delete();

        Schema::table('audit_logs', function (Blueprint $t) {
            $t->dropIndex(['subject_type', 'subject_id']);
            $t->dropColumn(['subject_type', 'subject_id', 'old_values', 'new_values', 'user_agent']);
        });
    }
};
