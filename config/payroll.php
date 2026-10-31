<?php

/*
| Modul Gaji. Upah per shift bisa diubah admin di halaman Rekap Gaji;
| nilai di sini dipakai selama admin belum mengaturnya.
*/

return [

    'default_shift_rate' => (int) env('PAYROLL_SHIFT_RATE', 50000),

    // Tanggal tutup buku gaji tiap bulan (28 → gaji November = 29 Okt – 28 Nov)
    'cutoff_day' => (int) env('PAYROLL_CUTOFF_DAY', 28),

    // Mulai tanggal ini periode mengikuti tanggal tutup buku; sebelumnya per bulan kalender
    'first_period_start' => env('PAYROLL_FIRST_PERIOD_START', '2026-10-01'),

    // Kepala slip gaji
    'company' => [
        'name' => env('PAYROLL_COMPANY_NAME', 'Degan Ndhul'),
        'address' => env('PAYROLL_COMPANY_ADDRESS', 'Jl. Keputih Tegal 04'),
        'city' => env('PAYROLL_COMPANY_CITY', 'Surabaya'),
        'signer' => env('PAYROLL_SIGNER', 'HR Payroll & Admin'),
    ],

];
