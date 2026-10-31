<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\Payroll\PayrollCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Slip gaji siap cetak / simpan PDF dari browser untuk rentang tanggal (?from=&to=, default bulan ini).
 * Admin / manajer melihat slip semua karyawan; karyawan hanya slipnya sendiri.
 */
class PayslipPrintController extends Controller
{
    public function __invoke(Request $request, Employee $employee, PayrollCalculator $calculator): View
    {
        $admin = Auth::guard('web')->user();
        $isAdmin = $admin !== null && $admin->canViewPanel() && $admin->is_active;
        $isOwner = Auth::guard('employee')->id() === $employee->id;
        abort_unless($isAdmin || $isOwner, 403);

        [$from, $to] = PayrollCalculator::resolveRange($request->query('from'), $request->query('to'));
        $employee->load(['outlet', 'teamOutlet']);

        return view('payslips.show', [
            'summary' => $calculator->summarizeFor($employee, $from, $to),
            'from' => $from,
            'to' => $to,
            'company' => config('payroll.company'),
        ]);
    }
}
