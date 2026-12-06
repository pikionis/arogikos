<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A gallery video can live on YouTube, Facebook, Instagram, TikTok or Vimeo
 * instead of on our host: kind "link", and the address in link_url.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->string('link_url', 1000)->nullable()->after('kind');
        });
    }

    public function down(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->dropColumn('link_url');
        });
    }
};
