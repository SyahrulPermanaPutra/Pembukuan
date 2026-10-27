<?php

namespace Tests\Feature\Security;

use App\Models\Employee;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TrustProxies::flushState();
        parent::tearDown();
    }

    public function test_each_portal_action_has_its_own_quota(): void
    {
        $employee = Employee::factory()->create();

        // Dulu semua throttle:x,1 berbagi satu penghitung per akun: 10 kali simpan request jadwal
        // membuat pengajuan perubahan (batas 10) langsung ditolak 429 tanpa pernah dipakai.
        foreach (range(1, 10) as $i) {
            $this->actingAs($employee, 'employee')->put('/karyawan/request', []);
        }

        $this->actingAs($employee, 'employee')->post('/karyawan/pengajuan', [])->assertStatus(302)->assertSessionMissing('error');
    }

    public function test_exceeding_an_action_quota_redirects_back_with_a_message(): void
    {
        $employee = Employee::factory()->create();

        foreach (range(1, 5) as $i) {
            $this->actingAs($employee, 'employee')->post('/karyawan/profil/pin', []);
        }

        $this->actingAs($employee, 'employee')->from('/karyawan/profil')->post('/karyawan/profil/pin', [])
            ->assertRedirect('/karyawan/profil')
            ->assertSessionHas('error');
    }

    public function test_quota_is_per_employee_not_per_shared_outlet_ip(): void
    {
        [$a, $b] = Employee::factory()->count(2)->create();

        foreach (range(1, 5) as $i) {
            $this->actingAs($a, 'employee')->post('/karyawan/profil/pin', []);
        }

        // Rekan di Wi-Fi outlet yang sama (IP sama) tidak ikut kena batas.
        $this->actingAs($b, 'employee')->from('/karyawan/profil')->post('/karyawan/profil/pin', [])
            ->assertSessionMissing('error');
    }

    public function test_login_page_limit_returns_a_form_error_instead_of_429(): void
    {
        foreach (range(1, 30) as $i) {
            $this->post('/karyawan/login', ['code' => "X{$i}", 'pin' => '999999']);
        }

        $this->from('/karyawan/login')->post('/karyawan/login', ['code' => 'ZZZ', 'pin' => '999999'])
            ->assertRedirect('/karyawan/login')
            ->assertSessionHasErrors('code');
    }

    public function test_admin_username_is_limited_across_ips(): void
    {
        $admin = User::factory()->admin()->create(['username' => 'owner']);

        foreach (range(1, 20) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.1.0.{$i}"])
                ->post('/login', ['username' => 'owner', 'password' => 'salah-'.$i]);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.2.0.1'])
            ->post('/login', ['username' => 'owner', 'password' => 'password'])
            ->assertSessionHasErrors('username');
        $this->assertGuest('web');
    }

    public function test_trusted_proxies_setting_makes_forwarded_ip_visible(): void
    {
        config(['app.trusted_proxies' => '*']);
        (new AppServiceProvider($this->app))->boot();

        $this->withServerVariables(['REMOTE_ADDR' => '172.16.0.1', 'HTTP_X_FORWARDED_FOR' => '36.80.1.2'])
            ->post('/karyawan/login', ['code' => 'NOPE', 'pin' => '999999']);

        $this->assertDatabaseHas('login_logs', ['ip' => '36.80.1.2']);
    }
}
