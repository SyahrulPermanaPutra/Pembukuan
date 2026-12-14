<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menu Catatan Generate dihapus: buang centangnya dari akses manajer (users.panel_pages).
 * Tanpa ini form Akun Login manajer yang pernah dicentang halaman itu gagal disimpan.
 */
return new class extends Migration
{
    private const NOTES = 'App\Filament\Resources\ScheduleNotes\ScheduleNoteResource';

    public function up(): void
    {
        foreach (DB::table('users')->whereNotNull('panel_pages')->get(['id', 'panel_pages']) as $user) {
            $old = json_decode($user->panel_pages, true) ?? [];
            $new = array_values(array_diff($old, [self::NOTES]));

            if ($new !== $old) {
                DB::table('users')->where('id', $user->id)->update(['panel_pages' => json_encode($new)]);
            }
        }
    }

    public function down(): void
    {
        // Tidak bisa dikembalikan: halamannya sudah tidak ada.
    }
};
