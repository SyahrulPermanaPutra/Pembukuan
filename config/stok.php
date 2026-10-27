<?php

/*
| Modul Stok (pemakaian harian, barang masuk, transfer antar outlet, opname mingguan).
*/

return [

    // Hari stok opname di portal karyawan (ISO: 1 = Senin … 7 = Minggu).
    'count_weekday' => (int) env('STOK_COUNT_WEEKDAY', 7),

    // Opname yang terlewat masih bisa disusulkan sampai sekian hari setelah hari opname.
    'count_grace_days' => (int) env('STOK_COUNT_GRACE_DAYS', 2),

    // Pemakaian & barang masuk boleh dicatat untuk tanggal sampai sekian hari ke belakang.
    'backdate_days' => (int) env('STOK_BACKDATE_DAYS', 1),

];
