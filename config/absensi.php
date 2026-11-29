<?php

/*
| Modul Absensi: karyawan absen masuk & pulang dari HP (portal /karyawan/absensi).
| Posisi HP dicek terhadap titik + radius outlet (Outlet → koordinat & radius). Lokasi HP wajib (absen tanpa
| lokasi ditolak). Absen di luar radius atau tanpa jadwal tetap tersimpan tetapi ditandai untuk ditinjau admin.
| Radius & akurasi ini juga dipakai cek lokasi saat rekap pembukuan.
*/

return [

    // Radius default bila outlet belum punya geofence_radius_m sendiri.
    'default_radius_m' => (int) env('ABSENSI_DEFAULT_RADIUS_M', 100),

    // Akurasi GPS terburuk yang masih diterima (meter). Lebih buruk = ditandai untuk ditinjau.
    'max_accuracy_m' => (int) env('ABSENSI_MAX_ACCURACY_M', 75),

    // Absen masuk dibuka sekian menit sebelum shift mulai, sampai shift selesai.
    'check_in_opens_before_minutes' => (int) env('ABSENSI_CHECKIN_OPENS_BEFORE_MINUTES', 60),

    // Masuk lewat dari jam mulai + toleransi = terlambat (0 = telat dihitung sejak menit pertama, dasar potongan telat).
    'late_tolerance_minutes' => (int) env('ABSENSI_LATE_TOLERANCE_MINUTES', 0),

    // Pulang sebelum jam selesai − toleransi = pulang awal.
    'early_tolerance_minutes' => (int) env('ABSENSI_EARLY_TOLERANCE_MINUTES', 10),

    // Absen pulang masih bisa sampai sekian menit setelah shift selesai.
    'check_out_grace_minutes' => (int) env('ABSENSI_CHECKOUT_GRACE_MINUTES', 180),

    // Absen pulang kurang dari sekian menit setelah absen masuk = ditandai untuk ditinjau.
    'min_work_minutes' => (int) env('ABSENSI_MIN_WORK_MINUTES', 30),

    // Shift yang jamnya bentrok lebih dari sekian menit dengan shift yang sudah diabsen tidak bisa diabsen
    // (Pagi 08:30–16:00 → Sore 15:30–23:00 bentrok 30 menit: masih boleh).
    'max_shift_overlap_minutes' => (int) env('ABSENSI_MAX_SHIFT_OVERLAP_MINUTES', 60),

    // Absen masuk bisa dibatalkan karyawan sendiri dalam sekian menit (salah pilih outlet).
    'cancel_window_minutes' => (int) env('ABSENSI_CANCEL_WINDOW_MINUTES', 10),

    // Foto selfie wajib saat absen masuk & pulang. Foto diperkecil di HP (±1280 px, JPEG) sebelum dikirim.
    'photo_required' => (bool) env('ABSENSI_PHOTO_REQUIRED', true),

    // Disk penyimpanan foto: "local" = storage/app/private (tidak bisa dibuka publik). Bisa diganti disk s3/R2.
    'photo_disk' => env('ABSENSI_PHOTO_DISK', 'local'),

    // Ukuran maksimum foto yang diterima server (KB), untuk HP yang tidak bisa memperkecil foto.
    'photo_max_kb' => (int) env('ABSENSI_PHOTO_MAX_KB', 4096),

    // Foto dihapus otomatis setelah sekian hari (perintah absensi:prune-photos); data absennya tetap ada.
    'photo_retention_days' => (int) env('ABSENSI_PHOTO_RETENTION_DAYS', 90),

];
