<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // An issue groups open reports with the same category and kecamatan, so staff follow up once instead of per post.
        Schema::create('issues', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('category')->index();
            $table->string('kecamatan')->index();
            $table->string('opd')->nullable();
            $table->string('status')->default('baru')->index();
            $table->timestamps();
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->foreignId('issue_id')->nullable()->after('raw_post_id')->constrained()->nullOnDelete();
        });

        Schema::create('issue_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->nullable();
            $table->text('body')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('issue_notes');
        Schema::table('posts', fn (Blueprint $table) => $table->dropConstrainedForeignId('issue_id'));
        Schema::dropIfExists('issues');
    }
};
