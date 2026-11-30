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
        Schema::create('raw_posts', function (Blueprint $table) {
            $table->id();
            $table->string('platform');
            $table->string('platform_post_id');
            $table->string('parent_post_id')->nullable();
            $table->string('author_handle')->nullable();
            $table->text('text')->nullable();
            $table->text('url')->nullable();
            $table->timestampTz('posted_at')->nullable();
            $table->unsignedBigInteger('likes')->nullable();
            $table->unsignedBigInteger('comments')->nullable();
            $table->unsignedBigInteger('shares')->nullable();
            $table->unsignedBigInteger('views')->nullable();
            $table->string('media_type')->nullable();
            $table->jsonb('raw')->nullable();
            $table->timestampTz('crawled_at')->useCurrent();
            $table->boolean('processed')->default(false)->index();

            $table->unique(['platform', 'platform_post_id']);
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
