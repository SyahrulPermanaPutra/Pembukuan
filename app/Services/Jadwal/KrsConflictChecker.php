<?php

namespace App\Services\Jadwal;

use App\Models\KrsEntry;

/**
 * Mencari jadwal kuliah (KRS) yang bentrok dengan jam shift.
 * Shift lewat tengah malam (mis. 18:30–03:00) juga dicek terhadap KRS hari berikutnya.
 * Entri "wajib" (is_strict: magang, bimbingan) = sama sekali tidak bisa; lihat blocks().
 */
class KrsConflictChecker
{
    /**
     * @param  array<int, list<array{day: int, start: int, end: int, course: ?string, label: string, strict: bool}>>  $entriesByEmployee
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
                    'strict' => $k->is_strict,
                ];
            });

        return new self($map);
    }

    /**
     * Entri KRS yang bentrok, atau null bila aman.
     *
     * @return array{day: int, start: int, end: int, course: ?string, label: string, strict: bool}|null
     */
    public function conflict(int $employeeId, int $isoDayOfWeek, string $shiftStart, string $shiftEnd): ?array
    {
        return $this->conflicts($employeeId, $isoDayOfWeek, $shiftStart, $shiftEnd)[0] ?? null;
    }

    /**
     * Entri KRS wajib (tidak bisa sama sekali) yang bentrok, atau null bila boleh dijadwalkan.
     *
     * @return array{day: int, start: int, end: int, course: ?string, label: string, strict: bool}|null
     */
    public function blocks(int $employeeId, int $isoDayOfWeek, string $shiftStart, string $shiftEnd): ?array
    {
        foreach ($this->conflicts($employeeId, $isoDayOfWeek, $shiftStart, $shiftEnd) as $entry) {
            if ($entry['strict']) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * @return list<array{day: int, start: int, end: int, course: ?string, label: string, strict: bool}>
     */
    private function conflicts(int $employeeId, int $isoDayOfWeek, string $shiftStart, string $shiftEnd): array
    {
        $start = self::minutes($shiftStart);
        $end = self::minutes($shiftEnd);
        if ($end <= $start) {
            $end += 1440; // lewat tengah malam
        }
        $nextDay = $isoDayOfWeek % 7 + 1;

        $found = [];
        foreach ($this->entriesByEmployee[$employeeId] ?? [] as $entry) {
            $offset = match ($entry['day']) {
                $isoDayOfWeek => 0,
                $nextDay => 1440,
                default => null,
            };
            if ($offset !== null && $start < $entry['end'] + $offset && $end > $entry['start'] + $offset) {
                $found[] = $entry;
            }
        }

        return $found;
    }

    public static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time) + [0, 0]);

        return $h * 60 + $m;
    }
}
