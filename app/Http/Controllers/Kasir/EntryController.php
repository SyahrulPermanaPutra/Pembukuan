<?php

namespace App\Http\Controllers\Kasir;

use App\Http\Controllers\Controller;
use App\Http\Requests\Kasir\StoreEntryRequest;
use App\Models\BookkeepingEntry;
use App\Services\Kasir\RecapShiftResolver;
use App\Services\Kasir\RecapSubmission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Sisi tablet outlet: HANYA bisa mengisi. Tidak ada method untuk membaca,
 * mengubah, atau menghapus entri. Outlet, shift, dan tanggal kerja ditentukan
 * server; setiap petugas mengonfirmasi dengan kode + PIN.
 */
class EntryController extends Controller
{
    public function create(Request $request, RecapShiftResolver $resolver, RecapSubmission $recaps): View
    {
        abort_unless(config('kasir.tablet_enabled'), 404);

        $outlet = $request->user()->outlet;
        $open = $resolver->openShifts($outlet);

        $selectedKey = old('shift_key', $request->query('shift'));
        $selected = collect($open)->first(fn (array $o) => $o['shift']->id.'|'.$o['date'] === $selectedKey) ?? ($open[0] ?? null);

        return view('kasir.input', [
            'outlet' => $outlet,
            'openShifts' => $open,
            'selected' => $selected,
            'scheduled' => $selected ? $recaps->scheduledFor($selected['shift']->id, $selected['date']) : collect(),
            'receiptFields' => BookkeepingEntry::RECEIPT_FIELDS,
        ]);
    }

    public function store(StoreEntryRequest $request, RecapSubmission $recaps): RedirectResponse
    {
        abort_unless(config('kasir.tablet_enabled'), 404);

        [$outletShiftId, $date] = $request->shiftKey();

        $recaps->submit(
            $request->user(),
            $request->user()->outlet,
            $outletShiftId,
            $date,
            $request->amounts(),
            $request->validated('staff'),
            $request->ip(),
        );

        // Redirect ke form kosong: nilai yang baru disimpan tidak ditampilkan lagi.
        return redirect()->route('input')->with('saved', true);
    }
}
