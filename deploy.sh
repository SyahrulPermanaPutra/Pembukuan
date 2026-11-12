#!/usr/bin/env bash
#
# Deploy di server: ambil kode terbaru dari GitHub, lalu perbarui dependensi, database, dan cache.
# Git yang menentukan isi folder, jadi file yang dihapus/diganti nama di repo ikut hilang di server.
#
#   bash ~/ops/deploy.sh             deploy branch main (berhenti bila sudah versi terbaru)
#   bash ~/ops/deploy.sh --force     jalankan ulang semua langkah walau tidak ada commit baru
#   bash ~/ops/deploy.sh --rollback  kembali ke versi sebelum deploy terakhir
#
# Tidak disentuh: .env, isi storage/ (log, sesi, foto absen), backup di ~/backups/<nama folder aplikasi>
# (mis. ~/backups/ops; bisa diganti lewat DEPLOY_BACKUP_DIR).
# Berhenti di langkah pertama yang gagal; aplikasi dibiarkan dalam mode maintenance
# dengan petunjuk perbaikan/rollback.

main() {
    set -Eeuo pipefail

    local app_dir branch backup_dir keep_backups force=0 rollback=0
    app_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
    branch="${DEPLOY_BRANCH:-main}"
    backup_dir="${DEPLOY_BACKUP_DIR:-$HOME/backups/$(basename "$app_dir")}"
    keep_backups="${DEPLOY_KEEP_BACKUPS:-10}"
    case "${1:-}" in
        --force) force=1 ;;
        --rollback) rollback=1 ;;
        "") ;;
        *) fail "Opsi tidak dikenal: $1 (pakai --force atau --rollback)" ;;
    esac

    cd "$app_dir"
    [[ -f .env ]] || fail "File .env tidak ditemukan di $app_dir."
    [[ -d .git ]] || fail "$app_dir belum berupa repo git (lihat README: Deploy dengan git)."

    local old new
    old="$(git rev-parse --verify --quiet HEAD || echo none)"
    if [[ $rollback -eq 1 ]]; then
        new="$(git rev-parse --verify --quiet refs/deploy/previous || true)"
        [[ -n "$new" ]] || fail "Tidak ada versi sebelumnya untuk rollback."
        step "Rollback ke $(git log -1 --format='%h %s' "$new")"
        echo "Catatan: migrasi yang sudah jalan TIDAK dibatalkan otomatis; pulihkan DB dari backup bila perlu."
    else
        step "Mengambil kode terbaru ($branch)"
        git fetch --quiet --depth=1 origin "$branch"
        new="$(git rev-parse FETCH_HEAD)"
    fi
    if [[ "$old" == "$new" && $force -eq 0 ]]; then
        echo "Sudah versi terbaru: $(git log -1 --format='%h %s')"
        exit 0
    fi

    step "Backup database"
    backup_database "$backup_dir" "$keep_backups"

    step "Mode maintenance"
    php artisan down --retry=30 || true
    trap 'on_error "$old"' ERR

    step "Memasang kode $(git log -1 --format='%h %s' "$new")"
    if [[ "$old" != "none" && "$old" != "$new" ]]; then
        git update-ref refs/deploy/previous "$old"   # ref, agar commit lama tidak dibuang git gc
    fi
    git reset --quiet --hard "$new"
    rm -f bootstrap/cache/*.php   # cache lama bisa merujuk class yang sudah dihapus

    step "Dependensi (composer)"
    # Hosting mematikan proc_open: skrip composer dilewati dan dijalankan manual lewat artisan.
    composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts --no-cache
    php artisan package:discover
    php artisan filament:upgrade

    step "Migrasi database"
    php artisan migrate --force

    step "Cache"
    php artisan optimize
    php artisan filament:optimize

    trap - ERR
    php artisan up

    step "Cek"
    local url code
    url="$(php -r 'echo rtrim((require "bootstrap/cache/config.php")["app"]["url"] ?? "", "/");' 2>/dev/null || true)"
    if [[ -n "$url" ]] && command -v curl >/dev/null; then
        code="$(curl -s -o /dev/null -w '%{http_code}' "$url/up" || true)"
        if [[ "$code" == "200" ]]; then
            echo "$url/up -> 200 OK"
        else
            echo "PERINGATAN: $url/up -> $code, cek storage/logs/."
        fi
    fi
    if [[ -n "$(git status --porcelain)" ]]; then
        echo "PERINGATAN: ada file di server yang berbeda dari repo:"
        git status --short
    fi

    echo
    echo "Deploy selesai: $(git log -1 --format='%h %s (%cr)')"
}

backup_database() {
    local dir="$1" keep="$2" stamp connection
    stamp="$(date +%Y%m%d-%H%M%S)"
    mkdir -p "$dir"
    chmod 700 "$dir"

    connection="$(env_value DB_CONNECTION)"
    case "$connection" in
        mysql|mariadb)
            local cnf
            cnf="$(mktemp)"
            chmod 600 "$cnf"
            # Kredensial lewat file sementara (bukan argumen), supaya password tidak terlihat di daftar proses.
            php -r '
                require "vendor/autoload.php";
                $e = Dotenv\Dotenv::createArrayBacked(getcwd())->load();
                $q = fn ($v) => "\"".addcslashes((string) $v, "\\\"")."\"";
                echo "[client]\nuser=".$q($e["DB_USERNAME"] ?? "")."\npassword=".$q($e["DB_PASSWORD"] ?? "")
                    ."\nhost=".$q($e["DB_HOST"] ?? "localhost")."\nport=".($e["DB_PORT"] ?? 3306)."\n";
            ' > "$cnf"
            if ! mysqldump --defaults-extra-file="$cnf" --single-transaction --no-tablespaces \
                "$(env_value DB_DATABASE)" | gzip > "$dir/db-$stamp.sql.gz"; then
                rm -f "$cnf" "$dir/db-$stamp.sql.gz"
                fail "Backup database gagal; deploy dibatalkan sebelum ada perubahan."
            fi
            rm -f "$cnf"
            echo "Tersimpan: $dir/db-$stamp.sql.gz"
            ;;
        sqlite)
            cp "$(env_value DB_DATABASE)" "$dir/db-$stamp.sqlite"
            echo "Tersimpan: $dir/db-$stamp.sqlite"
            ;;
        *)
            echo "Lewati backup (DB_CONNECTION=$connection)."
            ;;
    esac

    # Simpan hanya beberapa backup terbaru.
    ls -1t "$dir"/db-* 2>/dev/null | tail -n +"$((keep + 1))" | xargs -r rm -f
}

# Baca .env lewat phpdotenv agar nilai bertanda kutip ('p@ss$') terbaca persis seperti oleh Laravel.
env_value() {
    php -r 'require "vendor/autoload.php"; echo Dotenv\Dotenv::createArrayBacked(getcwd())->load()[$argv[1]] ?? "";' "$1"
}

on_error() {
    local old="$1"
    echo
    echo "DEPLOY GAGAL. Aplikasi masih dalam mode maintenance."
    echo "  Lihat pesan error di atas dan storage/logs/."
    echo "  Perbaiki lalu jalankan ulang:   bash $(pwd)/deploy.sh --force"
    if [[ "$old" != "none" ]]; then
        echo "  Atau kembali ke versi sebelumnya: bash $(pwd)/deploy.sh --rollback"
        echo "  (bila migrasi sudah jalan, pulihkan DB dari backup terbaru di ${DEPLOY_BACKUP_DIR:-$HOME/backups/$(basename "$(pwd)")}/)"
    fi
}

step() { printf '\n==> %s\n' "$1"; }
fail() { echo "ERROR: $1" >&2; exit 1; }

# Seluruh file dibaca dulu sebelum main() jalan, jadi aman walau deploy.sh ikut diperbarui git di tengah deploy.
main "$@"
exit
