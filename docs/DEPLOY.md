# Panduan Deploy (hosting cPanel)

Panduan operasional untuk memasang dan memperbarui aplikasi di hosting cPanel (produksi saat ini: Rumahweb).
Ringkasan aplikasi ada di [README](../README.md).

## Kebutuhan

Kebutuhan: PHP **8.3+** (produksi: 8.4) dengan ekstensi `intl`, `zip`, `fileinfo`, `pdo_mysql`, `mbstring`, `openssl` (cPanel → *Select PHP Version*), MySQL/MariaDB, SSL (AutoSSL). Tidak butuh Node/npm (tampilan portal memakai `public/css`) atau queue worker.

## Susunan server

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

**Cron (tiap jam, generate jadwal otomatis setelah jendela request ditutup):** jadwal `0 * * * *`, perintah
`/opt/alt/php84/usr/bin/php ~/ops/artisan jadwal:auto-generate > /dev/null 2>&1`.
Perintah dijalankan langsung (bukan `schedule:run`) karena hosting mematikan `proc_open`.

## 1. Siapkan di cPanel

1. *Select PHP Version* → 8.4 (atau 8.3), centang ekstensi di atas.
2. *MySQL Database Wizard* → database `ops` + user `opsapp`, beri **All Privileges**.
3. *Domains* → buat `admin.` dan `tim.` (tanpa "Share document root"). cPanel menaruh document root di dalam `public_html`
   (mis. `public_html/ops/public`); setelah aplikasi terpasang (langkah 3), ganti folder kosong itu dengan symlink:
   `rmdir ~/public_html/ops/public && ln -s ~/ops/public ~/public_html/ops/public`.
   Jangan mengunggah seluruh proyek ke dalam `public_html` — `.env` bisa ikut terbuka.
4. *SSL/TLS* → tab **Status** → centang kedua subdomain → **Run AutoSSL**.

## 2. Hubungkan server ke GitHub & pasang composer (sekali)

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

## 3. Pasang pertama kali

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

## 4. Update berikutnya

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

## Alternatif: paket zip (hosting tanpa Terminal)

`php artisan deploy:package --with-vendor` (setelah `composer install --no-dev --optimize-autoloader`) membuat zip berisi file yang dibutuhkan saja (folder `ops/`). Kelemahannya: ekstrak menimpa tidak menghapus file lama, jadi file yang dihapus dari proyek harus dihapus manual di server. Bila ada Terminal, gunakan cara git di atas.

## Cek setelah deploy

- `https://admin.deganndhul.com/up` dan `https://tim.deganndhul.com/up` → 200; `/.env` → 404.
- `APP_DEBUG=false`, `APP_ENV=production`, `ADMIN_PATH` bukan `Rahasia`, `SESSION_SECURE_COOKIE=true` (situs harus HTTPS).
- Folder `storage` & `bootstrap/cache` bisa ditulis (755).
- Tidak ada peringatan "password/PIN bawaan" di panel admin.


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

### Domain portal per lini (Toko Kopi Tiada Tara = `tiadatara.deganndhul.com`)

1. cPanel → *Domains* → buat `tiadatara.deganndhul.com`, document root = folder `public` aplikasi (sama dengan `tim.`).
2. *SSL/TLS Status* → centang subdomain itu → **Run AutoSSL**.
3. Panel → Master Data → Lini Bisnis → Toko Kopi Tiada Tara → *Domain portal* = `tiadatara.deganndhul.com`.
4. Alamat lama `cafe.deganndhul.com`: ubah document root-nya ke folder kosong sendiri (mis. `cafe-redirect`), lalu
   cPanel → *Redirects* → Permanent (301) ke `https://tiadatara.deganndhul.com/`. Jangan pasang redirect di
   `.htaccess` folder `public` aplikasi (dipakai bersama subdomain lain dan tertimpa saat deploy).
