<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', fn (Blueprint $table) => $table->boolean('is_free')->default(false));
        Schema::table('game_ownerships', function (Blueprint $table) {
            $table->unsignedBigInteger('order_id')->nullable()->change();
            $table->boolean('is_free')->default(false);
        });
    }

    public function down(): void
    {
        if (DB::table('game_ownerships')->whereNull('order_id')->exists()) {
            throw new RuntimeException('Free library entries have no payment order. Preserve them before reverting this migration.');
        }

        Schema::table('game_ownerships', function (Blueprint $table) {
            $table->dropColumn('is_free');
            $table->unsignedBigInteger('order_id')->nullable(false)->change();
        });
        Schema::table('games', fn (Blueprint $table) => $table->dropColumn('is_free'));
    }
};
