<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The gallery becomes a set of folders, one per event (or theme).
 *
 * An album may now point at the event it was taken at and carries the day
 * it happened, so the folders can be listed newest first. A gallery item can
 * be a short video as well as a photo; `kind` says which.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('albums', function (Blueprint $table) {
            $table->foreignId('event_id')->nullable()->after('description')
                ->constrained('events')->nullOnDelete();
            $table->date('held_on')->nullable()->after('event_id');
        });

        Schema::table('photos', function (Blueprint $table) {
            $table->string('kind', 10)->default('image')->after('album_id');
        });
    }

    public function down(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->dropColumn('kind');
        });

        Schema::table('albums', function (Blueprint $table) {
            $table->dropConstrainedForeignId('event_id');
            $table->dropColumn('held_on');
        });
    }
};
