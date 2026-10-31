<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Foto bukti absen hanya bisa dibuka akun panel (admin / manajer) yang aktif. File tidak pernah
 * berada di folder public, jadi tidak bisa ditebak alamatnya dari luar.
 */
class AttendancePhotoController extends Controller
{
    public function __invoke(Attendance $attendance): StreamedResponse
    {
        $user = Auth::guard('web')->user();
        abort_unless($user !== null && $user->canViewPanel() && $user->is_active, 403);

        $disk = Storage::disk(config('absensi.photo_disk'));
        abort_unless($attendance->photo_path && $disk->exists($attendance->photo_path), 404);

        return $disk->response($attendance->photo_path, null, ['Content-Type' => 'image/jpeg']);
    }
}
