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
        // Classified complaint, safe for the dashboard: no author handle and no source URL
        // (the URL contains the handle). Attention metrics are read from raw_posts.
        // issue_id is added by the issues migration.
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('raw_post_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('platform');
            $table->string('author_hash')->nullable();
            $table->timestampTz('posted_at')->index();

            // What the LLM understood.
            $table->string('title');
            $table->text('summary')->nullable();
            $table->text('text_masked');
            $table->string('category')->index();
            $table->unsignedTinyInteger('urgency')->index();
            $table->string('opd')->nullable();
            $table->float('confidence')->nullable();
            // AI estimate (0-1) that the content is genuine rather than a hoax.
            $table->float('authenticity')->nullable();

            // Location, empty rather than guessed.
            $table->string('kecamatan')->nullable()->index();
            $table->string('desa')->nullable();
            $table->string('location_precision')->nullable();

            // Review gate: only approved reports reach the dashboard.
            $table->string('review_status')->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_note')->nullable();

            // Follow-up by staff.
            $table->string('status')->default('baru')->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
