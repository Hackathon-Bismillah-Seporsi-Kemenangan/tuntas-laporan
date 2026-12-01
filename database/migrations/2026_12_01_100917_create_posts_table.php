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
        // Dashboard-safe table: no author handle and no source URL (the URL contains the handle).
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('raw_post_id')->nullable()->constrained()->nullOnDelete();
            $table->string('platform');
            $table->string('author_hash')->nullable();
            $table->string('title');
            $table->text('text_masked');
            $table->string('category')->index();
            $table->unsignedTinyInteger('urgency')->index();
            $table->string('status')->default('baru')->index();
            $table->string('kecamatan')->nullable()->index();
            $table->string('desa')->nullable();
            $table->string('location_precision')->nullable();
            $table->string('opd')->nullable();
            $table->unsignedBigInteger('likes')->default(0);
            $table->unsignedBigInteger('comments')->default(0);
            $table->float('confidence')->nullable();
            $table->timestampTz('posted_at')->index();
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
