<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** All nullable: null means "use the default desktop", so no backfill. */
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->string('wallpaper_type', 20)->nullable();   // preset | upload | color | pattern
            $table->string('wallpaper_value')->nullable();      // registry key or storage path
            $table->string('wallpaper_mode', 10)->nullable();   // fill | tile | center
            $table->json('desktop_layout')->nullable();
            $table->unsignedSmallInteger('desktop_layout_version')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn([
                'wallpaper_type',
                'wallpaper_value',
                'wallpaper_mode',
                'desktop_layout',
                'desktop_layout_version',
            ]);
        });
    }
};
