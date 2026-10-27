<?php

namespace Database\Seeders;

use App\Enums\ShiftFillMode;
use App\Enums\StandardShift;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Outlet + konfigurasi shift (urutan sesuai layout grid jadwal).
        //    Merr: kapasitas 1 per shift + shift Middle yang diisi otomatis.
        $outletsData = [
            'keputih' => ['Degan Ndhul - Keputih', 2, false],
            'upn' => ['Degan Ndhul - Upn', 2, false],
            'ketintang' => ['Degan Ndhul - Ketintang', 2, false],
            'merr' => ['Degan Ndhul - Merr', 1, true],
            'ngagel' => ['Degan Ndhul - Ngagel', 2, false],
        ];

        $outlets = [];
        $order = 0;
        foreach ($outletsData as $code => [$name, $capacity, $withMiddle]) {
            $outlet = Outlet::firstOrCreate(['code' => $code], ['name' => $name, 'sort_order' => $order++]);
            $outlets[$code] = $outlet;

            $shifts = $withMiddle ? [StandardShift::Pagi, StandardShift::Middle, StandardShift::Sore] : [StandardShift::Pagi, StandardShift::Sore];
            foreach ($shifts as $i => $shift) {
                $outlet->shifts()->firstOrCreate(['name' => $shift->value], [
                    'label' => $shift->label(),
                    'start_time' => $shift->defaultStart(),
                    'end_time' => $shift->defaultEnd(),
                    'capacity' => $capacity,
                    'fill_mode' => $shift === StandardShift::Middle ? ShiftFillMode::AutoFlex : ShiftFillMode::Request,
                    'requires_recap' => $shift !== StandardShift::Middle,
                    'sort_order' => $i,
                ]);
            }
        }

        // 2. Karyawan. Fulltime terikat outlet tetap; sisanya parttime di tim Keputih
        //    (sesuaikan lewat panel admin: Jadwal → Pemetaan Tim).
        $fulltime = ['SHR' => 'keputih', 'SGH' => 'upn', 'NUR' => 'ketintang'];
        $codes = ['SHR', 'SGH', 'NUR', 'RMA', 'ADL', 'ALF', 'SBN', 'ALD', 'ALX', 'YNT', 'AFN', 'DVD', 'TYO', 'DNI', 'FNO', 'FKR', 'ILM', 'IND', 'MNS', 'RVL', 'RFN', 'RZK', 'SLT', 'WHY', 'SPT', 'ARO'];

        foreach ($codes as $code) {
            $isFulltime = isset($fulltime[$code]);
            Employee::firstOrCreate(['code' => $code], [
                'name' => $code,
                'is_fulltime' => $isFulltime,
                'outlet_id' => $isFulltime ? $outlets[$fulltime[$code]]->id : null,
                'team_outlet_id' => $isFulltime ? $outlets[$fulltime[$code]]->id : $outlets['keputih']->id,
            ]);
        }

        // 3. Akun login & PIN awal: nilai tetap dari config/seed.php (.env SEED_*), bukan acak.
        //    Akun yang sudah ada tidak disentuh, jadi seeder aman dijalankan ulang tiap deploy.
        $reset = (bool) config('seed.reset_credentials');

        $rows = [];
        $rows[] = $this->seedUser(config('seed.admin'), [
            'name' => 'Owner',
            'email' => 'owner@example.invalid',
            'role' => UserRole::Admin,
        ], $reset);

        $rows[] = $this->seedUser(config('seed.outlet'), [
            'name' => 'Tablet Keputih',
            'email' => 'keputih@example.invalid',
            'role' => UserRole::Outlet,
            'outlet_id' => $outlets['keputih']->id,
        ], $reset);

        $pin = (string) config('seed.employee_pin');
        if ($pin !== '') {
            // Hanya karyawan yang belum punya PIN (PIN yang sudah diatur tidak pernah ditimpa;
            // reset PIN per orang lewat panel: Karyawan → Atur PIN).
            $employees = Employee::query()->whereNull('pin')->get();
            foreach ($employees as $employee) {
                $employee->forceFill(['pin' => $pin, 'pin_is_default' => true, 'locked_until' => null])->save();
            }
            $rows[] = $employees->isEmpty()
                ? ['Karyawan (kode)', 'semua karyawan', '(tidak diubah)', 'sudah punya PIN']
                : ['Karyawan (kode)', $employees->count().' karyawan', $pin, 'PIN awal diisi'];
        }

        $this->command?->table(['Akun', 'Username / login', 'Password / PIN', 'Status'], $rows);

        if ($reset) {
            $this->command?->error('SEED_RESET_CREDENTIALS=true: password akun owner & tablet dikembalikan ke bawaan. Kembalikan ke false setelah ini.');
        }
        $this->command?->warn('Password/PIN bawaan wajib diganti setelah login pertama. Panel admin menampilkan peringatan sampai semuanya diganti.');
    }

    /**
     * Buat akun bila belum ada. Akun lama dibiarkan (password tidak ditimpa) kecuali $reset.
     *
     * @param  array{username: string, password: string}  $credentials
     * @param  array<string, mixed>  $attributes
     * @return array{string, string, string, string}
     */
    private function seedUser(array $credentials, array $attributes, bool $reset): array
    {
        $user = User::firstWhere('username', $credentials['username']);
        $label = $attributes['role'] === UserRole::Admin ? 'Admin / owner' : 'Tablet outlet';

        if ($user && ! $reset) {
            return [$label, $user->username, '(tidak diubah)', 'sudah ada'];
        }

        $user ??= new User(['username' => $credentials['username'], ...$attributes]);
        $user->forceFill([
            'password' => $credentials['password'],
            'password_is_default' => true,
            'is_active' => true,
        ])->save();

        return [$label, $user->username, $credentials['password'], $user->wasRecentlyCreated ? 'dibuat' : 'direset'];
    }
}
