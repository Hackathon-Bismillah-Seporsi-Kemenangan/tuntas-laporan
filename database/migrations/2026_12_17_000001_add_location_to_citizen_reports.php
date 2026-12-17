<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The incident point the citizen picked on the form map, so staff see each complaint where it happened.
        Schema::table('citizen_reports', function (Blueprint $table) {
            $table->decimal('latitude', 8, 5)->nullable()->after('landmark');
            $table->decimal('longitude', 8, 5)->nullable()->after('latitude');
        });
    }

    public function down(): void
    {
        Schema::table('citizen_reports', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude']);
        });
    }
};
