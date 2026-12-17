# Kasir Aman: Platform Manajemen Operasional Multi Lini Bisnis

Aplikasi web untuk menjalankan **operasional harian usaha F&B dengan banyak outlet dan lebih dari satu lini bisnis**
dalam satu sistem: jadwal kerja, absensi, rekap kas per shift, stok, sampai penggajian.

Dipakai di produksi oleh **Degan Ndhul** (minuman kelapa muda, beberapa outlet di Surabaya) dan sedang diuji coba untuk
dua lini kafe: **Toko Kopi Tiada Tara** dan **Rubana**. Aplikasi ini menggantikan kumpulan spreadsheet dan aplikasi jadwal lama
yang terpisah-pisah.

> **Laravel 13 · Filament 5 · PHP 8.3+ · MySQL** · ±21.000 baris PHP di `app/` · 42 model

---

## Masalah yang diselesaikan

Usaha dengan banyak outlet dan karyawan paruh waktu (sebagian besar mahasiswa) punya pekerjaan administrasi yang berulang dan rawan salah:

| Sebelumnya | Dengan Kasir Aman |
| --- | --- |
| Jadwal disusun manual dari chat & spreadsheet | Karyawan request shift sendiri, jadwal **digenerate otomatis** dengan kuota libur dan jadwal kuliah (KRS) |
| Rekap kas shift ditulis di kertas / grup chat | Rekap dikirim dari HP, **total transaksi diambil langsung dari POS**, rekan shift konfirmasi dengan PIN |
| Absen sulit diverifikasi | Absen dengan **GPS geofence + foto selfie**, keterlambatan dihitung otomatis |
| Gaji dihitung ulang tiap bulan | Gaji = shift × tarif + bonus omset + tunjangan − potongan, **langsung dari rekap & absen**, slip siap cetak |
| Stok diketahui saat sudah habis | Buku stok per outlet, pemakaian per shift (sebagian otomatis dari penjualan POS), transfer & opname |
| Tiap lini bisnis butuh alat sendiri | **Satu aplikasi, banyak lini bisnis**: data, karyawan, dan portal dipisah per lini |

---

## Konsep utama: lini bisnis

Satu instalasi dan satu database melayani beberapa lini bisnis dengan aturan kerja yang berbeda:

- **Panel admin**: setelah login, admin/manajer memilih lini bisnis. Semua data (karyawan, outlet, rekap, absensi, jadwal, gaji, stok, dashboard)
  otomatis tersaring ke lini itu. Pindah lini cukup dari tombol di topbar.
- **Portal karyawan per lini**: tiap lini bisa punya subdomain portal sendiri. Karyawan antar-lini terpisah penuh.
- **Aturan per lini**: lini Degan Ndhul memakai jadwal berbasis tim outlet dan absen masuk saja. Lini kafe memakai jadwal berbasis
  **stasiun** (Bar, CS & Server, Kitchen), kode shift kafe (OP, M1–M4, CL, Split, ...), lembur per slot, dan absen masuk + pulang.
- **Data global** yang dipakai bersama: aturan potongan telat, akun login, dan log keamanan. Master barang stok dipisah per lini.

---

## Modul

### 1. Rekap pembukuan (kasir)
- Karyawan mengirim rekap kas **dari HP** di akhir shift. Rekan satu shift dipilih dari daftar dan masing-masing mengonfirmasi dengan **PIN sendiri**.
- **Total transaksi dan penjualan GoFood/GrabFood/ShopeeFood diambil otomatis dari POS** (XenPOS). Karyawan hanya mengisi cash, QRIS, dan transfer.
  Selisih kas dihitung server.
- Jendela rekap mengikuti jam shift. Rekap terlambat masih bisa dikirim sebagai *susulan* tetapi ditandai.
- Data mencurigakan **tidak ditolak, tetapi ditandai untuk ditinjau** (petugas tidak terjadwal, di luar radius outlet, POS gagal, shift POS belum ditutup,
  QRIS kosong padahal POS mencatat QRIS). Rekap bertanda tidak masuk gaji sampai ditinjau.
- Manajer melakukan **krosscek per bagian** (transaksi, tiap penerimaan, petugas) dan memberi komentar. Gaji tidak bisa ditandai dibayar
  sebelum semua rekap di rentang itu dicek.

### 2. Jadwal
- Admin membuka periode request bulanan. Karyawan mengisi kalender shift/libur. **Kuota libur harian** ditegakkan saat request disimpan (siapa cepat dia dapat).
- Setelah periode ditutup, cron menjalankan **generator jadwal**:
  karyawan fulltime → parttime yang request (prioritas: tidak bentrok jadwal kuliah → tim sendiri → tim sekunder → tim lain → paling sedikit shift)
  → parttime tanpa request → shift fleksibel. Kekurangan dicatat sebagai catatan untuk admin.
- Hasil generate disembunyikan dulu, admin meninjau & mengedit, lalu mempublikasikan.
- Di luar periode, karyawan mengajukan perubahan. Admin menyetujui dengan usulan pengganti otomatis.

### 3. Absensi
- Absen per shift dari HP dengan **lokasi GPS wajib** (geofence titik + radius outlet) dan **foto selfie** (disimpan privat, dihapus otomatis setelah masa simpan).
- Menit terlambat / pulang awal dihitung otomatis. Absen di luar radius, akurasi GPS buruk, atau tanpa jadwal tetap tersimpan tetapi ditandai.
- Admin meninjau, mengoreksi jam (jam asli tetap tersimpan), atau memindahkan karyawan ke outlet/shift lain.
- **Lembur dadakan** (lini kafe): saat absen pulang karyawan mencentang "Saya lembur", memilih siapa yang menyuruh, dan menulis alasan.
  Menit lembur dihitung dari jam pulang dikurangi jam selesai shift. Owner menyetujui (menit boleh dikurangi) atau menolak.

### 4. Penggajian
- Periode gaji mengikuti tanggal tutup buku (default tanggal 28).
- Komponen: **shift × tarif yang berlaku pada tanggal itu**, **bonus omset bertingkat** per shift (berdasarkan omset bersih, tingkat outlet mengalahkan tingkat umum),
  gaji bulanan, uang makan, tunjangan PIC & tunjangan tetap, **lembur yang disetujui owner** (menit × upah lembur per jam),
  **potongan telat bertingkat**, serta bonus/potongan manual. Gaji tidak bisa ditandai dibayar selama masih ada lembur yang menunggu persetujuan.
- **Tandai dibayar** per lini bisnis menyimpan *snapshot* per karyawan dan mengunci rekap di rentang itu, sehingga slip lama tidak berubah walau aturan berubah.
- Karyawan melihat slip sendiri di portal. Slip cetak tersedia untuk admin dan karyawan pemiliknya.

### 5. Stok
- Semua perubahan stok lewat satu **buku stok (ledger)** dengan row lock: barang masuk, pemakaian, transfer, opname, penyesuaian.
- **Pemakaian per shift** diisi petugas di form rekap. Barang tertentu (cup, cup teh, yakult, madu, degan ijo) **dicatat otomatis dari penjualan
  shift POS** saat rekap dikirim.
- Penanggung jawab stok per outlet mencatat barang masuk, transfer antar outlet (stok tujuan bertambah setelah dikonfirmasi penerima), dan **opname mingguan**.
- Hitung fisik harian untuk barang tertentu (degan) dan kolom fisik di rekap sebagai pembanding sisa sistem.
- **Stok stasiun** (lini kafe): karyawan stasiun meminta barang ke gudang dari portal, staf gudang menyerahkan (jumlah boleh diubah;
  status Diterima / Diterima Sebagian / Kosong), dan stok gudang berkurang sebanyak yang diberikan.
  Barang rusak/terbuang dilaporkan dengan alasan dan foto wajib, lalu mengurangi saldo stasiun.

### Lainnya
- **Keamanan akun**: login karyawan dengan kode + PIN (minimal 6 digit, penguncian saat percobaan gagal, ganti PIN lewat persetujuan admin),
  peringatan selama kredensial bawaan belum diganti, log login, dan **audit log** semua aksi admin & karyawan.
- **Akses manajer granular**: admin memilih halaman dan lini bisnis yang boleh diakses tiap manajer. Manajer bisa mengubah data di sana, kecuali pembukuan (hanya krosscek), akun login, dan pengaturan gaji yang berlaku ke semua lini.
- **Website publik** (opsional) berisi daftar outlet, jam buka, dan status buka/tutup yang dikelola dari panel.

---

## Pengguna

| Peran | Akses |
| --- | --- |
| **Owner / Admin** | Panel admin penuh untuk semua lini |
| **Manajer** | Ubah data di halaman & lini yang diizinkan; pembukuan hanya krosscek; akun login hanya lihat |
| **Karyawan** | Portal mobile: absen, rekap, request & lihat jadwal, KRS, slip gaji |
| **Penanggung jawab stok** | Karyawan dengan menu Stok untuk outlet tanggung jawabnya |

---

## Alur data antar modul

```mermaid
flowchart LR
    R[Request shift<br/>karyawan] --> G[Generator jadwal]
    G --> J[Jadwal<br/>schedule_slots]
    J --> A[Absensi<br/>GPS + selfie]
    J --> K[Rekap kas shift]
    POS[(POS XenPOS)] -->|transaksi, online food,<br/>penjualan per menu| K
    K -->|pemakaian per shift| S[Buku stok]
    K -->|shift & omset| P[Penggajian]
    A -->|menit terlambat| P
    P --> SL[Slip gaji<br/>+ snapshot]
```

Acuan "shift" tunggal untuk semua modul adalah `outlet_shifts` per outlet. Tanggal kerja = tanggal shift **dimulai**, jadi shift yang melewati tengah malam tetap konsisten.

---

## Arsitektur & keputusan teknis

- **Service layer per domain** (`app/Services/{Kasir,Jadwal,Absensi,Payroll,Stok,Auth}`). Controller dan halaman Filament tetap tipis.
  Aturan bisnis ditulis di service dan didokumentasikan di docblock.
- **Dua guard autentikasi**: `web` (admin/manajer, username + password) dan `employee` (karyawan, kode + PIN). Login bawaan Filament dimatikan
  supaya rate limit, log login, dan idle timeout seragam.
- **Scoping lini bisnis** lewat sesi panel (`PanelLine`). Resource yang terikat lini menyaring query-nya, dan record di luar lini menghasilkan 404.
- **Ledger pattern untuk stok** (`StockLedger` satu-satunya pintu perubahan stok, dengan row lock dan jejak per shift).
- **Flag, jangan blokir**: data operasional yang janggal tetap disimpan dengan alasan tanda, supaya pekerjaan di lapangan tidak terhenti dan admin tetap bisa menelusuri.
- **Snapshot & penguncian** saat gaji dibayar, sehingga perubahan tarif atau aturan tidak mengubah slip yang sudah dibayar.
- **Integrasi POS tanpa API publik**: klien XenPOS dengan cache token, login ulang otomatis, dan pencocokan shift POS ke shift outlet.
  Kegagalan POS ditangani dengan aman (angka manual dipakai lalu ditandai).
- **Rate limit per akun** (bukan per IP, karena HP satu outlet berbagi Wi-Fi), security headers, foto absen di disk privat,
  ekspor CSV aman dari formula injection.
- **Portal tanpa build step**: Blade + CSS biasa, mobile-first, ringan untuk HP karyawan. Panel admin memakai Filament.

### Struktur kode

```
app/
├── Services/
│   ├── Kasir/      RecapSubmission, RecapShiftResolver, BookkeepingCrossCheck, XenPosClient, PosSales, PosOpenShifts
│   ├── Jadwal/     ScheduleGenerator, StationScheduleGenerator, ShiftRequestService, LeaveQuota, TeamPriority,
│   │               ShiftChangeService, SubstituteFinder, ScheduleMatrix, ScheduleEditor, ScheduleCsvExporter, KrsConflictChecker
│   ├── Absensi/    AttendanceRecorder, AttendanceReview, Geofence, OvertimeReview, RecapAttendance
│   ├── Payroll/    PayrollCalculator, PayrollPeriod, SalarySummary
│   ├── Stok/       StockLedger, AutoUsage, CountSchedule, DeganDailyRecap, StationStock, StationSupply, StationLoss, Quantity
│   ├── Website/    OutletDirectory, OpeningHours
│   └── Auth/       EmployeePinVerifier
├── Filament/       panel admin: Resources, Pages (jadwal, pemetaan tim, rekap gaji, permintaan stok, perbaikan shift POS, pilih lini), Widgets
├── Http/           portal karyawan (Controllers/Karyawan, Requests), login, middleware keamanan
├── Models/ Enums/ Policies/ Support/ Observers/
└── Console/        jadwal:auto-generate, absensi:prune-photos, deploy:package, session:revoke, stok:koreksi-degan-pagi
database/seeders/   DatabaseSeeder (akun & data awal produksi), DemoSeeder (data dummy lokal), seeder per lini
routes/
├── web.php         login, website publik, foto absen & barang rusak, slip cetak
└── karyawan.php    portal karyawan
```

---

## Menjalankan secara lokal

Kebutuhan: PHP 8.3+ (ekstensi `intl`, `zip`, `fileinfo`, `pdo_mysql`), Composer, MySQL/MariaDB. Tidak butuh Node/npm.

```bash
git clone https://github.com/SyahrulPermanaPutra/Pembukuan.git kasir-aman && cd kasir-aman
composer install
cp .env.example .env && php artisan key:generate
# buat database MySQL kosong (default: kasir_aman), sesuaikan DB_* di .env
php artisan migrate:fresh --seed --seeder=DemoSeeder
php artisan serve
```

`DemoSeeder` mengisi **data dummy** dengan susunan yang sama seperti produksi:

| Lini bisnis | Isi |
| --- | --- |
| Degan Ndhul | 5 outlet + shift Pagi/Sore (Merr juga Middle), 26 karyawan berkode (SHR, SGH, …), master barang stok |
| Toko Kopi Tiada Tara (`cafe`) | Outlet `tiada-tara`, stasiun Bar / CS & Server / Kitchen, 10 kode shift kafe (OP, M1–M4, CL, …), 12 karyawan dummy `TT901`–`TT912`, master barang kafe |
| Rubana (`rubana`) | Outlet `rubana`, stasiun & kode shift yang sama, 12 karyawan dummy `RB901`–`RB912` |

Login setelah seed (nilai dari `SEED_*` di `.env`):

- **Panel admin**: `http://localhost:8000/login`, username `owner`, password `SEED_ADMIN_PASSWORD`. Panel ada di path `ADMIN_PATH`.
- **Portal karyawan**: `http://localhost:8000/karyawan/login`, kode karyawan (mis. `SHR`, `TT901`, `RB901`) dan PIN `SEED_EMPLOYEE_PIN`.
- Selama password/PIN bawaan belum diganti, panel menampilkan peringatan. Ini normal di lokal.

Catatan:

- Data dummy hanya berisi data master. Rekap, absensi, jadwal, gaji, dan stok dibuat sendiri lewat aplikasi.
  Data asli produksi (berisi data karyawan) **tidak** dibagikan lewat repo.
- Kosongkan `ADMIN_DOMAIN`, `KARYAWAN_DOMAIN`, dan domain portal di menu Lini Bisnis saat di lokal, supaya semua portal bisa dibuka dari `APP_URL`.
- Kosongkan `XENPOS_*` dan `STOK_AUTO_USAGE_FROM`: tanpa akun POS, rekap diisi manual dan pemakaian stok otomatis mati.
- Kebutuhan orang per shift kafe masih 0, jadi generator belum membuat slot. Atur dulu di panel (Outlet → tab Shift).
- Zona waktu dari `APP_TIMEZONE` (default `Asia/Jakarta`). Jam shift dan tanggal kerja bergantung pada ini.
- Seeder lain di `database/seeders` (`CafeTiadaTaraSeeder`, `RubanaSeeder`, `RubanaRequestSeeder`, `CafeTiadaTaraStockHistorySeeder`,
  `DeganOutletInfoSeeder`, …) memuat data asli dan hanya untuk server produksi. Jangan dipakai di lokal.
- Jangan jalankan `DemoSeeder` atau `migrate:fresh` di server produksi. Di produksi, `deploy.sh` cukup menjalankan `migrate`.

### Konfigurasi penting (`.env`)

| Variabel | Fungsi |
| --- | --- |
| `ADMIN_PATH`, `ADMIN_DOMAIN`, `KARYAWAN_DOMAIN` | Alamat panel & portal (bisa dipisah per subdomain) |
| `XENPOS_EMAIL`, `XENPOS_PASSWORD`, `XENPOS_BUSINESS_ID` | Integrasi POS. Kosong = rekap diisi manual |
| `STOK_AUTO_USAGE_FROM` | Tanggal mulai pemakaian stok otomatis dari POS. Kosong = mati |
| `KASIR_*`, `ABSENSI_*`, `PAYROLL_*`, `STOK_*` | Jendela rekap, radius & foto absen, tarif & tutup buku, hari opname |
| `WEBSITE_ENABLED` | Website publik di alamat utama |

### Tugas terjadwal

| Perintah | Jadwal | Fungsi |
| --- | --- | --- |
| `jadwal:auto-generate` | tiap jam | Generate jadwal bulan yang periode request-nya sudah ditutup |
| `absensi:prune-photos` | harian 03:15 | Hapus foto absen yang melewati masa simpan |

---

## Deploy

Produksi berjalan di hosting cPanel dengan subdomain terpisah untuk panel admin dan portal karyawan. Pembaruan dijalankan dengan satu perintah:

```bash
bash ~/ops/deploy.sh            # backup DB → maintenance → git pull → composer → migrate → optimize → online → cek /up
bash ~/ops/deploy.sh --rollback # kembali ke versi sebelumnya
```

Panduan lengkap (susunan server, deploy key GitHub, pemasangan pertama, subdomain, cron, checklist keamanan): **[docs/DEPLOY.md](docs/DEPLOY.md)**.

---

## Rencana pengembangan

- Penggajian lini kafe, termasuk upah lembur dari jadwal
- Integrasi POS untuk lini kafe (ESB) dan outlet kafe berikutnya
- Rekap sisa stok otomatis harian via WhatsApp Cloud API
- Pengajuan kasbon (bon) karyawan dengan persetujuan dan notifikasi

---

Dibuat dan dikelola oleh **Syahrul Permana Putra**.
