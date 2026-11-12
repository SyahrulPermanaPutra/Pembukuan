# Sistem Outlet Degan Ndhul

Satu aplikasi Laravel untuk operasional outlet:

| Modul | Pengguna | Status |
| --- | --- | --- |
| **Kasir** — rekap pembukuan per shift, petugas konfirmasi PIN | Tablet outlet (`/input`), admin | Berjalan |
| **Jadwal** — request shift, generate jadwal otomatis, KRS, pemetaan tim | Karyawan (`/karyawan`), PIC, admin | Berjalan (port dari aplikasi Flask `jadwal-app`) |
| **Gaji** — upah per shift, bonus omset bertingkat, rekap & slip | Admin, karyawan (lihat slip) | Berjalan |
| **Stok** — pemakaian harian, barang masuk, transfer antar outlet, opname mingguan | Karyawan (`/karyawan/stok`), admin | Berjalan |
| **Absensi** — QR dinamis + geofencing | Karyawan (HP), tablet outlet (layar QR), admin | Fondasi siap (skema, service, config) |

Admin semua modul memakai satu panel Filament di `/{ADMIN_PATH}` (default `/Rahasia`).

## Arsitektur

### Tiga jenis akun, dua guard

| Akun | Tabel | Guard | Login | Akses |
| --- | --- | --- | --- | --- |
| Admin / owner | `users` (role `admin`) | `web` | `/login` username + password | Panel Filament |
| Tablet outlet | `users` (role `outlet`) | `web` | `/login` | Form pembukuan; nanti layar QR absensi |
| Karyawan | `employees` | `employee` | `/karyawan/login` kode + PIN | Portal karyawan; nanti scan absensi |

Login Filament bawaan dimatikan: admin masuk lewat `/login` agar rate limit, `login_logs`, dan idle timeout berlaku sama.

### Master data bersama

- `outlets` — dipakai semua modul: pembukuan, slot shift, dan titik + radius geofence.
- `outlet_shifts` — **acuan tunggal "shift"** untuk semua modul: jadwal (`schedule_slots.outlet_shift_id`), rekap (`bookkeeping_entries.outlet_shift_id`), gaji, dan absensi. Jam boleh melewati tengah malam (mis. 16:00–00:30); tanggal kerja = tanggal shift dimulai.
- `employees` — **satu tabel karyawan** untuk Kasir (nama pengisi pembukuan), Jadwal (request, penempatan, tim, KRS), dan Absensi.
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
│   ├── Payroll/                PayrollCalculator
│   └── Absensi/                DynamicQrToken, Geofence
├── Http/
│   ├── Controllers/Auth/       LoginController (users), EmployeeLoginController (karyawan)
│   ├── Controllers/Kasir/      EntryController
│   ├── Controllers/Karyawan/   portal: request, jadwal, profil, KRS, outlet, jadwal tim (PIC)
│   ├── Requests/{Kasir,Karyawan}/
│   └── Middleware/             EnsureRole, EnsureEmployeeIsActive, EnsureEmployeeIsPic, AdminIdleTimeout, SecurityHeaders
├── Filament/
│   ├── Resources/              Outlet, Employee, User, BookkeepingEntry, RequestPeriod, ShiftChangeRequest,
│   │                           PinChangeRequest, ScheduleNote, BonusTier, log
│   ├── Pages/                  GenerateSchedule, ScheduleOverview, EditScheduleDay, TeamMapping, PayrollSummary
│   └── Widgets/                OverviewStats, ShiftRequestSummary
└── Console/Commands/           ImportLegacyJadwal, RevokeSessions
routes/
├── web.php                     login + "/" (arahkan sesuai akun)
├── kasir.php                   tablet outlet
└── karyawan.php                portal karyawan (absensi nanti ditambahkan di sini)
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
- Tablet outlet (`/input`, akun role *outlet*) dimatikan secara default; `KASIR_TABLET_ENABLED=true` untuk memakainya sebagai cadangan.

- **Kapan rekap dibuka** diatur per shift di panel (*Outlet → Shift → Rekap mulai bisa dikirim*): 30 menit–3 jam sebelum shift selesai, atau *sejak shift mulai*. Kosong = default `KASIR_RECAP_OPENS_BEFORE_END_MINUTES` (60). Batas rekap normal `KASIR_RECAP_GRACE_MINUTES` (180) sesudah selesai.
- Halaman Rekap menampilkan **semua shift beserta statusnya**: *Sudah direkap* (oleh siapa, jam berapa), *Bisa direkap* (sampai jam berapa), *Susulan · ditinjau admin*, *Belum dibuka* (dibuka pukul berapa), dan *Ditutup* (hubungi admin). Hanya *Bisa direkap* dan *Susulan* yang bisa dipilih. Shift hari ini selalu tampil; shift kemarin tampil selama masih bisa disusulkan, baru direkap hari ini, atau baru ditutup.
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

### Pindah data dari aplikasi Flask

```bash
php artisan migrate
php artisan jadwal:import-legacy
```

Koneksi database lama diatur di `.env` (`JADWAL_LEGACY_DB_*`). Outlet dicocokkan dengan kode (`Outlet Keputih` → `keputih`), karyawan dengan kode. Perintah aman dijalankan ulang.
**PIN lama (hash scrypt Werkzeug) tidak bisa dipindahkan** — atur ulang di panel: *Karyawan → Atur PIN*.

## Modul Gaji

Gaji dihitung dari rekap pembukuan (tanpa periode gaji dan tanpa kasbon):

**Total gaji = jumlah shift × upah per shift + bonus omset**

| Komponen | Sumber |
| --- | --- |
| Shift | shift karyawan di rekap pembukuan × upah per shift **yang berlaku pada tanggal shift** (*Rekap Gaji → Atur upah per shift*, dengan tanggal berlaku; default `PAYROLL_SHIFT_RATE` sebelum tarif pertama) |
| Bonus omset | per shift: **satu** tingkat tertinggi di *Bonus Omset* yang tercapai (tidak dijumlah dengan tingkat di bawahnya) oleh **omset bersih** = total transaksi − minus selisih rekap (selisih lebih tidak menambah; mis. 2.150.000 minus 50.000 → 2.100.000); tingkat per outlet mengalahkan tingkat umum; diberikan ke tiap petugas shift |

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

Karyawan absen **masuk** dan **pulang** dari HP (portal → *Absensi*, `/karyawan/absensi`), dengan lokasi HP dan **foto selfie**:

- Absen masuk dibuka `ABSENSI_CHECKIN_OPENS_BEFORE_MINUTES` (60) sebelum shift mulai sampai shift selesai; absen pulang sampai `ABSENSI_CHECKOUT_GRACE_MINUTES` (180) sesudahnya. Terlambat / pulang awal di luar toleransi `ABSENSI_LATE_TOLERANCE_MINUTES` (10) tercatat.
- Lokasi HP dicek terhadap titik & radius outlet; di luar radius, tanpa lokasi, atau tanpa jadwal → tetap tersimpan tetapi ditandai perlu ditinjau.
- **Foto selfie** (`ABSENSI_PHOTO_REQUIRED=true`): tombol *Foto & absen masuk/pulang* membuka kamera depan, foto diperkecil di HP (±1280 px JPEG, ±100–250 KB) lalu langsung terkirim. Server menolak absen tanpa foto atau file bukan gambar (maks. `ABSENSI_PHOTO_MAX_KB`, 4 MB).
- Foto disimpan di disk `ABSENSI_PHOTO_DISK` (default `local` = `storage/app/private`, tidak bisa dibuka dari luar) di `attendance-photos/<tahun>/<bulan>/`. Hanya akun panel (admin / manajer aktif) yang bisa membukanya: kolom *Foto* di *Jadwal → Absensi*, klik untuk ukuran penuh.
- Foto dihapus setelah `ABSENSI_PHOTO_RETENTION_DAYS` (90) hari oleh `php artisan absensi:prune-photos`; data absennya tetap ada. Absen masuk yang dibatalkan lalu diulang tidak meninggalkan foto lama.
- Perkiraan ruang: 30 karyawan × 26 shift × 2 foto × ±200 KB ≈ 300 MB per bulan, jadi ±1 GB dengan masa simpan 90 hari.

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
| Tablet Keputih | `/login` → `keputih` | `Keputih2026` (hanya bila `KASIR_TABLET_ENABLED=true`) |
| Karyawan yang belum punya PIN | `/karyawan/login` → kode (mis. `SGH`) | `135790` |

- Seeder **tidak menimpa** password/PIN akun yang sudah ada, jadi aman dijalankan ulang setiap deploy.
- Selama masih ada password/PIN bawaan, panel admin menampilkan peringatan merah di setiap halaman (beserta daftar akun/kode), dan karyawan melihat pengingat untuk mengajukan PIN baru. Tanda hilang otomatis saat password/PIN diganti (*Akun Login → edit*, *Karyawan → Atur PIN*, atau pengajuan ganti PIN disetujui).
- `SEED_EMPLOYEE_PIN=` (kosong) bila PIN mau diatur admin satu per satu.
- Lupa password owner: set `SEED_RESET_CREDENTIALS=true`, `php artisan config:clear && php artisan db:seed --force`, lalu kembalikan ke `false`. PIN karyawan tidak ikut direset.
Zona waktu aplikasi diambil dari `APP_TIMEZONE` (default `Asia/Jakarta`); jam shift dan tanggal rekap bergantung pada ini.
Bila sesi tablet hilang: `php artisan session:revoke <username> --deactivate` (atau tombol *Putus sesi* di menu Akun Login).

## Alamat terpisah per portal (subdomain)

Lewat `.env`. Portal yang domainnya diisi **hanya bisa dibuka dari domain itu**; yang kosong tetap di `APP_URL`.
Produksi memakai keduanya:

```env
APP_URL=https://admin.deganndhul.com
ADMIN_DOMAIN=admin.deganndhul.com    # panel owner/manajer (+ ADMIN_PATH)
KARYAWAN_DOMAIN=tim.deganndhul.com   # portal karyawan (absen, rekap, jadwal, stok, slip)
SESSION_DOMAIN=null                  # biarkan kosong: sesi tiap subdomain terpisah
```

- Akun admin/manajer hanya bisa login di domain admin; membuka domain karyawan langsung menuju login kode + PIN.
- Arahkan kedua subdomain ke folder `public` aplikasi yang sama, lalu `php artisan optimize`.
- Domain utama `deganndhul.com` (`public_html`) dicadangkan untuk website usaha.

## Rate limit

Semua limiter bernama didefinisikan di `AppServiceProvider` (penyimpanan: cache `database`). Tiap limiter punya penghitung sendiri, dan pengguna yang login dihitung **per akun** (bukan per IP) karena HP/tablet satu outlet sering berbagi IP Wi-Fi.

| Limiter | Dipakai di | Batas |
| --- | --- | --- |
| `login` / `karyawan-login` | POST `/login`, `/karyawan/login` | 30/menit per IP (pesan error di form, bukan halaman 429) |
| — (LoginController) | admin & tablet | 5 gagal per (username, IP) → tahan 5 menit; 20 gagal per username dari IP mana pun → tahan 15 menit |
| — (EmployeePinVerifier) | login karyawan & PIN rekan saat rekap | 5 gagal per (kode, IP) / 15 menit; 10 gagal per kode → akun dikunci 30 menit |
| `karyawan` | seluruh portal karyawan | 120/menit per karyawan |
| `shift-request`, `shift-change`, `recap`, `stock`, `stock-transfer`, `stock-count`, `pin-change`, `kasir-input` | aksi tulis masing-masing | 30, 10, 20, 30, 20, 10, 5, 30 per menit per akun |

Melewati batas aksi → kembali ke halaman sebelumnya dengan pesan "Terlalu banyak permintaan".
Bila situs lewat Cloudflare/proxy, isi `TRUSTED_PROXIES=*` supaya IP asli pengunjung terbaca; tanpa proxy biarkan kosong (kalau diisi, IP bisa dipalsukan lewat header).

## Deploy ke Rumahweb (cPanel)

Kebutuhan: PHP **8.3+** (produksi: 8.4) dengan ekstensi `intl`, `zip`, `fileinfo`, `pdo_mysql`, `mbstring`, `openssl` (cPanel → *Select PHP Version*), MySQL/MariaDB, SSL (AutoSSL). Tidak butuh Node/npm (tampilan portal memakai `public/css`) atau queue worker.

### Susunan server

| Bagian | Nama |
| --- | --- |
| Folder aplikasi | `~/ops` (staging nanti: `~/ops-staging`) |
| Backup database | `~/backups/ops` (otomatis dari `deploy.sh`) |
| Database / user | `<akun>_ops` / `<akun>_opsapp` (staging nanti: `<akun>_ops_stg` / `<akun>_opsstg`) |
| Subdomain | `admin.deganndhul.com`, `tim.deganndhul.com` → `ops/public` (staging nanti: `staging.deganndhul.com` → `ops-staging/public`) |
| Website usaha | `deganndhul.com` → `public_html` (terpisah dari aplikasi) |
| Kunci GitHub | `~/.ssh/ops_deploy`, alias `github-ops` (deploy key hanya-baca) |

Tiap lingkungan (produksi/staging) punya folder, database, user database, dan subdomain sendiri.

**Cron (sekali sehari, menghapus foto absen lama):** cPanel → *Cron Jobs*, jadwal `15 3 * * *`, perintah
`/opt/alt/php84/usr/bin/php ~/ops/artisan absensi:prune-photos > /dev/null 2>&1` (sesuaikan path PHP dengan `which php`).
Perintah dijalankan langsung (bukan `schedule:run`) karena hosting mematikan `proc_open`.

### 1. Siapkan di cPanel

1. *Select PHP Version* → 8.4 (atau 8.3), centang ekstensi di atas.
2. *MySQL Database Wizard* → database `ops` + user `opsapp`, beri **All Privileges**.
3. *Domains* → buat `admin.` dan `tim.` (tanpa "Share document root"). cPanel menaruh document root di dalam `public_html`
   (mis. `public_html/ops/public`); setelah aplikasi terpasang (langkah 3), ganti folder kosong itu dengan symlink:
   `rmdir ~/public_html/ops/public && ln -s ~/ops/public ~/public_html/ops/public`.
   Jangan mengunggah seluruh proyek ke dalam `public_html` — `.env` bisa ikut terbuka.
4. *SSL/TLS* → tab **Status** → centang kedua subdomain → **Run AutoSSL**.

### 2. Hubungkan server ke GitHub & pasang composer (sekali)

Repo privat dibaca server lewat **deploy key** (hanya-baca, satu repo, bisa dicabut kapan saja):

```bash
mkdir -p ~/.ssh ~/backups/ops && chmod 700 ~/.ssh ~/backups ~/backups/ops
ssh-keygen -t ed25519 -f ~/.ssh/ops_deploy -N "" -C "ops@deganndhul"
cat >> ~/.ssh/config <<'CONF'

Host github-ops
  HostName ssh.github.com
  Port 443
  User git
  IdentityFile ~/.ssh/ops_deploy
  IdentitiesOnly yes
CONF
chmod 600 ~/.ssh/config
ssh-keyscan -p 443 ssh.github.com >> ~/.ssh/known_hosts 2>/dev/null
cat ~/.ssh/ops_deploy.pub       # GitHub → repo → Settings → Deploy keys → Add (tanpa write access)
ssh -T github-ops               # "Hi …/Pembukuan! You've successfully authenticated"
```

Bila hosting belum punya composer:

```bash
mkdir -p ~/bin && cd ~/bin && curl -sSLo composer https://getcomposer.org/download/latest-stable/composer.phar \
  && echo "$(curl -sSL https://getcomposer.org/download/latest-stable/composer.phar.sha256)  composer" | sha256sum -c - && chmod +x composer
grep -q 'HOME/bin' ~/.bashrc || echo 'export PATH="$HOME/bin:$PATH"' >> ~/.bashrc; source ~/.bashrc
```

### 3. Pasang pertama kali

Hosting Rumahweb mematikan `proc_open`, jadi skrip Composer dilewati (`--no-scripts`) dan dijalankan lewat artisan.
Server hanya mengambil file yang dibutuhkan (*sparse checkout*): `tests`, `.github`, `README.md`, konfigurasi npm/Vite, dll. tidak ikut.

```bash
cd ~ && git init -b main ops && cd ops
git remote add origin git@github-ops:SyahrulPermanaPutra/Pembukuan.git
git config core.sparseCheckout true
printf '%s\n' '/*' '!/tests/' '!/.github/' '!/phpunit.xml' '!/README.md' '!/.editorconfig' '!/.env.example' \
  '!/package.json' '!/vite.config.js' '!/.npmrc' '!/resources/css/' '!/resources/js/' > .git/info/sparse-checkout
git fetch --depth=1 origin main && git reset --hard FETCH_HEAD
composer install --no-dev --optimize-autoloader --no-cache --no-scripts
php artisan package:discover && php artisan filament:upgrade
cp .env.production.example .env && chmod 600 .env && nano .env   # isi bagian GANTI (password DB di dalam tanda kutip satu)
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force               # akun bawaan; aman diulang
php artisan optimize && php artisan filament:optimize
```

Login `https://admin.deganndhul.com/login` sebagai `owner`, lalu **ganti password owner** dan atur PIN karyawan sampai peringatan merah di panel hilang.

**Pindah dari server lain** (bukan pasang baru): lewati `key:generate` dan `db:seed`. Bawa `.env` lama (lalu ganti `DB_*`, `APP_URL`,
`ADMIN_DOMAIN`, `KARYAWAN_DOMAIN`), impor dump database (`gunzip -c db.sql.gz | mysql -u <user> -p <database>`), salin
`storage/app/private` (foto absen), lalu `php artisan migrate --force && php artisan optimize`. Kunci server lama dulu
(`php artisan down`) sebelum dump terakhir supaya tidak ada data yang tertinggal.

### 4. Update berikutnya

Di laptop: `php artisan test`, commit, `git push`. Di server cukup:

```bash
bash ~/ops/deploy.sh
```

`deploy.sh` menjalankan berurutan dan **berhenti di langkah pertama yang gagal**:
backup database (`~/backups/<nama folder aplikasi>/`, 10 terakhir) → mode maintenance → `git reset --hard` ke commit terbaru → buang `bootstrap/cache/*.php` → composer → `package:discover` + `filament:upgrade` → migrate → optimize → online lagi → cek `/up`.

- Isi folder **persis mengikuti repo**: file yang dihapus/diganti nama di repo ikut hilang di server; file yang diubah langsung di server akan tertimpa (skrip memperingatkan bila ada file asing).
- `.env`, isi `storage/` (log, sesi, foto absen), dan symlink di `public_html` tidak disentuh.
- `--force`: ulangi semua langkah walau tidak ada commit baru.
- `--rollback`: kembali ke versi sebelum deploy terakhir. Migrasi tidak dibatalkan otomatis; pulihkan DB dari backup bila perlu: `gunzip -c ~/backups/ops/db-<waktu>.sql.gz | mysql -u <user> -p <database>`.
- Bila gagal, aplikasi tetap dalam mode maintenance dan skrip menampilkan perintah perbaikan/rollback.
- Setelah mengubah `.env` di server: `php artisan optimize:clear && php artisan optimize`.
- Symlink document root (`~/public_html/ops/public`) dihapus dengan `rm` **tanpa garis miring di akhir** — `rm -rf …/public/` akan menghapus isi folder `public` aplikasi.

### Alternatif: paket zip (hosting tanpa Terminal)

`php artisan deploy:package --with-vendor` (setelah `composer install --no-dev --optimize-autoloader`) membuat zip berisi file yang dibutuhkan saja (folder `ops/`). Kelemahannya: ekstrak menimpa tidak menghapus file lama, jadi file yang dihapus dari proyek harus dihapus manual di server. Bila ada Terminal, gunakan cara git di atas.

### Cek setelah deploy

- `https://admin.deganndhul.com/up` dan `https://tim.deganndhul.com/up` → 200; `/.env` → 404.
- `APP_DEBUG=false`, `APP_ENV=production`, `ADMIN_PATH` bukan `Rahasia`, `SESSION_SECURE_COOKIE=true` (situs harus HTTPS).
- Folder `storage` & `bootstrap/cache` bisa ditulis (755).
- Tidak ada peringatan "password/PIN bawaan" di panel admin.

## Isi repo GitHub

Repo menyimpan **kode sumber** aplikasi, tetapi **tidak** menyimpan: folder `tests`, workflow CI (`.github`), catatan `Claude outputs` (semuanya hanya di komputer developer, jalankan tes secara lokal dengan `php artisan test`), tooling AI lokal (`.claude`, `CLAUDE.md`, `AGENTS.md`, `boost.json` — dibuat ulang dengan `php artisan boost:install`), `.env`, `vendor`, `node_modules`, database SQLite, dan zip deploy. Server mengambil repo lewat git dengan *sparse checkout*, jadi `tests`, `.github`, `README.md`, dan konfigurasi npm/Vite tidak ikut ke hosting.

## Tes

```bash
php artisan test --compact
```
