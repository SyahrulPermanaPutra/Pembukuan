<?php

namespace App\Services\Jadwal;

use App\Models\KrsEntry;

/**
 * Mencari jadwal kuliah (KRS) yang bentrok dengan jam shift.
 */
class KrsConflictChecker
{
    /**
     * @param  array<int, list<array{day: int, start: int, end: int, course: ?string, label: string}>>  $entriesByEmployee
     */
    public function __construct(private array $entriesByEmployee) {}

    /**
     * @param  list<int>|null  $employeeIds  null = semua karyawan
     */
    public static function load(?array $employeeIds = null): self
    {
        $map = [];
        KrsEntry::query()
            ->when($employeeIds !== null, fn ($q) => $q->whereIn('employee_id', $employeeIds))
            ->get()
            ->each(function (KrsEntry $k) use (&$map) {
                $map[$k->employee_id][] = [
                    'day' => $k->day_of_week,
                    'start' => self::minutes($k->start_time),
                    'end' => self::minutes($k->end_time),
                    'course' => $k->course,
                    'label' => ($k->course ?: 'kuliah').' ('.$k->startsAt().'-'.$k->endsAt().')',
                ];
            });

        return new self($map);
    }

    /**
     * Entri KRS yang bentrok, atau null bila aman.
     *
     * @return array{day: int, start: int, end: int, course: ?string, label: string}|null
     */
    public function conflict(int $employeeId, int $isoDayOfWeek, string $shiftStart, string $shiftEnd): ?array
    {
        $start = self::minutes($shiftStart);
        $end = self::minutes($shiftEnd);

        foreach ($this->entriesByEmployee[$employeeId] ?? [] as $entry) {
            if ($entry['day'] === $isoDayOfWeek && $start < $entry['end'] && $entry['start'] < $end) {
                return $entry;
            }
        }

        return null;
    }

    public static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time) + [0, 0]);

        return $h * 60 + $m;
    }
}
