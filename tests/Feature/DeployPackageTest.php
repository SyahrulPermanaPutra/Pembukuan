<?php

namespace Tests\Feature;

use Tests\TestCase;
use ZipArchive;

class DeployPackageTest extends TestCase
{
    public function test_package_contains_only_runtime_files(): void
    {
        $output = sys_get_temp_dir().'/kasir-aman-test-'.uniqid().'.zip';

        $this->artisan('deploy:package', ['--output' => $output])->assertSuccessful();

        $zip = new ZipArchive;
        $zip->open($output);
        $names = collect(range(0, $zip->numFiles - 1))->map(fn (int $i) => $zip->getNameIndex($i));
        $zip->getExternalAttributesName('kasir-aman/artisan', $opsys, $attr);
        $zip->close();
        unlink($output);

        foreach (['app/Providers/AppServiceProvider.php', 'routes/web.php', 'config/app.php', 'public/index.php',
            'database/seeders/DatabaseSeeder.php', 'resources/views/layouts/karyawan.blade.php', 'artisan',
            'composer.lock', 'storage/logs/.gitignore', 'bootstrap/cache/.gitignore'] as $required) {
            $this->assertContains("kasir-aman/{$required}", $names, "{$required} harus ikut");
        }

        $this->assertSame(ZipArchive::OPSYS_UNIX, $opsys);
        $this->assertSame(0644, ($attr >> 16) & 0777, 'File harus berizin 644 saat diekstrak di server');

        $forbidden = $names->filter(fn (string $name) => preg_match(
            '#^kasir-aman/(tests/|vendor/|node_modules/|\.git/|\.github/|\.claude/|CLAUDE\.md|AGENTS\.md|boost\.json|phpunit\.xml|\.env$|bootstrap/cache/.+\.php|.*\.sqlite$)#',
            $name,
        ));
        $this->assertEmpty($forbidden->all(), 'Tidak boleh ikut: '.$forbidden->implode(', '));
    }
}
