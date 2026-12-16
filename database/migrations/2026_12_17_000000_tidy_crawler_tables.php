<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bring databases created before the crawler tables were consolidated to the
     * shape of the create_* migrations. A fresh database already has it, so every step is guarded.
     */
    public function up(): void
    {
        // The full Apify payload duplicated the columns; only the location tag was still read from it.
        if (Schema::hasColumn('raw_posts', 'raw')) {
            Schema::table('raw_posts', fn (Blueprint $table) => $table->string('location_name')->nullable());

            DB::table('raw_posts')->whereNotNull('raw')->select(['id', 'raw'])->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    $raw = json_decode($row->raw, true);
                    $location = $raw['locationMeta']['address'] ?? $raw['locationName'] ?? null;

                    if (is_string($location) && $location !== '') {
                        DB::table('raw_posts')->where('id', $row->id)->update(['location_name' => mb_substr($location, 0, 255)]);
                    }
                }
            });

            Schema::table('raw_posts', fn (Blueprint $table) => $table->dropColumn('raw'));
        }

        if (! Schema::hasIndex('raw_posts', ['parent_post_id'])) {
            Schema::table('raw_posts', fn (Blueprint $table) => $table->index('parent_post_id'));
        }

        // Copies of raw_posts metrics taken once at classification and never refreshed.
        if (Schema::hasColumn('posts', 'likes')) {
            Schema::table('posts', fn (Blueprint $table) => $table->dropColumn(['likes', 'comments']));
        }

        // One report per crawled post.
        if (! Schema::hasIndex('posts', ['raw_post_id'], 'unique')) {
            Schema::table('posts', fn (Blueprint $table) => $table->unique('raw_post_id'));
        }
    }

    /**
     * Reverse the migrations. The dropped data is not restored; use the pre-deploy backup for that.
     */
    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropUnique(['raw_post_id']);
            $table->unsignedBigInteger('likes')->default(0);
            $table->unsignedBigInteger('comments')->default(0);
        });

        Schema::table('raw_posts', function (Blueprint $table) {
            $table->dropIndex(['parent_post_id']);
            $table->jsonb('raw')->nullable();
            $table->dropColumn('location_name');
        });
    }
};
