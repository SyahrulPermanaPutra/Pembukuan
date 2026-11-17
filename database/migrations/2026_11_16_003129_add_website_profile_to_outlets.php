<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data outlet untuk website publik (deganndhul.com): tampil/tidak, label area, foto lokasi, link Maps.
 * Alamat, telepon, jam buka, dan koordinat memakai kolom outlet yang sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outlets', function (Blueprint $table) {
            $table->boolean('website_visible')->default(true)->after('is_active');
            $table->string('website_area', 100)->nullable()->after('address');
            $table->string('website_photo_path')->nullable()->after('website_area');
            $table->string('maps_url', 500)->nullable()->after('website_photo_path');
        });
    }

    public function down(): void
    {
        Schema::table('outlets', function (Blueprint $table) {
            $table->dropColumn(['website_visible', 'website_area', 'website_photo_path', 'maps_url']);
        });
    }
};
