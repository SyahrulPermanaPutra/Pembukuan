<?php

/**
 * Ekspor data jadwal dari server lama (kasir.nexadex.my.id) ke file JSON, untuk diimpor
 * di server baru dengan `php artisan migrasi:import <file>`.
 *
 * Berdiri sendiri (tidak butuh kode terbaru di server lama) dan hanya MEMBACA database.
 * Semua relasi ditulis sebagai kode (kode karyawan, kode outlet, nama shift), bukan ID,
 * karena ID di kedua server berbeda.
 *
 *   php migrasi-export.php <folder aplikasi lama> <mulai tanggal> <file hasil>
 *   php migrasi-export.php ~/kasir-aman 2026-12-01 ~/migrasi-nexadex.json
 */
use Illuminate\Support\Facades\DB;

if ($argc < 4) {
    fwrite(STDERR, "Pakai: php migrasi-export.php <folder aplikasi> <mulai YYYY-MM-DD> <file hasil>\n");
    exit(1);
}
[, $appDir, $from, $outFile] = $argv;

require $appDir.'/vendor/autoload.php';
$app = require $appDir.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();


$month = (int) substr($from, 0, 4) * 100 + (int) substr($from, 5, 2);
$emp = DB::table('employees')->pluck('code', 'id');
$outlet = DB::table('outlets')->pluck('code', 'id');
$shift = DB::table('outlet_shifts')->get(['id', 'outlet_id', 'name'])->keyBy('id');
$code = fn ($id, $map) => $id === null ? null : ($map[$id] ?? '#'.$id);

$data = [
    'source' => config('app.url'),
    'exported_at' => now()->toDateTimeString(),
    'from' => $from,
    'request_periods' => DB::table('request_periods')->whereRaw('year * 100 + month >= ?', [$month])->get()
        ->map(fn ($r) => ['year' => $r->year, 'month' => $r->month, 'opens_at' => $r->opens_at, 'closes_at' => $r->closes_at, 'note' => $r->note]),
    'schedule_visibilities' => DB::table('schedule_visibilities')->whereRaw('year * 100 + month >= ?', [$month])->get()
        ->map(fn ($r) => ['year' => $r->year, 'month' => $r->month, 'mode' => $r->mode, 'date_from' => $r->date_from, 'date_to' => $r->date_to]),
    'shift_requests' => DB::table('shift_requests')->where('date', '>=', $from)->orderBy('id')->get()
        ->map(fn ($r) => ['employee' => $code($r->employee_id, $emp), 'date' => $r->date, 'shift' => $r->shift, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at]),
    'schedule_slots' => DB::table('schedule_slots')->where('date', '>=', $from)->orderBy('id')->get()
        ->map(fn ($r) => [
            'outlet' => $code($r->outlet_id, $outlet),
            'shift' => $shift[$r->outlet_shift_id]->name ?? '#'.$r->outlet_shift_id,
            'date' => $r->date, 'employee' => $code($r->employee_id, $emp),
            'status' => $r->status, 'note' => $r->note, 'adjusted_by' => $r->adjusted_by,
            'created_at' => $r->created_at, 'updated_at' => $r->updated_at,
        ]),
    'schedule_notes' => DB::table('schedule_notes')->where('date', '>=', $from)->orderBy('id')->get()
        ->map(fn ($r) => ['date' => $r->date, 'outlet' => $code($r->outlet_id, $outlet), 'employee' => $code($r->employee_id, $emp), 'type' => $r->type, 'message' => $r->message, 'created_at' => $r->created_at]),
    'shift_change_requests' => DB::table('shift_change_requests')->where('date', '>=', $from)->orderBy('id')->get()
        ->map(fn ($r) => [
            'employee' => $code($r->employee_id, $emp), 'date' => $r->date, 'requested_shift' => $r->requested_shift,
            'reason' => $r->reason, 'status' => $r->status, 'substitute' => $code($r->substitute_employee_id, $emp),
            'decided_by_employee' => $r->decided_by_type === 'employee' ? $code($r->decided_by_id, $emp) : null,
            'decision_note' => $r->decision_note, 'decided_at' => $r->decided_at,
            'created_at' => $r->created_at, 'updated_at' => $r->updated_at,
        ]),
    // PIN yang sudah diganti karyawan (hash saja, PIN aslinya tidak pernah terbaca).
    'pins' => DB::table('employees')->where('pin_is_default', false)->get(['code', 'pin'])
        ->map(fn ($r) => ['employee' => $r->code, 'pin' => $r->pin]),
    'krs_entries' => DB::table('krs_entries')->orderBy('employee_id')->orderBy('day_of_week')->orderBy('start_time')->get()
        ->map(fn ($r) => ['employee' => $code($r->employee_id, $emp), 'day_of_week' => $r->day_of_week, 'start_time' => $r->start_time, 'end_time' => $r->end_time, 'course' => $r->course]),
];

file_put_contents($outFile, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
@chmod($outFile, 0600);

foreach ($data as $key => $value) {
    if (is_object($value) || is_array($value)) {
        echo str_pad($key, 24).count($value)."\n";
    }
}
echo "Tersimpan: {$outFile}\n";
