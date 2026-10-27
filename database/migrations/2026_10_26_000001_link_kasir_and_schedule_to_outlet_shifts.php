<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * outlet_shifts menjadi acuan tunggal "shift" untuk Kasir, Jadwal, Gaji, dan Absensi:
 * - schedule_slots.shift (teks) & bookkeeping_entries.shift (1|2) diganti outlet_shift_id
 * - petugas rekap dicatat per orang (bookkeeping_entry_employees) → dasar hitung gaji
 */
return new class extends Migration
{
    private const DEFAULTS = [
        'pagi' => ['Shift Pagi', '08:30', '16:00'],
        'middle' => ['Shift Middle', '11:30', '19:00'],
        'sore' => ['Shift Sore', '15:30', '23:00'],
    ];

    public function up(): void
    {
        Schema::table('outlet_shifts', function (Blueprint $t) {
            // Shift yang wajib direkap pembukuannya (middle biasanya ikut rekap shift lain).
            $t->boolean('requires_recap')->default(true)->after('fill_mode');
        });
        DB::table('outlet_shifts')->where('fill_mode', 'auto_flex')->update(['requires_recap' => false]);

        // Outlet kasir lama belum punya konfigurasi shift: beri pagi & sore standar.
        foreach (DB::table('outlets')->pluck('id') as $outletId) {
            if (! DB::table('outlet_shifts')->where('outlet_id', $outletId)->exists()) {
                foreach (['pagi', 'sore'] as $i => $name) {
                    $this->createShift($outletId, $name, $i);
                }
            }
        }

        // --- schedule_slots ---
        Schema::table('schedule_slots', function (Blueprint $t) {
            $t->foreignId('outlet_shift_id')->nullable()->after('outlet_id')->constrained('outlet_shifts')->cascadeOnDelete();
        });
        foreach (DB::table('schedule_slots')->select('outlet_id', 'shift')->distinct()->get() as $row) {
            DB::table('schedule_slots')->where('outlet_id', $row->outlet_id)->where('shift', $row->shift)
                ->update(['outlet_shift_id' => $this->shiftId($row->outlet_id, $row->shift)]);
        }
        Schema::table('schedule_slots', function (Blueprint $t) {
            $t->dropColumn('shift');
        });
        Schema::table('schedule_slots', function (Blueprint $t) {
            $t->foreignId('outlet_shift_id')->nullable(false)->change();
            // Satu orang tidak boleh dua kali di shift yang sama pada hari yang sama.
            // (Fulltime boleh pagi + sore, jadi tidak unik per tanggal saja.)
            $t->unique(['employee_id', 'date', 'outlet_shift_id']);
        });

        // --- bookkeeping_entries ---
        Schema::table('bookkeeping_entries', function (Blueprint $t) {
            $t->foreignId('outlet_shift_id')->nullable()->after('entry_date')->constrained('outlet_shifts')->restrictOnDelete();
            $t->boolean('is_flagged')->default(false)->after('selisih');
            $t->string('flag_reason')->nullable()->after('is_flagged');
        });
        foreach (DB::table('bookkeeping_entries')->select('outlet_id', 'shift')->distinct()->get() as $row) {
            DB::table('bookkeeping_entries')->where('outlet_id', $row->outlet_id)->where('shift', $row->shift)
                ->update(['outlet_shift_id' => $this->shiftId($row->outlet_id, (int) $row->shift === 1 ? 'pagi' : 'sore')]);
        }
        // Unique baru dibuat DULU: di MySQL, unique lama juga menjadi index untuk FK outlet_id
        // dan tidak boleh dihapus sebelum ada index lain yang diawali outlet_id.
        Schema::table('bookkeeping_entries', function (Blueprint $t) {
            $t->foreignId('outlet_shift_id')->nullable(false)->change();
            $t->unique(['outlet_id', 'entry_date', 'outlet_shift_id']);
        });
        Schema::table('bookkeeping_entries', function (Blueprint $t) {
            $t->dropUnique(['outlet_id', 'entry_date', 'shift']);
        });
        Schema::table('bookkeeping_entries', function (Blueprint $t) {
            $t->dropColumn('shift');
        });

        // --- petugas per rekap (dikonfirmasi PIN) ---
        Schema::create('bookkeeping_entry_employees', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bookkeeping_entry_id')->constrained('bookkeeping_entries')->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $t->foreignId('outlet_shift_id')->constrained('outlet_shifts')->restrictOnDelete(); // shift yang dikerjakan orang ini
            $t->date('work_date');
            $t->foreignId('schedule_slot_id')->nullable()->constrained('schedule_slots')->nullOnDelete();
            $t->boolean('is_scheduled')->default(false);
            $t->timestamp('confirmed_at')->nullable(); // null = data lama tanpa konfirmasi PIN
            $t->timestamps();

            $t->unique(['bookkeeping_entry_id', 'employee_id'], 'bee_entry_employee_unique');
            $t->unique(['employee_id', 'work_date', 'outlet_shift_id'], 'bee_employee_shift_unique');
            $t->index('work_date');
        });

        foreach (DB::table('bookkeeping_entries')->whereNotNull('employee_id')->get() as $e) {
            DB::table('bookkeeping_entry_employees')->insert([
                'bookkeeping_entry_id' => $e->id,
                'employee_id' => $e->employee_id,
                'outlet_shift_id' => $e->outlet_shift_id,
                'work_date' => substr((string) $e->entry_date, 0, 10),
                'is_scheduled' => false,
                'confirmed_at' => null,
                'created_at' => $e->created_at,
                'updated_at' => $e->updated_at,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bookkeeping_entry_employees');

        Schema::table('bookkeeping_entries', function (Blueprint $t) {
            $t->unsignedTinyInteger('shift')->default(1)->after('entry_date');
        });
        foreach (DB::table('bookkeeping_entries')->get(['id', 'outlet_shift_id']) as $e) {
            $name = DB::table('outlet_shifts')->where('id', $e->outlet_shift_id)->value('name');
            DB::table('bookkeeping_entries')->where('id', $e->id)->update(['shift' => $name === 'pagi' ? 1 : 2]);
        }
        // Urutan sama alasannya dengan up(): unique pengganti dulu, baru hapus yang lain.
        Schema::table('bookkeeping_entries', function (Blueprint $t) {
            $t->unique(['outlet_id', 'entry_date', 'shift']);
        });
        Schema::table('bookkeeping_entries', function (Blueprint $t) {
            $t->dropUnique(['outlet_id', 'entry_date', 'outlet_shift_id']);
        });
        Schema::table('bookkeeping_entries', function (Blueprint $t) {
            $t->dropConstrainedForeignId('outlet_shift_id');
            $t->dropColumn(['is_flagged', 'flag_reason']);
        });

        Schema::table('schedule_slots', function (Blueprint $t) {
            $t->string('shift', 20)->default('pagi')->after('date');
        });
        foreach (DB::table('outlet_shifts')->get(['id', 'name']) as $s) {
            DB::table('schedule_slots')->where('outlet_shift_id', $s->id)->update(['shift' => $s->name]);
        }
        Schema::table('schedule_slots', function (Blueprint $t) {
            $t->dropUnique(['employee_id', 'date', 'outlet_shift_id']);
            $t->dropConstrainedForeignId('outlet_shift_id');
        });

        Schema::table('outlet_shifts', function (Blueprint $t) {
            $t->dropColumn('requires_recap');
        });
    }

    private function shiftId(int $outletId, string $name): int
    {
        return DB::table('outlet_shifts')->where('outlet_id', $outletId)->where('name', $name)->value('id')
            ?? $this->createShift($outletId, $name, (int) DB::table('outlet_shifts')->where('outlet_id', $outletId)->max('sort_order') + 1);
    }

    private function createShift(int $outletId, string $name, int $sort): int
    {
        [$label, $start, $end] = self::DEFAULTS[$name] ?? [ucfirst($name), '00:00', '23:59'];

        return DB::table('outlet_shifts')->insertGetId([
            'outlet_id' => $outletId,
            'name' => $name,
            'label' => $label,
            'start_time' => $start,
            'end_time' => $end,
            'capacity' => match (true) {
                $name === 'middle' => 1,
                isset(self::DEFAULTS[$name]) => 2,
                default => 0,
            },
            'fill_mode' => $name === 'middle' ? 'auto_flex' : 'request',
            'requires_recap' => $name !== 'middle',
            'sort_order' => $sort,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
