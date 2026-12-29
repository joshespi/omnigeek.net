<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A null announced_at means "email subscribers about this". Deploys start the new
        // scheduler before migrating, so posts:announce can run between these statements:
        // the placeholder default keeps existing posts from ever being null.
        Schema::table('posts', function (Blueprint $table) {
            $table->timestamp('announced_at')->nullable()->default('2000-01-01 00:00:00')->after('published_at');
        });

        // Query builder, so updated_at (sitemap lastmod) stays put.
        DB::table('posts')->whereNotNull('created_at')->update(['announced_at' => DB::raw('created_at')]);

        // Scheduled posts were already emailed to instant subscribers when written, so they stay
        // marked. Digests go by announced_at: the publish date puts them in the right one.
        DB::table('posts')->where('published_at', '>', now())->update(['announced_at' => DB::raw('published_at')]);

        Schema::table('posts', function (Blueprint $table) {
            $table->timestamp('announced_at')->nullable()->default(null)->change();
            $table->index('announced_at');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex(['announced_at']);
            $table->dropColumn('announced_at');
        });
    }
};
