<?php

namespace App\Http\Controllers\Karyawan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Karyawan\StoreKrsEntryRequest;
use App\Models\KrsEntry;
use App\Support\IndonesianCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Jadwal kuliah (KRS) karyawan, dipertimbangkan saat generate jadwal.
 */
class KrsController extends Controller
{
    public function index(Request $request): View
    {
        return view('karyawan.krs', [
            'entries' => $request->user('employee')->krsEntries,
            'days' => IndonesianCalendar::DAYS,
        ]);
    }

    public function store(StoreKrsEntryRequest $request): RedirectResponse
    {
        $request->user('employee')->krsEntries()->create($request->validated());

        return redirect()->route('karyawan.krs.index')->with('status', 'Jadwal kuliah ditambahkan.');
    }

    public function destroy(Request $request, KrsEntry $krsEntry): RedirectResponse
    {
        abort_unless($krsEntry->employee_id === $request->user('employee')->id, 404);

        $krsEntry->delete();

        return redirect()->route('karyawan.krs.index')->with('status', 'Jadwal kuliah dihapus.');
    }
}
