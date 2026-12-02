<?php

/*
| Modul Stok (pemakaian harian, barang masuk, transfer antar outlet, opname mingguan).
*/

return [

    // Hari stok opname di portal karyawan (ISO: 1 = Senin … 7 = Minggu). Default Jumat: dihitung pagi
    // sebelum buka = stok akhir Kamis malam; pemakaian hari Jumat tetap dicatat di atasnya.
    'count_weekday' => (int) env('STOK_COUNT_WEEKDAY', 5),

    // Opname yang terlewat masih bisa disusulkan sampai sekian hari setelah hari opname.
    'count_grace_days' => (int) env('STOK_COUNT_GRACE_DAYS', 2),

    // Pemakaian & barang masuk boleh dicatat untuk tanggal sampai sekian hari ke belakang.
    'backdate_days' => (int) env('STOK_BACKDATE_DAYS', 1),

    // Pemakaian otomatis dari penjualan POS (1 porsi = 1 satuan stok), dicatat per hari oleh
    // stok:sync-pos-sales mulai tanggal ini (Y-m-d). Kosong = fitur mati. Barang ini tidak
    // muncul lagi di form pemakaian PIC.
    'auto_usage_from' => env('STOK_AUTO_USAGE_FROM'),

    // Nama barang stok => pola nama menu POS (item + varian) yang memakai 1 satuan barang itu.
    'auto_usage' => [
        'Cup' => '/\bcup\b/i',          // "Es Degan - Cup", "Degan Murni Cup" (bukan "Gelas")
        'Cup Teh' => '/\bes teh\b/i',   // "Es Teh Merakyat"
        'Yakult' => '/\byakult\b/i',    // "Es Degan Yakult - Cup", tambahan "Yakult"
        'Madu' => '/\bmadu\b/i',        // tambahan "Madu" (per sachet)
        'Degan Ijo' => '/\bdegan\s+ijo\b/i', // "Degan Ijo Sedang/Besar", dijual utuh: 1 porsi = 1 butir
    ],

];
