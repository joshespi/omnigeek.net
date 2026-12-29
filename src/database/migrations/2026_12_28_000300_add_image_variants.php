<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Smaller copies of the image, as {width: public-disk path}. Null means not made
        // yet; an empty map means the image is too small to need any.
        Schema::table('post_media', function (Blueprint $table) {
            $table->json('variants')->nullable()->after('path');
        });

        Schema::table('series', function (Blueprint $table) {
            $table->json('cover_variants')->nullable()->after('cover_path');
        });
    }

    public function down(): void
    {
        Schema::table('series', function (Blueprint $table) {
            $table->dropColumn('cover_variants');
        });

        Schema::table('post_media', function (Blueprint $table) {
            $table->dropColumn('variants');
        });
    }
};
