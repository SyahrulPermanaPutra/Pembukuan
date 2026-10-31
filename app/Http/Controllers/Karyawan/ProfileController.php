<?php

namespace App\Http\Controllers\Karyawan;

use App\Enums\PinRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Karyawan\UpdateProfileRequest;
use App\Models\AuditLog;
use App\Rules\SecurePin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * Biodata karyawan + pengajuan ganti PIN (aktif setelah disetujui admin).
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $employee = $request->user('employee');

        return view('karyawan.profile', [
            'employee' => $employee,
            'pinRequests' => $employee->pinChangeRequests()->latest()->limit(5)->get(),
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $employee = $request->user('employee');
        $before = $employee->getAttributes();
        $employee->update($request->validated());

        // Nama tampil di slip gaji & ekspor jadwal, jadi perubahan data diri dicatat.
        $changes = collect($employee->getChanges())->except('updated_at')->all();
        if ($changes !== []) {
            AuditLog::recordChange($employee, 'profile_updated', array_intersect_key($before, $changes), $changes);
        }

        return redirect()->route('karyawan.profile')->with('status', 'Data diri berhasil diperbarui.');
    }

    public function requestPinChange(Request $request): RedirectResponse
    {
        $request->validate([
            'new_pin' => ['required', 'string', new SecurePin, 'confirmed'],
        ], [], ['new_pin' => 'PIN baru']);

        $employee = $request->user('employee');

        if ($employee->pin !== null && Hash::check($request->input('new_pin'), $employee->pin)) {
            return back()->withErrors(['new_pin' => 'PIN baru harus berbeda dari PIN sekarang.']);
        }

        if ($employee->pinChangeRequests()->where('status', PinRequestStatus::Pending)->exists()) {
            return back()->with('error', 'Masih ada pengajuan ganti PIN yang menunggu approval admin.');
        }

        $employee->pinChangeRequests()->create([
            'new_pin_hash' => Hash::make($request->input('new_pin')),
            'status' => PinRequestStatus::Pending,
        ]);
        AuditLog::record('pin_change_requested', "employee:{$employee->id}");

        return redirect()->route('karyawan.profile')->with('status', 'Pengajuan ganti PIN terkirim, menunggu approval admin.');
    }
}
