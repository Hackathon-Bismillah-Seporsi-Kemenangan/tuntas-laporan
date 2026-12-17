<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Short tracking codes can collide, so idempotent retries are matched by the form submission instead.
        Schema::table('citizen_reports', function (Blueprint $table) {
            $table->string('submission_hash', 64)->nullable()->unique()->after('code_hash');
        });
    }

    public function down(): void
    {
        Schema::table('citizen_reports', function (Blueprint $table) {
            $table->dropUnique(['submission_hash']);
            $table->dropColumn('submission_hash');
        });
    }
};
