<?php

/*
| Modul Kasir (rekap pembukuan per shift).
| Shift & tanggal kerja dihitung server dari jam di outlet_shifts, bukan dari input tablet.
*/

return [

    // Rekap kini diisi karyawan dari HP lewat portal karyawan (/karyawan/rekap).
    // Nyalakan bila tablet outlet (/input, akun role "outlet") masih ingin dipakai sebagai cadangan.
    'tablet_enabled' => (bool) env('KASIR_TABLET_ENABLED', false),

    // Rekap sebuah shift baru bisa dikirim sekian menit sebelum shift selesai (mencegah rekap
    // terkirim pagi-pagi dengan omzet hampir nol yang lalu mengunci shift)...
    'recap_opens_before_end_minutes' => (int) env('KASIR_RECAP_OPENS_BEFORE_END_MINUTES', 60),

    // ...sampai sekian menit setelah shift selesai.
    'recap_grace_minutes' => (int) env('KASIR_RECAP_GRACE_MINUTES', 180),

    // Rekap susulan: shift yang terlewat masih bisa direkap sampai jam ini pada hari setelah shift
    // selesai (mis. shift sore 23:00 → besoknya s/d 12:00). Rekap susulan otomatis ditandai
    // "perlu ditinjau" sehingga belum dihitung gaji sebelum dicek admin. Kosongkan untuk mematikan.
    'late_recap_until' => env('KASIR_LATE_RECAP_UNTIL', '12:00'),

];
