<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RevokeSessions extends Command
{
    protected $signature = 'session:revoke {username} {--deactivate : Nonaktifkan akun juga}';

    protected $description = 'Putuskan semua sesi login sebuah akun (mis. HP/laptop admin hilang)';

    public function handle(): int
    {
        $user = User::where('username', $this->argument('username'))->first();

        if (! $user) {
            $this->error('Akun tidak ditemukan.');

            return self::FAILURE;
        }

        $n = DB::table('sessions')->where('user_id', $user->id)->delete();

        if ($this->option('deactivate')) {
            $user->update(['is_active' => false]);
        }

        $this->info("{$n} sesi diputus untuk {$user->username}.");

        return self::SUCCESS;
    }
}
