<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropForeign(['game_platform_id']);
            $table->unsignedBigInteger('game_platform_id')->nullable()->change();
            $table->foreign('game_platform_id')->references('id')->on('game_platforms')->nullOnDelete();
        });

        Schema::table('game_keys', function (Blueprint $table) {
            $table->dropForeign(['game_platform_id']);
            $table->unsignedBigInteger('game_platform_id')->nullable()->change();
            $table->foreign('game_platform_id')->references('id')->on('game_platforms')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('game_keys', function (Blueprint $table) {
            $table->dropForeign(['game_platform_id']);
            $table->unsignedBigInteger('game_platform_id')->nullable(false)->change();
            $table->foreign('game_platform_id')->references('id')->on('game_platforms');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropForeign(['game_platform_id']);
            $table->unsignedBigInteger('game_platform_id')->nullable(false)->change();
            $table->foreign('game_platform_id')->references('id')->on('game_platforms');
        });
    }
};
