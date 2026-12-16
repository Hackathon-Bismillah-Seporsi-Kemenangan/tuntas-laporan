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
        // Crawled posts and comments as the platform returned them.
        // The only table that may hold the author handle and the source URL.
        Schema::create('raw_posts', function (Blueprint $table) {
            $table->id();

            // Identity: one row per platform post; comments point at their parent post.
            $table->string('platform');
            $table->string('platform_post_id');
            $table->string('parent_post_id')->nullable()->index();
            $table->unique(['platform', 'platform_post_id']);

            // Content.
            $table->string('author_handle')->nullable();
            $table->text('text')->nullable();
            $table->text('url')->nullable();
            $table->string('media_type')->nullable();
            $table->string('location_name')->nullable();
            $table->timestampTz('posted_at')->nullable();

            // Public attention, refreshed on every crawl. Null when the platform does not report it.
            $table->unsignedBigInteger('likes')->nullable();
            $table->unsignedBigInteger('comments')->nullable();
            $table->unsignedBigInteger('shares')->nullable();
            $table->unsignedBigInteger('views')->nullable();

            // Pipeline state.
            $table->timestampTz('crawled_at')->useCurrent();
            $table->boolean('processed')->default(false)->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('raw_posts');
    }
};
