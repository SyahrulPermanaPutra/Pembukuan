<?php

namespace App\Http\Middleware;

use App\Filament\Pages\SelectBusinessLine;
use App\Models\User;
use App\Support\PanelLine;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Panel admin: wajib sudah memilih lini bisnis (lihat PanelLine). Hanya satu lini diizinkan -> dipilih otomatis.
 */
class EnsurePanelLine
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || PanelLine::hasSelection()) {
            return $next($request);
        }

        $options = PanelLine::options($user);
        abort_if($options === [], 403, 'Akun ini belum diberi akses ke lini bisnis mana pun. Hubungi admin.');

        if (count($options) === 1) {
            PanelLine::set(array_key_first($options));
        } elseif ($request->isMethod('GET') && ! $request->routeIs(SelectBusinessLine::getRouteName())) {
            return redirect()->to(SelectBusinessLine::getUrl());
        }

        return $next($request);
    }
}
