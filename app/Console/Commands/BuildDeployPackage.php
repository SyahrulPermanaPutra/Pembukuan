<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use ZipArchive;

/**
 * Membuat zip berisi HANYA file yang dibutuhkan aplikasi berjalan di hosting (whitelist).
 * Yang tidak ikut: tests, .github, .claude, CLAUDE.md/AGENTS.md, .git, node_modules, .env,
 * database SQLite lokal, log, sesi, cache, dan view ter-compile.
 *
 *   php artisan deploy:package                 # tanpa vendor (server menjalankan composer install)
 *   php artisan deploy:package --with-vendor   # sertakan vendor (hosting tanpa Terminal)
 */
class BuildDeployPackage extends Command
{
    protected $signature = 'deploy:package
        {--with-vendor : Sertakan folder vendor (wajib composer install --no-dev lebih dulu)}
        {--output= : Lokasi file zip (default storage/app/deploy/kasir-aman-<tanggal>.zip)}';

    protected $description = 'Buat zip berisi file yang dibutuhkan untuk diunggah ke hosting';

    /** Folder yang ikut seluruhnya (kecuali pola EXCLUDE). */
    private const DIRECTORIES = ['app', 'bootstrap', 'config', 'database', 'lang', 'public', 'resources/views', 'routes'];

    /** File di root proyek yang ikut. */
    private const FILES = ['artisan', 'composer.json', 'composer.lock', '.env.production.example'];

    /** Folder kosong yang harus ada di server (dibuat dengan .gitignore agar tetap ada). */
    private const SKELETON = [
        'bootstrap/cache', 'storage/app/private', 'storage/app/public', 'storage/framework/cache/data',
        'storage/framework/sessions', 'storage/framework/views', 'storage/logs',
    ];

    /** Pola path (relatif, pemisah "/") yang tidak pernah ikut. */
    private const EXCLUDE = [
        'bootstrap/cache/*.php',     // cache config/route/paket lokal berisi path Windows
        'database/*.sqlite', 'database/*.sqlite-*',
        'public/hot', 'public/storage', 'public/storage/*',
        '*/.DS_Store', '*/Thumbs.db',
    ];

    public function handle(): int
    {
        if (! class_exists(ZipArchive::class)) {
            $this->error('Ekstensi PHP zip belum aktif.');

            return self::FAILURE;
        }

        $withVendor = (bool) $this->option('with-vendor');
        if ($withVendor && ($dev = $this->installedDevPackages()) !== []) {
            $this->error('Folder vendor masih berisi paket dev ('.implode(', ', array_slice($dev, 0, 5)).(count($dev) > 5 ? ', …' : '').').');
            $this->line('Jalankan dulu: composer install --no-dev --optimize-autoloader');
            $this->line('Setelah zip jadi, kembalikan paket dev untuk lokal: composer install');

            return self::FAILURE;
        }

        $output = $this->option('output') ?: storage_path('app/deploy/kasir-aman-'.now()->format('Ymd-His').'.zip');
        if (! is_dir(dirname($output))) {
            mkdir(dirname($output), 0755, true);
        }

        $zip = new ZipArchive;
        if ($zip->open($output, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->error("Tidak bisa membuat {$output}");

            return self::FAILURE;
        }

        $count = 0;
        $prefix = 'kasir-aman/';

        foreach ([...self::DIRECTORIES, ...($withVendor ? ['vendor'] : [])] as $dir) {
            foreach ($this->filesIn($dir) as $relative) {
                $this->add($zip, $prefix.$relative, base_path($relative));
                $count++;
            }
        }

        foreach (self::FILES as $file) {
            if (is_file(base_path($file))) {
                $this->add($zip, $prefix.$file, base_path($file));
                $count++;
            }
        }

        foreach (self::SKELETON as $dir) {
            $this->add($zip, $prefix.$dir.'/.gitignore', contents: "*\n!.gitignore\n");
        }

        $zip->close();

        $this->info("Paket dibuat: {$output}");
        $this->line(sprintf('%d file, %s MB%s', $count, number_format(filesize($output) / 1048576, 1), $withVendor ? ' (termasuk vendor)' : ''));
        $this->newLine();
        $this->line('Di server: ekstrak ke folder home sehingga terbentuk ~/kasir-aman, lalu');
        if (! $withVendor) {
            $this->line('  composer install --no-dev --optimize-autoloader');
        }
        $this->line('  (pertama kali) cp .env.production.example .env  → isi, lalu php artisan key:generate');
        $this->line('  php artisan migrate --force && php artisan db:seed --force');
        $this->line('  php artisan optimize:clear && php artisan optimize && php artisan filament:optimize');

        return self::SUCCESS;
    }

    /**
     * Tambah file dengan izin Unix 644 (zip dari Windows tidak membawa izin, hasil ekstrak jadi 666).
     */
    private function add(ZipArchive $zip, string $name, ?string $path = null, ?string $contents = null): void
    {
        $path !== null ? $zip->addFile($path, $name) : $zip->addFromString($name, (string) $contents);
        $zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, (0100000 | 0644) << 16);
    }

    /**
     * @return iterable<string> path relatif terhadap root proyek, pemisah "/"
     */
    private function filesIn(string $dir): iterable
    {
        $root = base_path($dir);
        if (! is_dir($root)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $relative = str_replace('\\', '/', ltrim(Str::after($file->getPathname(), base_path()), '\\/'));

            if (! $this->isExcluded($relative)) {
                yield $relative;
            }
        }
    }

    private function isExcluded(string $relative): bool
    {
        foreach (self::EXCLUDE as $pattern) {
            if (Str::is($pattern, $relative)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function installedDevPackages(): array
    {
        $installed = base_path('vendor/composer/installed.json');
        if (! is_file($installed)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($installed), true);

        return ($data['dev'] ?? false) ? array_values($data['dev-package-names'] ?? []) : [];
    }
}
