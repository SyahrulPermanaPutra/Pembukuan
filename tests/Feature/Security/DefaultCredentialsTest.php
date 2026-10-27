<?php

namespace Tests\Feature\Security;

use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DefaultCredentialsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_fixed_credentials_that_can_log_in(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::firstWhere('username', 'owner');
        $this->assertTrue(Hash::check('DeganNdhul2026', $owner->password));
        $this->assertTrue($owner->password_is_default);

        $this->post('/login', ['username' => 'owner', 'password' => 'DeganNdhul2026'])->assertRedirect();
        $this->assertAuthenticatedAs($owner, 'web');

        $employee = Employee::firstWhere('code', 'SGH');
        $this->assertTrue($employee->pin_is_default);
        $this->post('/karyawan/login', ['code' => 'SGH', 'pin' => '135790'])->assertRedirect(route('karyawan.home'));
    }

    public function test_seeder_values_come_from_config(): void
    {
        config(['seed.admin.password' => 'PasswordLain123', 'seed.employee_pin' => '']);

        $this->seed(DatabaseSeeder::class);

        $this->assertTrue(Hash::check('PasswordLain123', User::firstWhere('username', 'owner')->password));
        $this->assertNull(Employee::firstWhere('code', 'SGH')->pin);
    }

    public function test_reseeding_never_overwrites_changed_credentials(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::firstWhere('username', 'owner');
        $owner->update(['password' => 'password-baru-owner']);
        Employee::firstWhere('code', 'SGH')->forceFill(['pin' => '864209'])->save();

        $this->seed(DatabaseSeeder::class); // deploy berikutnya

        $this->assertTrue(Hash::check('password-baru-owner', $owner->fresh()->password));
        $this->assertFalse($owner->fresh()->password_is_default);
        $this->assertTrue(Hash::check('864209', Employee::firstWhere('code', 'SGH')->pin));
    }

    public function test_reset_flag_restores_only_user_passwords(): void
    {
        $this->seed(DatabaseSeeder::class);
        User::firstWhere('username', 'owner')->update(['password' => 'lupa-password-ini']);
        Employee::firstWhere('code', 'SGH')->forceFill(['pin' => '864209'])->save();

        config(['seed.reset_credentials' => true]);
        $this->seed(DatabaseSeeder::class);

        $this->assertTrue(Hash::check('DeganNdhul2026', User::firstWhere('username', 'owner')->password));
        $this->assertTrue(Hash::check('864209', Employee::firstWhere('code', 'SGH')->pin));
    }

    public function test_admin_panel_warns_until_defaults_are_changed(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::firstWhere('username', 'owner');
        $base = '/'.config('app.admin_path');

        $this->actingAs($owner)->get($base)->assertOk()->assertSee('Masih ada password/PIN bawaan seeder');

        User::query()->each(fn (User $u) => $u->update(['password' => 'password-unik-'.$u->id]));
        Employee::query()->each(fn (Employee $e) => $e->forceFill(['pin' => '86420'.($e->id % 10)])->save());

        $this->flushSession(); // password diganti → sesi lama diputus AuthenticateSession
        $this->actingAs($owner->fresh())->get($base)->assertOk()->assertDontSee('Masih ada password/PIN bawaan seeder');
    }

    public function test_employee_with_default_pin_is_reminded_and_cannot_resubmit_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        $employee = Employee::firstWhere('code', 'SGH');

        $this->actingAs($employee, 'employee')->get('/karyawan/jadwal')->assertSee('PIN kamu masih PIN awal');

        $this->actingAs($employee, 'employee')
            ->post('/karyawan/profil/pin', ['new_pin' => '135790', 'new_pin_confirmation' => '135790'])
            ->assertSessionHasErrors('new_pin');
    }
}
