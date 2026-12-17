<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A report's own point when its source gives one; without it the maps fall back to the kecamatan.
        Schema::table('posts', function (Blueprint $table) {
            $table->decimal('latitude', 8, 5)->nullable()->after('desa');
            $table->decimal('longitude', 8, 5)->nullable()->after('latitude');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude']);
        });
    }
};
