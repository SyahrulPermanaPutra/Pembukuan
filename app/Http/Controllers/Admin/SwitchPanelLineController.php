<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\PanelLine;
use Filament\Pages\Dashboard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Ganti lini bisnis aktif panel dari dropdown lini di topbar, lalu buka dashboard lini itu.
 * PanelLine::set menolak (403) lini yang tidak diizinkan untuk akun ini.
 */
class SwitchPanelLineController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        PanelLine::set($request->integer('line'));

        return redirect()->to(Dashboard::getUrl());
    }
}
