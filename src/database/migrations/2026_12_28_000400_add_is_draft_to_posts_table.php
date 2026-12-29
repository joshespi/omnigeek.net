<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->boolean('is_draft')->default(false)->after('announced_at');
        });
    }

    public function down(): void
    {
        // Without the column every draft would be public, so park them in the future first
        // (TIMESTAMP ends in January 2038). Query builder, so updated_at stays put.
        DB::table('posts')->where('is_draft', true)->update(['published_at' => '2037-12-31 00:00:00']);

        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('is_draft');
        });
    }
};
