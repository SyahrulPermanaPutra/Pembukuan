<?php

namespace App\Services\Payroll;

use App\Enums\AttendanceReviewStatus;
use App\Enums\AttendanceType;
use App\Enums\OvertimeStatus;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\BonusTier;
use App\Models\BookkeepingEntry;
use App\Models\BookkeepingEntryEmployee;
use App\Models\Employee;
use App\Models\LatePenaltyRule;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\OvertimeRequest;
use App\Models\PayrollAdjustment;
use App\Models\PayrollPayment;
use App\Models\Setting;
use App\Models\ShiftRate;
use App\Models\User;
use App\Services\Kasir\RecapShiftResolver;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menghitung gaji dari rekap pembukuan:
 *  - Upah shift : jumlah shift × upah per shift yang berlaku pada tanggal shift (shift_rates)
 *  - Bonus      : per shift, SATU tingkat tertinggi yang tercapai oleh omset bersih shift (tidak dijumlah
 *                 dengan tingkat di bawahnya). Omset bersih = total transaksi − minus selisih rekap
 *                 (selisih lebih tidak menambah). Tingkat outlet mengalahkan tingkat umum.
 *  - Upah shift  : = gaji + uang makan/transport (Setting::MEAL_ALLOWANCE_PER_SHIFT, bawaan 15rb). Karyawan dengan
 *                 uang makan khusus (employees.meal_allowance_per_shift, mis. 20rb) mendapat upah + selisihnya.
 *  - Gaji bulanan: employees.monthly_salary; bila jumlah shift >= hari rentang − monthly_days_off → gaji bulanan
 *                 + shift kelebihan × upah shift, selain itu upah per shift biasa.
 *  - Tunjangan PIC : nominal tetap outlet (outlets.pic_allowance) untuk PIC outlet itu (outlets.pic_employee_id),
 *                 + tunjangan tetap karyawan (employees.fixed_allowance), sekali per periode gaji yang TANGGAL
 *                 TUTUP BUKU-nya ada di rentang (tidak tergantung jumlah masuk). Snapshot saat ditandai dibayar.
 *  - Potongan telat: per absen masuk yang telat (tidak dibatalkan / ditolak), SATU tingkat tertinggi
 *                 late_penalty_rules yang tercapai oleh menit telat (nominal tetap, atau × menit bila per_minute).
 *                 Selalu mengurangi gaji dan tampil di slip karyawan (snapshot lama "hanya informasi" tetap seperti saat dibayar).
 *  - Penyesuaian : bonus / potongan manual (payroll_adjustments) bertanggal di rentang. Jenis "late" (telat manual)
 *                 dihitung sebagai potongan telat. Absen aplikasi hanya dihitung telat mulai
 *                 Setting::LATE_FROM_ATTENDANCE_SINCE bila diisi.
 *  - Lembur      : lembur dadakan yang disetujui owner (overtime_requests), menit disetujui × upah lembur per jam
 *                 (Setting::OVERTIME_RATE_PER_HOUR) ÷ 60. Lembur yang masih menunggu menahan "Tandai dibayar".
 * Rekap yang ditandai "perlu ditinjau" tidak dihitung sampai admin meninjaunya.
 * Rentang yang sudah ditandai dibayar memakai snapshot payroll_payments, dan rekapnya terkunci.
 * $lineId (lini bisnis): rekap, pembayaran, dan kunci gaji berjalan per lini (karyawan / outlet lini itu);
 * null = semua lini.
 */
class PayrollCalculator
{
    /** Batas rentang agar perhitungan tetap ringan. */
    public const MAX_RANGE_DAYS = 93;

    /**
     * Rentang tanggal yang valid: default periode gaji berjalan, tanggal terbalik ditukar, maksimal MAX_RANGE_DAYS hari.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function resolveRange(?string $from, ?string $to): array
    {
        $parse = function (?string $value): ?CarbonImmutable {
            try {
                return $value ? CarbonImmutable::createFromFormat('!Y-m-d', $value) ?: null : null;
            } catch (\Throwable) {
                return null;
            }
        };

        $start = $parse($from);
        $end = $parse($to);
        if ($start === null) {
            [$start, $periodEnd] = PayrollPeriod::containing($end ?? today());
            $end ??= $periodEnd;
        }
        $end ??= PayrollPeriod::containing($start)[1];
        if ($end->lessThan($start)) {
            [$start, $end] = [$end, $start];
        }
        if ($start->diffInDays($end) >= self::MAX_RANGE_DAYS) {
            $end = $start->addDays(self::MAX_RANGE_DAYS - 1);
        }

        return [$start, $end];
    }

    /**
     * Rekap semua karyawan pada rentang tanggal, urut kode karyawan.
     * Bila rentang ini sudah dibayar, yang ditampilkan snapshot pembayarannya.
     *
     * @return Collection<int, SalarySummary>
     */
    public function summarize(CarbonInterface $from, CarbonInterface $to, ?int $lineId = null): Collection
    {
        $payments = $this->paymentsFor($from, $to, $lineId)->get();
        if ($payments->isNotEmpty()) {
            return $payments->sortBy(fn (PayrollPayment $p) => $p->employee->code)
                ->map(fn (PayrollPayment $p) => $this->fromPayment($p))->values();
        }

        $parts = $this->components($from, $to);
        $ids = $parts['shifts']->keys()->merge($parts['late']->keys())->merge($parts['adjustments']->keys())
            ->merge(array_keys($parts['pic']))->merge($parts['overtime']->keys())->unique();

        return Employee::query()->whereKey($ids)->when($lineId, fn (Builder $q) => $q->forLine($lineId))->orderBy('code')->get()
            ->map(fn (Employee $employee) => $this->build($employee, $parts))
            // Telat tanpa tingkat potongan yang cocok tidak menghasilkan baris gaji.
            ->reject(fn (SalarySummary $s) => $s->isEmpty())
            ->values();
    }

    /**
     * Data mentah semua komponen gaji pada rentang, dikelompokkan per employee_id.
     *
     * @return array{shifts: Collection, late: Collection, adjustments: Collection, pic: array<int, list<array{outlet: string, periods: int, amount: int}>>, tiers: Collection, rates: Collection, rules: Collection, lateDeducts: bool}
     */
    private function components(CarbonInterface $from, CarbonInterface $to, ?int $employeeId = null): array
    {
        $only = fn (Builder $q) => $employeeId ? $q->where('employee_id', $employeeId) : $q;
        $range = [$from->toDateString(), $to->toDateString()];

        return [
            'shifts' => $only($this->shiftsBetween($from, $to))->get()->groupBy('employee_id'),
            'late' => $only(Attendance::query()->with(['outlet:id,name', 'outletShift:id,label'])
                ->where('type', AttendanceType::CheckIn)->whereNotNull('late_minutes')->notCancelled()
                ->where(fn (Builder $q) => $q->whereNull('review_status')->orWhere('review_status', '!=', AttendanceReviewStatus::Rejected))
                ->whereBetween('work_date', $range)
                ->when(Setting::lateFromAttendanceSince(), fn (Builder $q, string $since) => $q->where('work_date', '>=', $since))
                ->orderBy('work_date'))->get()->groupBy('employee_id'),
            'adjustments' => $only(PayrollAdjustment::query()->whereBetween('date', $range)->orderBy('date')->orderBy('id'))
                ->get()->groupBy('employee_id'),
            'pic' => $this->picLines($from, $to, $employeeId),
            'overtime' => $only(OvertimeRequest::query()->with(['outlet:id,name', 'outletShift:id,label'])
                ->where('status', OvertimeStatus::Approved)->whereBetween('work_date', $range)->orderBy('work_date'))
                ->get()->groupBy('employee_id'),
            'overtimeRate' => Setting::overtimeRatePerHour(),
            'tiers' => $this->activeTiers(),
            'rates' => ShiftRate::timeline(),
            'rules' => LatePenaltyRule::active()->orderByDesc('min_minutes')->get(),
            'lateDeducts' => true,
            'meal' => Setting::mealAllowancePerShift(),
            'from' => CarbonImmutable::parse($from->toDateString()),
            'to' => CarbonImmutable::parse($to->toDateString()),
        ];
    }

    /**
     * Jumlah periode gaji yang tanggal tutup bukunya jatuh di rentang ini.
     */
    private function periodEndsIn(CarbonInterface $from, CarbonInterface $to): int
    {
        $count = 0;
        [, $end] = PayrollPeriod::containing($from);
        while ($end->toDateString() <= $to->toDateString()) {
            $count++;
            [, $end] = PayrollPeriod::containing($end->addDay());
        }

        return $count;
    }

    /**
     * Tunjangan tetap per periode: PIC outlet (outlets.pic_employee_id) dan tunjangan tetap karyawan
     * (employees.fixed_allowance, mis. PIC semua outlet).
     *
     * @return array<int, list<array{label: string, outlet: string, periods: int, amount: int}>>
     */
    private function picLines(CarbonInterface $from, CarbonInterface $to, ?int $employeeId): array
    {
        $periods = $this->periodEndsIn($from, $to);
        if ($periods === 0) {
            return [];
        }

        $lines = [];
        $outlets = Outlet::active()->where('pic_allowance', '>', 0)->whereNotNull('pic_employee_id')
            ->whereHas('picEmployee', fn (Builder $q) => $q->where('is_active', true))
            ->when($employeeId, fn (Builder $q) => $q->where('pic_employee_id', $employeeId))
            ->orderBy('sort_order')->orderBy('name')->get();
        foreach ($outlets as $outlet) {
            $lines[$outlet->pic_employee_id][] = ['label' => 'Tunjangan PIC '.$outlet->name, 'outlet' => $outlet->name,
                'periods' => $periods, 'amount' => $outlet->pic_allowance * $periods];
        }

        $fixed = Employee::active()->where('fixed_allowance', '>', 0)
            ->when($employeeId, fn (Builder $q) => $q->whereKey($employeeId))->get();
        foreach ($fixed as $employee) {
            $label = $employee->fixed_allowance_label ?: 'Tunjangan tetap';
            $lines[$employee->id][] = ['label' => $label, 'outlet' => $label, 'periods' => $periods,
                'amount' => $employee->fixed_allowance * $periods];
        }

        return $lines;
    }

    public function summarizeFor(Employee $employee, CarbonInterface $from, CarbonInterface $to): SalarySummary
    {
        $payment = $this->paymentsFor($from, $to)->where('employee_id', $employee->id)->first();
        if ($payment) {
            return $this->fromPayment($payment->setRelation('employee', $employee));
        }

        return $this->build($employee, $this->components($from, $to, $employee->id));
    }

    /**
     * Rekap bertanda "perlu ditinjau" di rentang ini (tidak ikut dihitung gaji).
     */
    public function flaggedCount(CarbonInterface $from, CarbonInterface $to, ?int $lineId = null): int
    {
        return $this->entriesOfLine($lineId)->where('is_flagged', true)
            ->whereBetween('entry_date', [$from->toDateString(), $to->toDateString()])->count();
    }

    /**
     * Rekap di rentang ini yang belum selesai ditinjau manajer (gaji belum bisa ditandai dibayar).
     */
    public function uncheckedCount(CarbonInterface $from, CarbonInterface $to, ?int $lineId = null): int
    {
        return $this->entriesOfLine($lineId)->notReviewed()
            ->whereBetween('entry_date', [$from->toDateString(), $to->toDateString()])->count();
    }

    /**
     * Pembayaran untuk rentang yang sama persis (null bila belum dibayar).
     */
    public function payment(CarbonInterface $from, CarbonInterface $to, ?int $lineId = null): ?PayrollPayment
    {
        return $this->paymentsFor($from, $to, $lineId)->with('payer')->first();
    }

    /**
     * @return Builder<BookkeepingEntry> rekap outlet lini ini (null = semua)
     */
    private function entriesOfLine(?int $lineId): Builder
    {
        return BookkeepingEntry::query()->when($lineId, fn (Builder $q) => $q->whereIn('outlet_id', Outlet::query()->select('id')->forLine($lineId)));
    }

    /**
     * Simpan snapshot gaji semua karyawan pada rentang ini; rekap di rentang ini lalu terkunci.
     *
     * @return int jumlah karyawan yang dibayar
     */
    /**
     * Shift (wajib rekap, outlet aktif) pada tanggal terakhir rentang yang belum direkap tetapi jendela
     * susulannya masih terbuka. Tanggal sebelumnya tidak perlu dicek: batas susulannya selalu lebih awal.
     *
     * @return array{label: string, until: CarbonImmutable}|null
     */
    private function recapStillOpen(CarbonInterface $lastDate, ?int $lineId): ?array
    {
        $recapped = $this->entriesOfLine($lineId)->where('entry_date', $lastDate->toDateString())->pluck('outlet_shift_id')->all();
        $shifts = OutletShift::query()->with('outlet:id,name')
            ->where('requires_recap', true)
            ->whereHas('outlet', fn (Builder $q) => $q->active()->when($lineId, fn (Builder $q) => $q->forLine($lineId)))
            ->whereNotIn('id', $recapped)
            ->get();
        $resolver = app(RecapShiftResolver::class);

        foreach ($shifts as $shift) {
            $until = $resolver->lateClosesAt($shift, $lastDate);
            if (now()->lt($until)) {
                return ['label' => "{$shift->outlet->name} {$shift->label}", 'until' => $until];
            }
        }

        return null;
    }

    public function markPaid(CarbonInterface $from, CarbonInterface $to, User $admin, ?int $lineId = null): int
    {
        if ($to->toDateString() >= today()->toDateString()) {
            throw ValidationException::withMessages(['period' => 'Gaji hanya bisa ditandai dibayar setelah rentang tanggalnya selesai.']);
        }
        if ($pending = $this->recapStillOpen($to, $lineId)) {
            throw ValidationException::withMessages(['period' => "Rekap susulan {$pending['label']} tanggal {$to->translatedFormat('d M Y')} masih bisa masuk sampai {$pending['until']->translatedFormat('d M H:i')}. Tandai dibayar setelah itu."]);
        }
        if (PayrollPayment::query()->overlapping($from, $to)->forLine($lineId)->exists()) {
            throw ValidationException::withMessages(['period' => 'Sebagian tanggal di rentang ini sudah termasuk pembayaran sebelumnya.']);
        }
        if (($flagged = $this->flaggedCount($from, $to, $lineId)) > 0) {
            throw ValidationException::withMessages(['period' => "Masih ada {$flagged} rekap yang perlu ditinjau di rentang ini."]);
        }
        if (($unchecked = $this->uncheckedCount($from, $to, $lineId)) > 0) {
            throw ValidationException::withMessages(['period' => "Masih ada {$unchecked} rekap yang belum selesai ditinjau manajer di rentang ini."]);
        }
        $pendingOvertime = OvertimeRequest::query()->pending()->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
            ->when($lineId, fn (Builder $q) => $q->whereHas('outlet', fn (Builder $o) => $o->where('business_line_id', $lineId)))->count();
        if ($pendingOvertime > 0) {
            throw ValidationException::withMessages(['period' => "Masih ada {$pendingOvertime} lembur yang menunggu persetujuan owner di rentang ini (menu Approval Lembur)."]);
        }

        return DB::transaction(function () use ($from, $to, $admin, $lineId) {
            $summaries = $this->summarize($from, $to, $lineId);
            if ($summaries->isEmpty()) {
                throw ValidationException::withMessages(['period' => 'Tidak ada gaji untuk dibayar di rentang ini.']);
            }

            foreach ($summaries as $s) {
                PayrollPayment::create([
                    'employee_id' => $s->employee->id,
                    'period_start' => $from->toDateString(),
                    'period_end' => $to->toDateString(),
                    'shift_count' => $s->shiftCount,
                    'shift_pay' => $s->shiftPay(),
                    'bonus_total' => $s->bonusTotal(),
                    'pic_allowance' => $s->picTotal(),
                    'late_deduction' => $s->lateDeduction(),
                    'adjustment_total' => $s->adjustmentTotal(),
                    'total' => $s->total(),
                    'details' => [
                        'rates' => $s->rateCounts, 'bonus' => $s->bonusLines,
                        'pic' => $s->picLines, 'late' => $s->lateLines, 'adjustments' => $s->adjustmentLines,
                        'late_deducts' => $s->lateDeducts, 'meal' => $s->mealPerShift, 'monthly' => $s->monthly,
                        'overtime' => $s->overtimeLines,
                    ],
                    'paid_at' => now(),
                    'paid_by' => $admin->id,
                ]);
            }
            AuditLog::record('payroll_paid', "{$from->toDateString()}..{$to->toDateString()}".($lineId ? " line:{$lineId}" : ''),
                $summaries->count().' karyawan, total Rp'.number_format($summaries->sum(fn (SalarySummary $s) => $s->total()), 0, ',', '.'));

            return $summaries->count();
        });
    }

    /**
     * @return Builder<PayrollPayment>
     */
    private function paymentsFor(CarbonInterface $from, CarbonInterface $to, ?int $lineId = null): Builder
    {
        return PayrollPayment::query()->with('employee')->forLine($lineId)
            ->where('period_start', $from->toDateString())->where('period_end', $to->toDateString());
    }

    private function fromPayment(PayrollPayment $payment): SalarySummary
    {
        $rates = [];
        foreach ($payment->details['rates'] ?? [] as $rate => $count) {
            $rates[(int) $rate] = (int) $count;
        }

        $d = $payment->details;

        return new SalarySummary($payment->employee, $payment->shift_count, $rates, $d['bonus'] ?? [], $payment->paid_at,
            $d['pic'] ?? [], $d['late'] ?? [], $d['adjustments'] ?? [], $d['late_deducts'] ?? true, $d['meal'] ?? 0, $d['monthly'] ?? null, $d['overtime'] ?? []);
    }

    /**
     * Shift dari rekap yang tidak ditandai "perlu ditinjau".
     *
     * @return Builder<BookkeepingEntryEmployee>
     */
    private function shiftsBetween(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return BookkeepingEntryEmployee::query()
            ->with(['entry:id,outlet_id,entry_date,transaksi,selisih', 'entry.outlet:id,name', 'outletShift:id,label'])
            ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
            ->whereHas('entry', fn ($q) => $q->where('is_flagged', false))
            ->orderBy('work_date');
    }

    /**
     * @return Collection<int, BonusTier> terurut min_sales menurun
     */
    private function activeTiers(): Collection
    {
        return BonusTier::active()->orderByDesc('min_sales')->get();
    }

    /**
     * @param  array{shifts: Collection, late: Collection, adjustments: Collection, pic: array, tiers: Collection, rates: Collection, rules: Collection, lateDeducts: bool, meal: int, from: CarbonImmutable, to: CarbonImmutable}  $parts
     */
    private function build(Employee $employee, array $parts): SalarySummary
    {
        $shifts = $parts['shifts']->get($employee->id, collect());
        // Upah shift = gaji + uang makan/transport; karyawan dengan uang makan khusus (mis. 20rb) mendapat selisihnya.
        $meal = $employee->meal_allowance_per_shift ?? $parts['meal'];
        $rateFor = fn (CarbonInterface $date) => ShiftRate::amountOn($date, $parts['rates']) - $parts['meal'] + $meal;
        $rateCounts = [];
        foreach ($shifts as $row) {
            $rate = $rateFor($row->work_date);
            $rateCounts[$rate] = ($rateCounts[$rate] ?? 0) + 1;
        }

        // Gaji bulanan berlaku bila masuk >= hari rentang − jatah libur; kelebihan shift dibayar per shift.
        $monthly = null;
        if ($employee->monthly_salary > 0) {
            $days = (int) $parts['from']->diffInDays($parts['to']) + 1;
            $min = max(0, $days - $employee->monthly_days_off);
            if ($shifts->count() >= $min) {
                $monthly = ['salary' => $employee->monthly_salary, 'days' => $days, 'days_off' => $employee->monthly_days_off,
                    'min_shifts' => $min, 'extra_shifts' => $shifts->count() - $min, 'extra_rate' => $rateFor($parts['to'])];
            }
        }

        $lateLines = [];
        foreach ($parts['late']->get($employee->id, collect()) as $attendance) {
            // rules terurut min_minutes menurun -> first() = satu tingkat tertinggi yang tercapai.
            $rule = $parts['rules']->first(fn (LatePenaltyRule $r) => $attendance->late_minutes >= $r->min_minutes);
            if ($rule && $rule->amount > 0) {
                $lateLines[] = [
                    'date' => $attendance->work_date->toDateString(),
                    'outlet' => $attendance->outlet->name,
                    'shift' => $attendance->outletShift->label,
                    'minutes' => $attendance->late_minutes,
                    'amount' => $rule->penaltyFor($attendance->late_minutes),
                    'corrected' => $attendance->isCorrected(), // terlihat di slip: absen ini pernah dikoreksi admin
                ];
            }
        }

        // Telat manual (rekap kertas / hasil cek CCTV) ikut aturan telat: masuk lateLines, bukan penyesuaian biasa.
        [$manualLate, $adjustments] = $parts['adjustments']->get($employee->id, collect())
            ->partition(fn (PayrollAdjustment $a) => $a->type === PayrollAdjustment::LATE);
        foreach ($manualLate as $a) {
            $lateLines[] = ['date' => $a->date->toDateString(), 'outlet' => $a->note, 'shift' => 'manual', 'minutes' => null, 'amount' => $a->amount];
        }

        $adjustmentLines = $adjustments
            ->map(fn (PayrollAdjustment $a) => [
                'date' => $a->date->toDateString(),
                'type' => $a->type,
                'note' => $a->note,
                'amount' => $a->signedAmount(),
            ])->values()->all();

        $overtimeLines = $parts['overtime']->get($employee->id, collect())
            ->map(fn (OvertimeRequest $o) => [
                'date' => $o->work_date->toDateString(),
                'outlet' => $o->outlet->name,
                'shift' => $o->outletShift->label,
                'minutes' => $o->approved_minutes,
                'amount' => (int) round($o->approved_minutes * $parts['overtimeRate'] / 60),
            ])->values()->all();

        return new SalarySummary($employee, $shifts->count(), $rateCounts, $this->bonusLines($shifts, $parts['tiers']),
            null, $parts['pic'][$employee->id] ?? [], $lateLines, $adjustmentLines, $parts['lateDeducts'], $meal, $monthly, $overtimeLines);
    }

    /**
     * Omset yang dipakai untuk bonus: total transaksi dikurangi minus selisih rekap.
     * Mis. transaksi 2.150.000 minus 50.000 → 2.100.000; selisih lebih tidak menambah omset.
     */
    public static function bonusSales(int $transaksi, int $selisih): int
    {
        return $transaksi + min(0, $selisih);
    }

    /**
     * @param  Collection<int, BookkeepingEntryEmployee>  $shifts
     * @param  Collection<int, BonusTier>  $tiers  terurut min_sales menurun
     * @return list<array{date: string, outlet: string, shift: string, sales: int, minus: int, amount: int}>
     */
    private function bonusLines(Collection $shifts, Collection $tiers): array
    {
        $lines = [];
        foreach ($shifts as $row) {
            $entry = $row->entry;
            $minus = max(0, -(int) $entry->selisih);
            $sales = self::bonusSales((int) $entry->transaksi, (int) $entry->selisih);
            $outletTiers = $tiers->where('outlet_id', $entry->outlet_id);
            // $tiers terurut min_sales menurun → first() = satu tingkat tertinggi yang tercapai.
            $tier = ($outletTiers->isNotEmpty() ? $outletTiers : $tiers->whereNull('outlet_id'))
                ->first(fn (BonusTier $t) => $sales >= $t->min_sales);
            if ($tier && $tier->amount > 0) {
                $lines[] = [
                    'date' => $row->work_date->toDateString(),
                    'outlet' => $entry->outlet->name,
                    'shift' => $row->outletShift->label,
                    'sales' => $sales,
                    'minus' => $minus,
                    'amount' => $tier->amount,
                ];
            }
        }

        return $lines;
    }
}
