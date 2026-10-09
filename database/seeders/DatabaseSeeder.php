<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Definisikan semua outlet dengan kode unik masing-masing
        $outletsData = [
            'keputih'   => 'Degan Ndhul - Keputih',
            'ngagel'    => 'Degan Ndhul - Ngagel',
            'upn'       => 'Degan Ndhul - Upn',
            'ketintang' => 'Degan Ndhul - Ketintang',
            'merr'      => 'Degan Ndhul - Merr',
        ];

        $outlets = [];
        foreach ($outletsData as $code => $name) {
            // Gunakan kode unik sebagai kunci pencarian
            $outlets[$code] = Outlet::firstOrCreate(
                ['code' => $code], 
                ['name' => $name]
            );
        }

        // 2. Tentukan outlet mana yang akan diisi karyawan (misal: Keputih)
        $targetOutlet = $outlets['keputih'];

        // Daftar nama karyawan
        $employees = ['SHR', 'SGH', 'NUR', 'RMA', 'ADL', 'ALF', 'SBN', 'ALD', 'ALEX', 'YNT', 'AFN', 'TYO', 'DNI', 'FNO', 'FKR', 'ILM', 'IND', 'MNS', 'RVL', 'RFN', 'RZK', 'SLT', 'WHY', 'SPT', 'ARO'];

        foreach ($employees as $name) {
            Employee::firstOrCreate([
                'outlet_id' => $targetOutlet->id, 
                'name' => $name
            ]);
        }

        // 3. Buat User (Password acak ditampilkan di terminal)
        $adminPass  = Str::password(20);
        $outletPass = Str::password(16);

        User::updateOrCreate(['username' => 'owner'], [
            'name' => 'Owner', 
            'email' => 'owner@example.invalid',
            'password' => $adminPass, 
            'role' => 'admin', 
            'is_active' => true,
        ]);

        User::updateOrCreate(['username' => 'keputih'], [
            'name' => 'Tablet Keputih', 
            'email' => 'keputih@example.invalid',
            'password' => $outletPass, 
            'role' => 'outlet', 
            'outlet_id' => $targetOutlet->id, 
            'is_active' => true,
        ]);

        $this->command->warn("Admin  -> username: owner   | password: {$adminPass}");
        $this->command->warn("Outlet -> username: keputih | password: {$outletPass}");
    }
}