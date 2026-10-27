<?php

/*
| Modul Gaji. Upah per shift bisa diubah admin di halaman Rekap Gaji;
| nilai di sini dipakai selama admin belum mengaturnya.
*/

return [

    'default_shift_rate' => (int) env('PAYROLL_SHIFT_RATE', 50000),

    // Kepala slip gaji
    'company' => [
        'name' => env('PAYROLL_COMPANY_NAME', 'Degan Ndhul'),
        'address' => env('PAYROLL_COMPANY_ADDRESS', 'Jl. Keputih Tegal 04'),
        'city' => env('PAYROLL_COMPANY_CITY', 'Surabaya'),
        'signer' => env('PAYROLL_SIGNER', 'HR Payroll & Admin'),
    ],

];
