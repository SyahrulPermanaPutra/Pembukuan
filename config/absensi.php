<?php

/*
| Konfigurasi modul Absensi (geofencing + QR dinamis).
| Alur yang direncanakan:
|   1. Tablet outlet (akun role "outlet") menampilkan QR yang berganti tiap `qr_rotation_seconds`.
|   2. Karyawan login di HP (kode + PIN), scan QR, browser mengirim token + koordinat GPS.
|   3. Server memvalidasi token (DynamicQrToken) dan jarak ke outlet (Geofence),
|      lalu mencatat attendances, dikaitkan dengan schedule_slots hari itu.
*/

return [

    // Radius default bila outlet belum punya geofence_radius_m sendiri.
    'default_radius_m' => (int) env('ABSENSI_DEFAULT_RADIUS_M', 100),

    // Akurasi GPS terburuk yang masih diterima (meter). Lebih buruk = ditandai untuk ditinjau.
    'max_accuracy_m' => (int) env('ABSENSI_MAX_ACCURACY_M', 75),

    // Lama satu QR berlaku sebelum berganti.
    'qr_rotation_seconds' => (int) env('ABSENSI_QR_ROTATION_SECONDS', 30),

    // Jumlah jendela QR sebelumnya yang masih diterima (toleransi jeda scan / jam HP).
    'qr_grace_windows' => (int) env('ABSENSI_QR_GRACE_WINDOWS', 1),

    // Rahasia penandatangan QR. Kosong = diturunkan dari APP_KEY.
    'qr_secret' => env('ABSENSI_QR_SECRET'),

];
