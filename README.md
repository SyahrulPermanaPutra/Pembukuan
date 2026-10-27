# Sistem Outlet Degan Ndhul

Satu aplikasi Laravel untuk operasional outlet:

| Modul | Pengguna | Status |
| --- | --- | --- |
| **Kasir** — rekap pembukuan per shift dari HP, rekan konfirmasi PIN, cek lokasi | Karyawan (`/karyawan/rekap`), admin | Berjalan |
| **Jadwal** — request shift, generate jadwal otomatis, KRS, pemetaan tim | Karyawan (`/karyawan`), PIC, admin | Berjalan (port dari aplikasi Flask `jadwal-app`) |
| **Gaji** — upah per shift, bonus omset bertingkat, rekap & slip | Admin, karyawan (lihat slip) | Berjalan |
| **Stok** — pemakaian harian, barang masuk, transfer antar outlet, opname mingguan | Karyawan (`/karyawan/stok`), admin | Berjalan |
| **Absensi** — absen masuk & pulang dari HP + geofencing, terlambat/pulang awal | Karyawan (`/karyawan/absensi`), admin | Berjalan |

Admin semua modul memakai satu panel Filament di `/{ADMIN_PATH}` (default `/Rahasia`).

## Arsitektur

### Dua jenis akun, dua guard

| Akun | Tabel | Guard | Login | Akses |
| --- | --- | --- | --- | --- |
| Admin / owner | `users` (role `admin`) | `web` | `/login` username + password | Panel Filament |
| Karyawan | `employees` | `employee` | `/karyawan/login` kode + PIN | Portal karyawan: absensi, rekap, request jadwal, stok (penanggung jawab), slip gaji |

Tidak ada lagi akun tablet outlet: rekap dan absensi selalu dari HP karyawan.

Login Filament bawaan dimatikan: admin masuk lewat `/login` agar rate limit, `login_logs`, dan idle timeout berlaku sama.

### Master data bersama

- `outlets` — dipakai semua modul: pembukuan, slot shift, dan titik + radius geofence.
- `outlet_shifts` — **acuan tunggal "shift"** untuk semua modul: jadwal (`schedule_slots.outlet_shift_id`), rekap (`bookkeeping_entries.outlet_shift_id`), gaji, dan absensi. Jam boleh melewati tengah malam (mis. 16:00–00:30); tanggal kerja = tanggal shift dimulai.
- `employees` — **satu tabel karyawan** untuk Kasir (petugas rekap), Jadwal (request, penempatan, tim, KRS), Absensi, Stok, dan Gaji.
  - Fulltime: `is_fulltime = true` + `outlet_id` (outlet tetap), otomatis mengisi shift outlet itu tiap hari.
  - Parttime: ditempatkan berdasarkan `team_outlet_id` / `secondary_outlet_id` / `is_backup`.

### Struktur kode

Modul dipisah per namespace di dalam folder standar Laravel (tanpa paket modul tambahan):

```
app/
├── Enums/                      UserRole, StandardShift, ShiftFillMode, ScheduleNoteType, VisibilityMode, ...
├── Models/                     model bersama + per modul
├── Casts/DateOnly.php          kolom DATE murni (konsisten MySQL & SQLite)
├── Support/                    IndonesianCalendar, Geo (haversine)
├── Rules/SecurePin.php
├── Services/
│   ├── Auth/                   EmployeePinVerifier (login portal & konfirmasi rekap)
│   ├── Kasir/                  RecapShiftResolver, RecapSubmission
│   ├── Jadwal/                 ScheduleGenerator, ShiftRequestService, ShiftChangeService, SubstituteFinder,
│   │                           TeamPriority, ScheduleMatrix, ScheduleEditor, ScheduleCsvExporter, KrsConflictChecker
│   ├── Payroll/                PayrollCalculator, SalarySummary
│   ├── Stok/                   StockLedger, CountSchedule, Quantity
│   └── Absensi/                AttendanceRecorder, Geofence (juga dipakai cek lokasi rekap)
├── Http/
│   ├── Controllers/Auth/       LoginController (users), EmployeeLoginController (karyawan)
│   ├── Controllers/Karyawan/   portal: absensi, rekap, request, jadwal, stok, slip, profil, KRS, outlet, jadwal tim (PIC)
│   ├── Requests/Karyawan/
│   └── Middleware/             EnsureEmployeeIsActive, EnsureEmployeeIsPic, AdminIdleTimeout, SecurityHeaders
├── Filament/
│   ├── Resources/              Outlet, Employee, User, BookkeepingEntry, RequestPeriod, ShiftChangeRequest,
│   │                           PinChangeRequest, ScheduleNote, BonusTier, log
│   ├── Pages/                  GenerateSchedule, ScheduleOverview, EditScheduleDay, TeamMapping, PayrollSummary
│   └── Widgets/                OverviewStats, ShiftRequestSummary
└── Console/Commands/           ImportBookkeepingCsv, BuildDeployPackage, RevokeSessions
routes/
├── web.php                     login admin + "/" (arahkan sesuai akun) + slip cetak
└── karyawan.php                portal karyawan
```

Navigasi panel dikelompokkan: **Kasir**, **Jadwal**, **Penggajian**, **Master Data**, **Keamanan**.

Semua jejak audit (aksi admin/karyawan dan perubahan pembukuan) ada di satu tabel `audit_logs`; pelaku dikenali dari guard `web` maupun `employee`.

### Alur data antar modul

```
Jadwal (schedule_slots) ──► Rekap kasir (petugas konfirmasi PIN) ──► Gaji (1 petugas = 1 shift dibayar)
                                    │                                   ▲
                                    └── omset & selisih shift ──────────┘ bonus bertingkat
```

- Petugas yang tidak terjadwal tetap boleh merekap, tetapi rekap ditandai **perlu ditinjau** di panel.
- Dashboard admin merangkum rekap hari ini, rekap yang perlu ditinjau, slot kosong, pengajuan yang menunggu, dan login gagal.

## Modul Kasir

Rekap pembukuan per shift **diisi karyawan dari HP masing-masing** lewat portal karyawan (*Rekap Pembukuan*, `/karyawan/rekap`):

- Outlet default = outlet jadwal karyawan hari ini (bisa diganti). Shift & tanggal kerja ditentukan server.
- Karyawan yang login otomatis tercatat sebagai petugas; rekan satu shift mengonfirmasi dengan **kode + PIN** di form yang sama.
- **Lokasi HP** ikut dikirim dan dicek terhadap titik & radius outlet (*Outlet → koordinat/radius*, sama dengan geofence absensi). Di luar radius atau lokasi tidak diizinkan → rekap tetap tersimpan tetapi **ditandai perlu ditinjau** (belum dihitung gaji). Outlet tanpa koordinat tidak dicek.
- Rekap juga ditandai bila ada petugas tidak terjadwal atau rekap susulan. Admin melihat pengirim & jarak di tabel *Pembukuan*.
- Karyawan hanya melihat daftar shift yang tercatat atas namanya, tanpa bisa mengubah rekap.

- Shift yang **sedang dibuka**: mulai `KASIR_RECAP_OPENS_BEFORE_END_MINUTES` (default 60) sebelum jam selesai sampai `KASIR_RECAP_GRACE_MINUTES` (default 180) sesudahnya, agar rekap tidak terkirim pagi-pagi dengan omzet hampir nol.
- **Rekap susulan**: shift yang terlewat (mis. shift sore 23:00 yang lupa direkap) masih bisa direkap sampai `KASIR_LATE_RECAP_UNTIL` (default 12:00) hari berikutnya, tetap tercatat di tanggal shift dimulai, dan otomatis ditandai *perlu ditinjau* (belum dihitung gaji sampai dicek admin). Lewat dari itu, admin mengisi rekap dari panel, dihitung server dari `outlet_shifts`. Shift yang tidak wajib rekap (mis. middle) diatur lewat toggle *Wajib rekap* di konfigurasi shift.
- Rekap pada tanggal yang gajinya sudah ditandai dibayar terkunci (tidak bisa diubah/dihapus).
- Shift yang sudah dipakai jadwal atau rekap tidak bisa dihapus dari konfigurasi outlet.
- 1 rekap per (outlet, tanggal kerja, shift). Kode + PIN rekan memakai rate limit & kunci akun yang sama dengan login portal.

## Modul Jadwal

Alur: admin membuka **Periode Request** → karyawan mengisi request bulanan selama jendela dibuka → admin **Generate Jadwal** → atur **Visibilitas** → karyawan melihat **Jadwal Saya**.

Di luar jendela (atau untuk tanggal yang sudah digenerate / libur dadakan), karyawan **mengajukan perubahan**. Jadwal baru berubah setelah disetujui admin (menu *Pengajuan Perubahan*) atau PIC tim yang sama (portal → *Persetujuan Tim*). Pengganti diusulkan `SubstituteFinder` dengan aturan yang sama dengan generator (free, tidak minta libur, tidak bentrok KRS, sudah dipetakan, prioritas tim) dan bisa diganti approver. Database mencegah satu orang terjadwal dua kali di shift yang sama (`unique(employee_id, date, outlet_shift_id)`).

Urutan generate per tanggal (`ScheduleGenerator`):

1. Request libur melebihi kuota harian ditolak (yang paling akhir mengajukan).
2. Fulltime mengisi shift pagi & sore di outlet tetapnya.
3. Slot sisa diisi parttime yang me-request shift itu: hindari bentrok KRS → tim sendiri → tim sekunder → backup → tim lain → paling sedikit dapat shift.
4. Kekurangan diisi parttime tanpa request, lalu yang libur-nya ditolak kuota.
5. Shift `auto_flex` (Middle) diisi dari karyawan yang masih free.
6. Sisa kosong, request tak terpenuhi, karyawan belum dipetakan → **Catatan Generate**.

Perbedaan dari versi Flask (perbaikan perilaku):

- Libur yang ditolak kuota kini benar-benar bisa ditarik mengisi kekurangan (dulu hanya dicatat). Fulltime yang libur-nya ditolak tetap masuk.
- Request dadakan tidak lagi otomatis memindahkan orang lain; menjadi pengajuan yang harus disetujui.
- Mengubah pilihan memperbarui waktu pengajuan, supaya antrean kuota libur adil.
- Catatan "belum dipetakan" diringkas satu per karyawan per bulan (bukan per hari).
- Satu outlet boleh punya lebih dari satu karyawan fulltime.

Pilihan request karyawan **mengikuti konfigurasi shift outlet** (*Outlet → Shift*): setiap nama shift bermode *Dari request karyawan* di outlet aktif bisa di-request, termasuk shift custom (mis. `malam`). Shift *Otomatis dari karyawan free* (mis. Middle) tidak ditampilkan karena generator mengisinya tanpa melihat request.

## Modul Gaji

Gaji dihitung dari rekap pembukuan (tanpa periode gaji dan tanpa kasbon):

**Total gaji = jumlah shift × upah per shift + bonus omset**

| Komponen | Sumber |
| --- | --- |
| Shift | shift karyawan di rekap pembukuan × upah per shift **yang berlaku pada tanggal shift** (*Rekap Gaji → Atur upah per shift*, dengan tanggal berlaku; default `PAYROLL_SHIFT_RATE` sebelum tarif pertama) |
| Bonus omset | per shift: tingkat tertinggi di *Bonus Omset* yang tercapai oleh **total transaksi** shift, hanya bila **selisih rekap tidak minus**; tingkat per outlet mengalahkan tingkat umum; diberikan ke tiap petugas shift |

- Rekap yang ditandai **perlu ditinjau** (mis. petugas tidak terjadwal) **tidak dihitung** sampai tandanya dimatikan; Rekap Gaji menampilkan jumlahnya.
- **Tandai dibayar** (setelah rentang selesai, tanpa rekap bertanda) menyimpan snapshot per karyawan di `payroll_payments`. Rekap pembukuan di rentang itu **terkunci**, upah baru tidak bisa berlaku mundur ke rentang yang sudah dibayar, dan slip memakai angka snapshot.
- Admin: *Penggajian → Rekap Gaji* (rentang tanggal, slip per karyawan, riwayat pembayaran). Karyawan: portal → *Slip Gaji* (per bulan + daftar gaji yang sudah dibayar).

## Modul Stok

Hanya karyawan dengan role **Penanggung Jawab Stok** (*Stok → Penanggung Jawab Stok*, matriks karyawan × outlet; juga di form Karyawan) yang melihat menu Stok, dan hanya untuk outlet tanggung jawabnya. Portal → *Stok* (outlet default = outlet jadwal hari ini):

- **Pemakaian** & **Barang masuk**: isi jumlah beberapa barang sekaligus (hari ini/kemarin) beserta shift-nya. Pemakaian tidak boleh melebihi stok tercatat. Catatan sendiri hari itu bisa dibatalkan selama belum opname.
- **Transfer**: stok outlet asal berkurang saat dikirim; stok tujuan bertambah setelah penanggung jawab outlet tujuan (bukan pengirimnya) menekan *Konfirmasi diterima*. Pengirim bisa membatalkan selama belum diterima.
- **Opname** (hari Minggu, `STOK_COUNT_WEEKDAY`; bila terlewat bisa disusulkan `STOK_COUNT_GRACE_DAYS` hari, admin juga bisa opname dari panel): hitung fisik semua barang tanpa melihat angka catatan (blind count). Stok disetel ke angka fisik; selisih (fisik − catatan) dicatat dan langsung terlihat.

Admin (*Stok*): **Stok Terkini** (stok per outlet, minimum bisa diedit langsung, badge jumlah stok menipis, tombol *Atur stok* untuk stok awal/koreksi), **Riwayat Stok**, **Transfer Antar Outlet**, **Hasil Opname** (rincian: pemakaian tercatat sejak opname sebelumnya, stok catatan, fisik, selisih, % dari pemakaian, plus petugas yang bertugas dan pemakaian per shift untuk menelusuri selisih; tombol *Opname oleh admin*), **Barang** (master). Dashboard menampilkan stok menipis, outlet yang belum opname, selisih minus opname terakhir, dan transfer yang belum diterima.

## Modul Absensi

Karyawan absen **masuk** dan **pulang** dari HP (portal → *Absensi*, `/karyawan/absensi`):

- Halaman menampilkan shift jadwal hari ini (dan shift semalam yang belum lewat batas pulang). Tanggal kerja = tanggal shift dimulai.
- Absen masuk dibuka `ABSENSI_CHECKIN_OPENS_BEFORE_MINUTES` (60) sebelum shift mulai sampai shift selesai; absen pulang sejak shift mulai (setelah absen masuk) sampai `ABSENSI_CHECKOUT_GRACE_MINUTES` (180) sesudah selesai. 1 masuk + 1 pulang per shift.
- Masuk lewat jam mulai + `ABSENSI_LATE_TOLERANCE_MINUTES` (10) → **terlambat X menit**; pulang sebelum jam selesai − toleransi → **pulang awal X menit**.
- **Lokasi HP** dicek terhadap titik & radius outlet (sama dengan cek lokasi rekap). Di luar radius, lokasi tidak diizinkan, atau akurasi GPS buruk → absen tetap tersimpan tetapi **ditandai perlu ditinjau**. Outlet tanpa koordinat tidak dicek.
- **Tanpa jadwal** (mis. menggantikan teman): bisa absen masuk lewat *Tidak ada di jadwal?* dengan memilih outlet; otomatis ditandai perlu ditinjau.

Admin: *Jadwal → Absensi* (filter outlet/karyawan/tanggal/terlambat/perlu ditinjau, tombol *Tandai sudah ditinjau* tercatat di audit log; badge menu = jumlah yang perlu ditinjau). Dashboard: absen masuk hari ini vs terjadwal, jumlah terlambat.
Absensi belum memengaruhi gaji (gaji tetap dari rekap pembukuan).

## Setup

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
```

Seeder membuat akun dengan nilai **tetap** (bukan acak) dari `config/seed.php` / `.env` `SEED_*`:

| Akun | Login | Password / PIN bawaan |
| --- | --- | --- |
| Owner (admin) | `/login` → `owner` | `DeganNdhul2026` |
| Karyawan yang belum punya PIN | `/karyawan/login` → kode (mis. `SGH`) | `135790` |

- Seeder **tidak menimpa** password/PIN akun yang sudah ada, jadi aman dijalankan ulang setiap deploy.
- Selama masih ada password/PIN bawaan, panel admin menampilkan peringatan merah di setiap halaman (beserta daftar akun/kode), dan karyawan melihat pengingat untuk mengajukan PIN baru. Tanda hilang otomatis saat password/PIN diganti (*Akun Login → edit*, *Karyawan → Atur PIN*, atau pengajuan ganti PIN disetujui).
- `SEED_EMPLOYEE_PIN=` (kosong) bila PIN mau diatur admin satu per satu.
- Lupa password owner: set `SEED_RESET_CREDENTIALS=true`, `php artisan config:clear && php artisan db:seed --force`, lalu kembalikan ke `false`. PIN karyawan tidak ikut direset.
Zona waktu aplikasi diambil dari `APP_TIMEZONE` (default `Asia/Jakarta`); jam shift dan tanggal rekap bergantung pada ini.
Bila perangkat admin hilang: `php artisan session:revoke <username> --deactivate` (atau tombol *Putus sesi* di menu Akun Login).

## Alamat terpisah per portal (subdomain)

Opsional, lewat `.env`. Portal yang domainnya diisi **hanya bisa dibuka dari domain itu**; yang kosong tetap di `APP_URL`.

```env
ADMIN_DOMAIN=admin.contoh.com        # panel owner/admin (+ ADMIN_PATH)
KARYAWAN_DOMAIN=karyawan.contoh.com  # portal karyawan (/karyawan)
SESSION_DOMAIN=null                  # biarkan kosong: sesi tiap subdomain terpisah
```

- Akun admin hanya bisa login di domain admin (bukan di domain portal karyawan).
- Arahkan kedua subdomain (DNS + virtual host / Laragon) ke folder `public` aplikasi yang sama, lalu `php artisan config:clear`.

## Rate limit

Semua limiter bernama didefinisikan di `AppServiceProvider` (penyimpanan: cache `database`). Tiap limiter punya penghitung sendiri, dan pengguna yang login dihitung **per akun** (bukan per IP) karena HP karyawan di satu outlet sering berbagi IP Wi-Fi.

| Limiter | Dipakai di | Batas |
| --- | --- | --- |
| `login` / `karyawan-login` | POST `/login`, `/karyawan/login` | 30/menit per IP (pesan error di form, bukan halaman 429) |
| — (LoginController) | admin | 5 gagal per (username, IP) → tahan 5 menit; 20 gagal per username dari IP mana pun → tahan 15 menit |
| — (EmployeePinVerifier) | login karyawan & PIN rekan saat rekap | 5 gagal per (kode, IP) / 15 menit; 10 gagal per kode → akun dikunci 30 menit |
| `karyawan` | seluruh portal karyawan | 120/menit per karyawan |
| `shift-request`, `shift-change`, `recap`, `attendance`, `stock`, `stock-transfer`, `stock-count`, `pin-change` | aksi tulis masing-masing | 30, 10, 20, 10, 30, 20, 10, 5 per menit per akun |

Melewati batas aksi → kembali ke halaman sebelumnya dengan pesan "Terlalu banyak permintaan".
Bila situs lewat Cloudflare/proxy, isi `TRUSTED_PROXIES=*` supaya IP asli pengunjung terbaca; tanpa proxy biarkan kosong (kalau diisi, IP bisa dipalsukan lewat header).

## Deploy ke Rumahweb (cPanel)

Kebutuhan: PHP **8.3+** dengan ekstensi `intl`, `zip`, `fileinfo`, `pdo_mysql`, `mbstring`, `openssl` (cPanel → *Select PHP Version*), MySQL/MariaDB, SSL (AutoSSL). Tidak butuh Node/npm (tampilan portal memakai `public/css`), queue worker, atau cron.

### 1. Siapkan di cPanel

1. *Select PHP Version* → 8.3 (atau 8.4), centang ekstensi di atas.
2. *MySQL Database Wizard* → buat database + user, beri **All Privileges**.
3. Domain: arahkan **document root ke folder `public`** aplikasi. Cara paling bersih: buat subdomain (mis. `ops.domain.com`) di *Domains* dengan document root `kasir-aman/public`. Untuk domain utama (`public_html`), lewat Terminal: `mv public_html public_html_lama && ln -s ~/kasir-aman/public public_html`.
   Jangan mengunggah seluruh proyek ke dalam `public_html` — `.env` bisa ikut terbuka.

### 2. Buat paket di laptop (hanya file yang dibutuhkan)

```bash
php artisan deploy:package                # → storage/app/deploy/kasir-aman-<tanggal>.zip
```

Isi zip berasal dari whitelist: `app`, `bootstrap`, `config`, `database`, `public` (termasuk aset Filament), `resources/views`, `routes`, kerangka `storage`, `artisan`, `composer.json/lock`, `.env.production.example`.
**Tidak ikut:** `tests`, `.github`, `.claude`, `CLAUDE.md`/`AGENTS.md`, `.git`, `node_modules`, `.env`, database SQLite lokal, log, cache, dan `bootstrap/cache/*.php` (berisi path Windows).

### 3. Pasang di server (Terminal cPanel / SSH port 2223)

Hosting Rumahweb mematikan `proc_open`, jadi skrip otomatis Composer dilewati (`--no-scripts`) dan dijalankan manual.
Unggah zip lewat File Manager ke folder home (bukan `public_html`), lalu:

```bash
cd ~ && unzip -o kasir-aman-*.zip && rm -f kasir-aman-*.zip
cd ~/kasir-aman
composer install --no-dev --optimize-autoloader --no-cache --no-scripts
php artisan package:discover && php artisan filament:upgrade
cp .env.production.example .env && nano .env   # isi bagian GANTI (password DB di dalam tanda kutip satu)
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force               # akun bawaan; aman diulang
php artisan optimize && php artisan filament:optimize
```

Login `https://domain/login` sebagai `owner`, lalu **ganti password owner** dan atur PIN karyawan sampai peringatan merah di panel hilang.

### 4. Update berikutnya

Di laptop: commit & push, lalu `php artisan deploy:package`. Unggah zip ke folder home server, lalu:

```bash
cd ~/kasir-aman
mysqldump nexq4385_kasir > ~/backup-kasir-$(date +%Y%m%d-%H%M).sql   # cadangan DB (kredensial dari ~/.my.cnf atau tambah -u ... -p)
php artisan down
cd ~ && unzip -o kasir-aman-*.zip && rm -f kasir-aman-*.zip && cd ~/kasir-aman
rm -f bootstrap/cache/*.php                                          # buang cache lama sebelum aplikasi dimuat
composer install --no-dev --optimize-autoloader --no-cache --no-scripts
php artisan package:discover && php artisan filament:upgrade
php artisan migrate --force
php artisan optimize && php artisan filament:optimize
php artisan up
```

- `.env`, isi `storage` (log, sesi), dan symlink `public_html/kasir-aman` tidak tersentuh karena tidak ada di zip.
- File yang dihapus dari proyek tidak ikut terhapus di server saat ekstrak menimpa; hapus manual bila perlu.
- Bila ada error setelah update: lihat `storage/logs/laravel-<tanggal>.log`; kembalikan database dari backup dengan `mysql nexq4385_kasir < ~/backup-kasir-....sql`.
- Setelah mengubah `.env` di server selalu jalankan `php artisan optimize:clear && php artisan optimize` (config ter-cache tidak membaca `.env`).

### Paket hosting tanpa Terminal

Di Laragon: `composer install --no-dev --optimize-autoloader`, lalu `php artisan deploy:package --with-vendor` (perintah menolak bila vendor masih berisi paket dev), lalu `composer install` lagi untuk mengembalikan paket dev lokal. Unggah & ekstrak zip, buat `.env` di File Manager. Jalankan `migrate --force` dan `db:seed --force` sekali lewat *Cron Jobs* (`php ~/kasir-aman/artisan migrate --force`), lalu hapus cron-nya.

### Cek setelah deploy

- `https://domain/up` → 200; `https://domain/.env` → 404.
- `APP_DEBUG=false`, `APP_ENV=production`, `ADMIN_PATH` bukan `Rahasia`, `SESSION_SECURE_COOKIE=true` (situs harus HTTPS).
- Folder `storage` & `bootstrap/cache` bisa ditulis (755).
- Tidak ada peringatan "password/PIN bawaan" di panel admin.

## Isi repo GitHub

Repo menyimpan **kode sumber** (termasuk `tests` dan workflow `.github/workflows/ci.yml` yang menjalankan tes setiap push ke `main`), tetapi **tidak** menyimpan: tooling AI lokal (`.claude`, `CLAUDE.md`, `AGENTS.md`, `boost.json` — dibuat ulang dengan `php artisan boost:install`), `.env`, `vendor`, `node_modules`, database SQLite, dan zip deploy. Hosting tidak pernah menerima isi repo apa adanya — selalu lewat `deploy:package`.

## Tes

```bash
php artisan test --compact
```
