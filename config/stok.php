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

    // Pemakaian otomatis dari penjualan POS (1 porsi = 1 satuan stok), dicatat per shift saat rekap
    // dikirim, mulai tanggal ini (Y-m-d). Kosong = fitur mati. Barang ini tidak diinput manual lagi.
    'auto_usage_from' => env('STOK_AUTO_USAGE_FROM'),

    // Nama barang stok => pola nama menu POS (item + varian) yang memakai 1 satuan barang itu.
    'auto_usage' => [
        'Cup' => '/\bcup\b/i',          // "Es Degan - Cup", "Degan Murni Cup" (bukan "Gelas")
        'Cup Teh' => '/\bes teh\b/i',   // "Es Teh Merakyat"
        'Yakult' => '/\byakult\b/i',    // "Es Degan Yakult - Cup", tambahan "Yakult"
        'Madu' => '/\bmadu\b/i',        // tambahan "Madu" (per sachet)
        'Degan Ijo' => '/\bdegan\s+ijo\b/i', // "Degan Ijo Sedang/Besar", dijual utuh: 1 porsi = 1 butir
    ],

    // Barang yang punya kolom "Fisik" di form rekap shift (sebelah Terpakai). Hanya informasi,
    // disimpan di rekap (bookkeeping_entries.physical_info); stok tidak berubah. Beda dengan sisa sistem = peringatan rekap.
    // Degan Ijo tidak di sini: fisiknya lewat "Hitung fisik degan" (mengubah stok).
    'recap_physical_info' => ['Cup', 'Cup Teh', 'Yakult', 'Madu'],

    // Fisik yang WAJIB diisi tiap rekap, berupa sisa slop/pak yang sedang dibuka di meja (bukan total gudang):
    // nama barang => isi 1 slop. Dibanding dengan sisa sistem mod isi slop (sisa 186 → di meja 36).
    'recap_physical_pack' => ['Cup' => 50],

    // Alasan barang rusak/susut di form rekap (barang dengan can_waste).
    'waste_reasons' => ['Busuk/basi', 'Menyusut/berkurang', 'Pecah/tumpah/rusak', 'Lainnya'],

    // Rekap sisa degan (portal PIC: Stok > Rekap Degan, salin ke WhatsApp manual).
    'rekap_degan' => [
        // Kode outlet => label singkat di pesan (urutan = urutan di pesan).
        'outlets' => [
            'keputih' => 'KPTH',
            'merr' => 'MERR',
            'upn' => 'UPN',
            'ketintang' => 'KTT',
            'ngagel' => 'NGL',
        ],
        // Huruf di pesan => [nama di daftar refill, pola nama barang stok].
        'items' => [
            'P' => ['Putih', '/^degan(\s+putih(an)?)?$/i'], // di server namanya "Degan"
            'I' => ['Ijo', '/\bijo\b/i'],
        ],
    ],

];
