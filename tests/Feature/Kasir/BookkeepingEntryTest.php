<?php

namespace Tests\Feature\Kasir;

use App\Enums\ScheduleSlotStatus;
use App\Models\AuditLog;
use App\Models\BookkeepingEntry;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\ScheduleSlot;
use App\Models\User;
use App\Services\Kasir\RecapShiftResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Aturan rekap pembukuan per shift (jendela rekap, PIN rekan, tanda tinjau, susulan).
 * Rekap selalu dikirim karyawan dari portal; outlet uji tanpa koordinat sehingga lokasi tidak dicek.
 */
class BookkeepingEntryTest extends TestCase
{
    use RefreshDatabase;

    private Outlet $outlet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->outlet = Outlet::factory()->withShifts()->create(); // pagi 08:30-16:00, sore 15:30-23:00
    }

    private function shift(string $name): OutletShift
    {
        return $this->outlet->shifts()->where('name', $name)->first();
    }

    private function schedule(Employee $employee, string $shift, string $date): void
    {
        ScheduleSlot::create(['outlet_id' => $this->outlet->id, 'outlet_shift_id' => $this->shift($shift)->id, 'date' => $date, 'employee_id' => $employee->id, 'status' => ScheduleSlotStatus::Filled]);
    }

    /**
     * Kirim rekap dari portal sebagai $sender (otomatis petugas pertama).
     *
     * @param  list<array{code: string, pin: string}>  $coworkers
     */
    private function recap(Employee $sender, string $shiftKey, array $coworkers = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($sender, 'employee')->post('/karyawan/rekap', [
            'outlet_id' => $this->outlet->id,
            'shift_key' => $shiftKey,
            'start_time' => '08:30',
            'end_time' => '16:00',
            'transaksi' => '1.500.000',
            'cash' => 'Rp 1.000.000',
            'qris' => '400.000',
            'gofood' => '',
            'staff' => $coworkers,
        ]);
    }

    public function test_only_shifts_in_their_recap_window_are_open(): void
    {
        config(['kasir.late_recap_until' => null]); // hanya jendela rekap normal
        $resolver = app(RecapShiftResolver::class);

        $this->travelTo('2026-11-10 07:00');
        $this->assertSame([], $resolver->openShifts($this->outlet));

        $this->travelTo('2026-11-10 12:00'); // pagi sedang berjalan, belum menjelang selesai
        $this->assertSame([], $resolver->openShifts($this->outlet));

        $this->travelTo('2026-11-10 15:30'); // 30 menit sebelum pagi selesai
        $this->assertSame(['pagi'], collect($resolver->openShifts($this->outlet))->pluck('shift.name')->all());

        $this->travelTo('2026-11-10 16:30'); // pagi baru selesai, sore baru mulai (belum dibuka)
        $this->assertSame(['pagi'], collect($resolver->openShifts($this->outlet))->pluck('shift.name')->all());

        $this->travelTo('2026-11-10 22:30'); // menjelang sore selesai
        $this->assertSame(['sore'], collect($resolver->openShifts($this->outlet))->pluck('shift.name')->all());
    }

    public function test_overnight_shift_recap_after_midnight_counts_for_previous_day(): void
    {
        config(['kasir.late_recap_until' => null]); // hanya jendela rekap normal
        $this->shift('sore')->update(['start_time' => '16:00', 'end_time' => '00:30']);
        $this->travelTo('2026-11-11 00:45');

        $open = app(RecapShiftResolver::class)->openShifts($this->outlet);

        $this->assertCount(1, $open);
        $this->assertSame('sore', $open[0]['shift']->name);
        $this->assertSame('2026-11-10', $open[0]['date']);
    }

    public function test_sender_and_coworker_become_paid_shifts(): void
    {
        $this->travelTo('2026-11-10 16:10');
        [$a, $b] = Employee::factory()->count(2)->create();
        $this->schedule($a, 'pagi', '2026-11-10');
        $this->schedule($b, 'pagi', '2026-11-10');

        $this->recap($a, $this->shift('pagi')->id.'|2026-11-10', [['code' => strtolower($b->code), 'pin' => '482913']])
            ->assertSessionHasNoErrors();

        $entry = BookkeepingEntry::sole();
        $this->assertSame('2026-11-10', $entry->entry_date->toDateString());
        $this->assertSame(-100000, (int) $entry->selisih);
        $this->assertFalse($entry->is_flagged);
        $this->assertSame($a->id, $entry->submitted_by_employee_id);
        $this->assertSame([$a->id, $b->id], $entry->participants()->orderBy('employee_id')->pluck('employee_id')->all());
        $this->assertTrue($entry->participants()->first()->is_scheduled);
    }

    public function test_wrong_coworker_pin_rejects_the_whole_recap(): void
    {
        $this->travelTo('2026-11-10 15:30');
        [$a, $b] = Employee::factory()->count(2)->create();

        $this->recap($a, $this->shift('pagi')->id.'|2026-11-10', [['code' => $b->code, 'pin' => '000001']])
            ->assertSessionHasErrors('staff.0.code');

        $this->assertSame(0, BookkeepingEntry::count());
    }

    public function test_unscheduled_staff_is_allowed_but_flagged_for_review(): void
    {
        $this->travelTo('2026-11-10 15:30');
        $emp = Employee::factory()->create();

        $this->recap($emp, $this->shift('pagi')->id.'|2026-11-10');

        $entry = BookkeepingEntry::sole();
        $this->assertTrue($entry->is_flagged);
        $this->assertStringContainsString($emp->code, $entry->flag_reason);
    }

    public function test_shift_that_is_not_open_cannot_be_submitted(): void
    {
        $this->travelTo('2026-11-10 09:00'); // sore belum mulai
        $emp = Employee::factory()->create();

        $this->recap($emp, $this->shift('sore')->id.'|2026-11-10')->assertSessionHasErrors('outlet_shift_id');

        $this->assertSame(0, BookkeepingEntry::count());
    }

    public function test_same_shift_cannot_be_submitted_twice(): void
    {
        $this->travelTo('2026-11-10 15:30');
        [$a, $b] = Employee::factory()->count(2)->create();
        $key = $this->shift('pagi')->id.'|2026-11-10';

        $this->recap($a, $key);
        $this->recap($b, $key)->assertSessionHasErrors('outlet_shift_id');

        $this->assertSame(1, BookkeepingEntry::count());
    }

    public function test_recap_changes_are_attributed_in_audit_log(): void
    {
        $this->travelTo('2026-11-10 15:30');
        $emp = Employee::factory()->create();
        $this->recap($emp, $this->shift('pagi')->id.'|2026-11-10');

        $created = AuditLog::where('action', 'bookkeeping_entry_created')->sole();
        $this->assertSame('employee', $created->actor_type);
        $this->assertSame($emp->code, $created->actor_label);

        auth('employee')->logout();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin, 'web');
        BookkeepingEntry::sole()->update(['transaksi' => 1_400_000]);

        $log = AuditLog::where('action', 'bookkeeping_entry_updated')->sole();
        $this->assertSame('user', $log->actor_type);
        $this->assertSame($admin->username, $log->actor_label);
    }

    public function test_admin_is_sent_to_panel_and_old_tablet_url_is_gone(): void
    {
        $admin = User::factory()->admin()->create(['password' => 'admin-pass-123']);

        $this->post('/login', ['username' => $admin->username, 'password' => 'admin-pass-123'])->assertRedirect(route('home'));
        $this->get('/')->assertRedirect('/'.config('app.admin_path'));
        $this->get('/input')->assertNotFound();
    }

    public function test_missed_night_shift_can_be_recapped_next_morning_but_is_flagged(): void
    {
        $emp = Employee::factory()->create();
        $this->schedule($emp, 'sore', '2026-11-10');
        $resolver = app(RecapShiftResolver::class);

        $this->travelTo('2026-11-11 01:30'); // masih masa rekap normal (23:00 + 180 menit)
        $open = collect($resolver->openShifts($this->outlet))->firstWhere('shift.name', 'sore');
        $this->assertFalse($open['late']);

        $this->travelTo('2026-11-11 09:00'); // lewat masa rekap → susulan
        $open = collect($resolver->openShifts($this->outlet))->firstWhere('shift.name', 'sore');
        $this->assertSame('2026-11-10', $open['date']);
        $this->assertTrue($open['late']);

        $this->recap($emp, $this->shift('sore')->id.'|2026-11-10')->assertSessionHasNoErrors();
        $entry = BookkeepingEntry::sole();
        $this->assertSame('2026-11-10', $entry->entry_date->toDateString());
        $this->assertTrue($entry->is_flagged);
        $this->assertStringContainsString('Rekap susulan', $entry->flag_reason);
    }

    public function test_late_recap_closes_at_the_configured_time(): void
    {
        $this->travelTo('2026-11-11 12:30');
        $names = collect(app(RecapShiftResolver::class)->openShifts($this->outlet))
            ->filter(fn (array $o) => $o['date'] === '2026-11-10')->pluck('shift.name')->all();
        $this->assertSame([], $names);

        config(['kasir.late_recap_until' => null]); // fitur susulan dimatikan
        $this->travelTo('2026-11-11 09:00');
        $this->assertSame([], collect(app(RecapShiftResolver::class)->openShifts($this->outlet))->filter(fn (array $o) => $o['date'] === '2026-11-10')->all());
    }

    /**
     * Skenario layar Rekap Ketintang: semua shift tampil dengan status, bukan hanya yang bisa dipilih.
     *
     * @return array<string, string> "nama@tanggal" => status
     */
    private function statuses(): array
    {
        return collect(app(RecapShiftResolver::class)->shiftStatuses($this->outlet))
            ->mapWithKeys(fn (array $s) => [$s['shift']->name.'@'.substr($s['date'], 5) => $s['status']])->all();
    }

    public function test_recap_page_statuses_cover_every_shift_through_the_day(): void
    {
        // Pagi: shift kemarin yang belum direkap masih bisa disusulkan sampai 12:00, shift hari ini belum dibuka.
        $this->travelTo('2026-11-10 10:00');
        $this->assertSame(['pagi@11-09' => 'late', 'sore@11-09' => 'late', 'pagi@11-10' => 'upcoming', 'sore@11-10' => 'upcoming'], $this->statuses());

        // 20:59: susulan kemarin ditutup; pagi lewat masa normal (16:00 + 3 jam) → susulan; sore belum dibuka.
        $this->travelTo('2026-11-10 20:59');
        $this->assertSame(['pagi@11-09' => 'closed', 'sore@11-09' => 'closed', 'pagi@11-10' => 'late', 'sore@11-10' => 'upcoming'], $this->statuses());

        $this->recap(Employee::factory()->create(), $this->shift('pagi')->id.'|2026-11-10');
        $this->assertSame('recapped', $this->statuses()['pagi@11-10']);

        $this->travelTo('2026-11-11 09:00'); // pagi kemarin (direkap kemarin) hilang; sore kemarin susulan
        $this->assertSame(['sore@11-10' => 'late', 'pagi@11-11' => 'upcoming', 'sore@11-11' => 'upcoming'], $this->statuses());

        $this->travelTo('2026-11-11 13:00'); // lewat batas susulan 12:00 → ditutup, masih ditampilkan hari ini
        $this->assertSame(['sore@11-10' => 'closed', 'pagi@11-11' => 'upcoming', 'sore@11-11' => 'upcoming'], $this->statuses());
    }

    public function test_recap_opening_can_be_set_per_shift(): void
    {
        $this->shift('sore')->update(['recap_opens_before_end_minutes' => OutletShift::RECAP_FROM_START]);
        $this->shift('pagi')->update(['recap_opens_before_end_minutes' => 120]);

        $this->travelTo('2026-11-10 13:55'); // pagi dibuka 2 jam sebelum 16:00 = 14:00
        $this->assertSame('upcoming', $this->statuses()['pagi@11-10']);
        $this->travelTo('2026-11-10 14:05');
        $this->assertSame('open', $this->statuses()['pagi@11-10']);

        $this->travelTo('2026-11-10 15:35'); // sore baru mulai 15:30 → sudah bisa direkap
        $this->assertSame('open', $this->statuses()['sore@11-10']);
        $this->assertSame('Sejak shift mulai', $this->shift('sore')->recapOpeningLabel());
        $this->assertStringStartsWith('Default', $this->outlet->shifts()->create(['name' => 'middle', 'label' => 'Middle', 'start_time' => '11:00', 'end_time' => '19:00', 'capacity' => 1])->fresh()->recapOpeningLabel());
    }

    public function test_recap_page_explains_shifts_that_cannot_be_picked_yet(): void
    {
        $this->travelTo('2026-11-10 20:59');
        $emp = Employee::factory()->create();

        $this->actingAs($emp, 'employee')->get('/karyawan/rekap?outlet='.$this->outlet->id)->assertOk()
            ->assertSee('Susulan · ditinjau admin')
            ->assertSee('Belum dibuka')
            ->assertSee('dibuka pukul 22:00')
            ->assertSee('Simpan pembukuan');
    }
}
