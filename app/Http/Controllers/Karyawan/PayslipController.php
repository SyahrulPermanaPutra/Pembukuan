<?php

namespace App\Http\Controllers\Karyawan;

use App\Http\Controllers\Controller;
use App\Services\Payroll\PayrollCalculator;
use App\Support\IndonesianCalendar;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Rekap gaji bulanan karyawan (dihitung langsung dari rekap pembukuan).
 */
class PayslipController extends Controller
{
    public function index(Request $request, PayrollCalculator $calculator): View
    {
        $year = min(max((int) $request->query('year', now()->year), 2020), 2100);
        $month = min(max((int) $request->query('month', now()->month), 1), 12);
        $from = IndonesianCalendar::monthStart($year, $month);
        $to = $from->endOfMonth();

        return view('karyawan.payslips', [
            'summary' => $calculator->summarizeFor($request->user('employee'), $from, $to),
            'from' => $from,
            'to' => $to,
            'year' => $year,
            'month' => $month,
            'payments' => $request->user('employee')->payrollPayments()->orderByDesc('period_end')->limit(12)->get(),
        ]);
    }
}
