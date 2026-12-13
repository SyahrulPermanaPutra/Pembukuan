<?php

namespace App\Filament\Concerns;

use Filament\Panel;

/**
 * Untuk Cluster (satu menu, beberapa tab): alamat tiap halaman tetap seperti sebelum digabung, tanpa awalan cluster.
 */
trait KeepsPageUrls
{
    public static function prependClusterSlug(Panel $panel, string $slug): string
    {
        return $slug;
    }
}
