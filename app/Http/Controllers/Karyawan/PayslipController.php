<?php

namespace App\Http\Controllers\Karyawan;

use App\Http\Controllers\Controller;
use App\Services\Payroll\PayrollCalculator;
use App\Services\Payroll\PayrollPeriod;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Rekap gaji bulanan karyawan (dihitung langsung dari rekap pembukuan).
 * Gaji suatu bulan mengikuti periode tutup buku, mis. gaji November = 29 Okt – 28 Nov.
 */
class PayslipController extends Controller
{
    public function index(Request $request, PayrollCalculator $calculator): View
    {
        [, $currentEnd] = PayrollPeriod::containing(today());
        $year = min(max((int) $request->query('year', $currentEnd->year), 2020), 2100);
        $month = min(max((int) $request->query('month', $currentEnd->month), 1), 12);
        [$from, $to] = PayrollPeriod::forMonth($year, $month);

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
