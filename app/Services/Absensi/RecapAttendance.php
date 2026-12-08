<?php

namespace App\Services\Absensi;

use App\Enums\AttendanceReviewStatus;
use App\Enums\AttendanceType;
use App\Models\Attendance;
use App\Models\BookkeepingEntry;
use App\Models\BookkeepingEntryEmployee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Mencocokkan petugas rekap pembukuan (dikonfirmasi PIN) dengan absen masuk mereka:
 * - ok: absen di shift rekap itu
 * - other: tidak absen di shift itu tetapi absen di shift lain hari itu (kemungkinan salah pilih shift)
 * - missing: tidak absen sama sekali
 * Absen yang dibatalkan karyawan atau ditolak admin tidak dihitung.
 */
class RecapAttendance
{
    public const OK = 'ok';

    public const OTHER = 'other';

    public const MISSING = 'missing';

    /**
     * Status absen tiap petugas rekap ini, keyed by employee_id.
     *
     * @return array<int, array{state: string, label: string}>
     */
    public function statuses(BookkeepingEntry $entry): array
    {
        $participants = $entry->relationLoaded('participants') ? $entry->participants : $entry->participants()->get();
        if ($participants->isEmpty()) {
            return [];
        }
        $date = $entry->entry_date->toDateString();
        $checkIns = self::validCheckIns(Attendance::query())->with('outletShift:id,label')
            ->whereIn('employee_id', $participants->pluck('employee_id'))->where('work_date', $date)->get()->groupBy('employee_id');
        // Shift lain yang juga direkap untuk karyawan itu (dobel shift) bukan tanda salah pilih shift.
        $recapped = BookkeepingEntryEmployee::query()->whereIn('employee_id', $participants->pluck('employee_id'))
            ->where('work_date', $date)->get(['employee_id', 'outlet_shift_id'])->groupBy('employee_id');

        return $participants->mapWithKeys(function (BookkeepingEntryEmployee $p) use ($checkIns, $recapped) {
            $mine = $checkIns->get($p->employee_id, collect());
            if ($mine->contains('outlet_shift_id', $p->outlet_shift_id)) {
                return [$p->employee_id => ['state' => self::OK, 'label' => 'Sudah absen']];
            }
            $other = $mine->first(fn (Attendance $a) => ! $recapped->get($p->employee_id, collect())->contains('outlet_shift_id', $a->outlet_shift_id));

            return [$p->employee_id => $other
                ? ['state' => self::OTHER, 'label' => "Absen di shift {$other->outletShift->label}"]
                : ['state' => self::MISSING, 'label' => 'Belum absen']];
        })->all();
    }

    /**
     * Rekap yang punya petugas tanpa absen masuk di shift rekap itu (belum absen atau salah pilih shift).
     */
    public static function scopeEntriesWithMismatch(Builder $entries): Builder
    {
        return $entries->whereHas('participants', fn (Builder $p) => $p->whereNotExists(
            fn (QueryBuilder $a) => self::validCheckIns($a->from('attendances')->selectRaw('1'))
                ->whereColumn('attendances.employee_id', 'bookkeeping_entry_employees.employee_id')
                ->whereColumn('attendances.work_date', 'bookkeeping_entry_employees.work_date')
                ->whereColumn('attendances.outlet_shift_id', 'bookkeeping_entry_employees.outlet_shift_id'),
        ));
    }

    /**
     * Absen masuk yang shift-nya tidak cocok dengan rekap: karyawan jadi petugas rekap hari itu,
     * tetapi bukan di shift yang ia pilih saat absen.
     */
    public static function scopeCheckInsNotInRecap(Builder $attendances): Builder
    {
        $participant = fn (QueryBuilder $p) => $p->from('bookkeeping_entry_employees')->selectRaw('1')
            ->whereColumn('bookkeeping_entry_employees.employee_id', 'attendances.employee_id')
            ->whereColumn('bookkeeping_entry_employees.work_date', 'attendances.work_date');

        return self::validCheckIns($attendances)
            ->whereExists($participant)
            ->whereNotExists(fn (QueryBuilder $p) => $participant($p)->whereColumn('bookkeeping_entry_employees.outlet_shift_id', 'attendances.outlet_shift_id'));
    }

    private static function validCheckIns(Builder|QueryBuilder $query): Builder|QueryBuilder
    {
        return $query->where('attendances.type', AttendanceType::CheckIn->value)->whereNull('attendances.cancelled_at')
            ->where(fn ($q) => $q->whereNull('attendances.review_status')->orWhere('attendances.review_status', '!=', AttendanceReviewStatus::Rejected->value));
    }
}
