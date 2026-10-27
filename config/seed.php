<?php

/*
| Akun bawaan yang dibuat `php artisan db:seed`. Nilainya tetap (tidak acak) supaya setelah deploy
| langsung bisa login, lalu diganti lewat panel. Selama masih bawaan, panel admin dan portal karyawan
| menampilkan peringatan sampai password/PIN diganti.
|
| Seeder TIDAK menimpa password/PIN akun yang sudah ada, jadi aman dijalankan ulang setiap deploy.
| SEED_RESET_CREDENTIALS=true hanya untuk darurat (mis. lupa password owner): password akun owner &
| tablet dikembalikan ke nilai di bawah. PIN karyawan tidak ikut direset. Setelah itu set lagi ke false.
*/

return [

    'admin' => [
        'username' => env('SEED_ADMIN_USERNAME', 'owner'),
        'password' => env('SEED_ADMIN_PASSWORD', 'DeganNdhul2026'),
    ],

    // Akun tablet outlet Keputih (hanya dipakai bila KASIR_TABLET_ENABLED=true).
    'outlet' => [
        'username' => env('SEED_OUTLET_USERNAME', 'keputih'),
        'password' => env('SEED_OUTLET_PASSWORD', 'Keputih2026'),
    ],

    // PIN awal karyawan yang belum punya PIN. Kosongkan (SEED_EMPLOYEE_PIN=) bila PIN mau diatur
    // satu per satu oleh admin. Karyawan diminta mengajukan PIN sendiri setelah login pertama.
    'employee_pin' => env('SEED_EMPLOYEE_PIN', '135790'),

    'reset_credentials' => (bool) env('SEED_RESET_CREDENTIALS', false),

];
