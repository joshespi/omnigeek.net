<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value');
        });

        // The digest cadence used to live in the cache. Deploys migrate before clearing it,
        // so a choice made since the last deploy can still be carried over.
        try {
            $cadence = Cache::get('digest_cadence');
        } catch (Throwable) {
            return;
        }

        if (in_array($cadence, ['daily', 'weekly', 'monthly'], true)) {
            DB::table('settings')->insert(['key' => 'digest_cadence', 'value' => $cadence]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
