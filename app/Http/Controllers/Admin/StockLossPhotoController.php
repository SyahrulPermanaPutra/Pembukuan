<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StockLoss;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Foto bukti laporan rusak/terbuang: hanya akun panel aktif yang boleh melihat lini outlet tersebut.
 * File disimpan di disk privat (config absensi.photo_disk), tidak di folder public.
 */
class StockLossPhotoController extends Controller
{
    public function __invoke(StockLoss $stockLoss): StreamedResponse
    {
        $user = Auth::guard('web')->user();
        abort_unless($user !== null && $user->canViewPanel() && $user->is_active
            && $user->canViewBusinessLine((int) $stockLoss->outlet->business_line_id), 403);

        $disk = Storage::disk(config('absensi.photo_disk'));
        abort_unless($disk->exists($stockLoss->photo_path), 404);

        return $disk->response($stockLoss->photo_path);
    }
}
