<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('citizen_reports', function (Blueprint $table) {
            $table->id();
            $table->string('code_hash', 64)->unique();
            $table->string('kecamatan');
            $table->string('landmark');
            $table->text('description');
            $table->string('photo_path')->nullable();
            $table->string('category')->nullable();
            $table->string('opd')->nullable();
            $table->foreignId('issue_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('diterima');
            $table->timestamps();
        });
        Schema::create('citizen_report_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('citizen_report_id')->constrained()->cascadeOnDelete();
            $table->string('status');
            $table->text('message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('citizen_report_updates');
        Schema::dropIfExists('citizen_reports');
    }
};
