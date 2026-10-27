<?php

namespace Tests\Feature\Kasir;

use App\Models\BookkeepingEntry;
use App\Models\BookkeepingEntryEmployee;
use App\Models\Employee;
use App\Models\Outlet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

class ImportBookkeepingCsvTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = 'tanggal,shift,kode,jam,transaksi,cash,qris,gofood,grabfood,spfood,tf_pesanan,selisih_sheet';

    private Outlet $outlet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->outlet = Outlet::factory()->withShifts()->create(['code' => 'ketintang']);
        foreach (['NUR', 'AFN', 'FNO', 'ALEX'] as $code) {
            Employee::factory()->create(['code' => $code, 'name' => $code]);
        }
    }

    private function csv(string ...$rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'rekap').'.csv';
        file_put_contents($path, implode("\n", [self::HEADER, ...$rows])."\n");

        return $path;
    }

    private function import(string $path, array $options = []): PendingCommand
    {
        return $this->artisan('kasir:import-csv', ['file' => $path, '--outlet' => 'ketintang'] + $options);
    }

    public function test_imports_both_shifts_with_participants_and_server_selisih(): void
    {
        $path = $this->csv(
            '2026-10-01,1,NUR-AFN,08.30-16.00,1584100,612000,440000,140500,11200,410900,0,30500',
            '2026-10-01,2,AFN-FNO,16.00-23.01,2018800,926000,787000,98500,25200,235100,0,53000',
        );

        $this->import($path)->assertSuccessful();

        $this->assertSame(2, BookkeepingEntry::count());
        $pagi = BookkeepingEntry::where('outlet_shift_id', $this->outlet->shifts()->where('name', 'pagi')->value('id'))->sole();
        $this->assertSame(30500, (int) $pagi->selisih);
        $this->assertFalse($pagi->is_flagged);
        $this->assertSame('08:30', substr((string) $pagi->start_time, 0, 5));
        $this->assertSame(['NUR', 'AFN'], $pagi->participants()->with('employee')->orderBy('id')->get()->pluck('employee.code')->all());
        $this->assertNull($pagi->participants()->first()->confirmed_at);
        $this->assertSame(4, BookkeepingEntryEmployee::count());
    }

    public function test_odd_rows_are_imported_but_flagged_for_review(): void
    {
        $path = $this->csv(
            '2026-10-01,1,NUR-AFN,18.30-16.00,1584100,612000,440000,140500,11200,410900,0,30500', // jam mulai salah
            '2026-10-09,1,NUR - NUR,9:19,2070800,881000,765000,59200,0,474900,0,109300',            // kode ganda, satu jam
            '2026-10-02,1,AFN-FNO,,1000,0,0,0,0,0,0,999',                                           // jam kosong, selisih beda
        );

        $this->import($path)->assertSuccessful();

        $entries = BookkeepingEntry::orderBy('entry_date')->orderBy('id')->get();
        $this->assertCount(3, $entries);
        $this->assertTrue($entries->every->is_flagged);
        $this->assertStringContainsString('jam mulai 18:30 setelah jam selesai 16:00', $entries[0]->flag_reason);
        $this->assertStringContainsString('selisih sheet 999', $entries[1]->flag_reason);
        $this->assertStringContainsString('tertulis dua kali', $entries[2]->flag_reason);
        $this->assertSame(1, $entries[2]->participants()->count());
        $this->assertSame('09:19', substr((string) $entries[2]->start_time, 0, 5));
    }

    public function test_alias_maps_sheet_codes_and_unknown_codes_abort_everything(): void
    {
        $path = $this->csv(
            '2026-10-03,1,DNI-ALX,08.56-16.05,1990000,809000,662000,138500,124700,250800,0,-5000',
        );

        $this->import($path)->assertFailed();
        $this->assertSame(0, BookkeepingEntry::count());

        Employee::factory()->create(['code' => 'DNI']);
        $this->import($path, ['--alias' => ['ALX=ALEX']])->assertSuccessful();
        $this->assertSame(['DNI', 'ALEX'], BookkeepingEntry::sole()->participants()->with('employee')->orderBy('id')->get()->pluck('employee.code')->all());
    }

    public function test_dry_run_saves_nothing_and_rerun_skips_existing_shifts(): void
    {
        $path = $this->csv('2026-10-01,1,NUR-AFN,08.30-16.00,1584100,612000,440000,140500,11200,410900,0,30500');

        $this->import($path, ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, BookkeepingEntry::count());

        $this->import($path)->assertSuccessful();
        $this->import($path)->assertSuccessful();
        $this->assertSame(1, BookkeepingEntry::count());
        $this->assertSame(2, BookkeepingEntryEmployee::count());
    }
}
