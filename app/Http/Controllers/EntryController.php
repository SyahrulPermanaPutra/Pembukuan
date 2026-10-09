<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEntryRequest;
use App\Models\BookkeepingEntry;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Sisi karyawan: HANYA bisa mengisi. Tidak ada method untuk membaca,
 * mengubah, atau menghapus entri. Outlet & tanggal tidak diambil dari
 * input pengguna, tetapi dari akun yang login dan jam server.
 */
class EntryController extends Controller
{
    public function create()
    {
        $outlet = auth()->user()->outlet;

        return view('input', [
            'outlet'    => $outlet,
            'employees' => $outlet->employees()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'today'     => now()->translatedFormat('l, d F Y'),
            'shift'     => now()->hour < 16 ? 1 : 2,
        ]);
    }

    public function store(StoreEntryRequest $request)
    {
        $user  = $request->user();
        $data  = $request->validated();
        $today = now()->toDateString();

        $taken = BookkeepingEntry::where('outlet_id', $user->outlet_id)
            ->whereDate('entry_date', $today)
            ->where('shift', $data['shift'])
            ->exists();

        if ($taken) {
            return back()->withInput()->withErrors([
                'shift' => 'Shift ini sudah diisi. Hubungi admin bila perlu koreksi.',
            ]);
        }

        try {
            BookkeepingEntry::create($data + [
                'outlet_id'  => $user->outlet_id,
                'entry_date' => $today,
                'created_by' => $user->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors(['shift' => 'Shift ini sudah diisi. Hubungi admin bila perlu koreksi.']);
        }

        // Redirect ke form kosong: nilai yang baru disimpan tidak ditampilkan lagi.
        return redirect()->route('input')->with('saved', true);
    }
}
