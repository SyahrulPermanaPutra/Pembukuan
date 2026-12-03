<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use App\Services\Auth\EmployeePinVerifier;
use App\Support\PortalDomains;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Login karyawan dengan kode + PIN (guard "employee").
 */
class EmployeeLoginController extends Controller
{
    public function show(): View
    {
        return view('karyawan.login');
    }

    public function login(Request $request, EmployeePinVerifier $verifier): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:16'],
            'pin' => ['required', 'string', 'max:12'],
        ]);

        ['employee' => $employee, 'error' => $error] = $verifier->verify($data['code'], $data['pin'], $request->ip());

        if (! $employee) {
            return back()->withErrors(['code' => $error])->onlyInput('code');
        }

        // PIN benar tetapi akun milik lini bisnis lain → arahkan ke portal lininya (aman: penebak tidak sampai sini).
        if (! PortalDomains::allowsEmployee($employee, $request)) {
            LoginLog::record('login_wrong_portal', $employee->id, $employee->code, 'employee');
            $domain = $employee->businessLine?->portal_domain
                ?? ($employee->businessLine?->isDefault() ? PortalDomains::domain(PortalDomains::KARYAWAN) : null);

            return back()->withErrors(['code' => "Akun {$employee->code} bukan untuk portal ini."
                .($domain ? " Silakan login di {$domain}." : ' Hubungi admin.')])->onlyInput('code');
        }

        Auth::guard('employee')->login($employee);
        $request->session()->regenerate();
        LoginLog::record('login_success', $employee->id, $employee->code, 'employee');

        return redirect()->intended(route('karyawan.home'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $employee = Auth::guard('employee')->user();
        LoginLog::record('logout', $employee?->id, $employee?->code, 'employee');

        Auth::guard('employee')->logout();
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();

        return redirect()->route('karyawan.login');
    }
}
