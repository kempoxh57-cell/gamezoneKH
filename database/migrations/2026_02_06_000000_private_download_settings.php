<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $t) {
            $t->boolean('downloads_enabled')->default(true);
            $t->string('download_filename', 160)->nullable();
            $t->string('cloud_file_id', 180)->nullable();
            $t->string('demo_zip_path')->nullable();
            $t->unsignedBigInteger('demo_zip_size')->nullable();
        });
        Schema::table('game_versions', fn (Blueprint $t) => $t->string('disk', 16)->default('local'));
        foreach (['order_items', 'game_ownerships'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->boolean('is_demo_zip')->default(false));
        }
    }

    public function down(): void
    {
        Schema::table('games', fn (Blueprint $t) => $t->dropColumn(['downloads_enabled', 'download_filename', 'cloud_file_id', 'demo_zip_path', 'demo_zip_size']));
        Schema::table('game_versions', fn (Blueprint $t) => $t->dropColumn('disk'));
        foreach (['order_items', 'game_ownerships'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('is_demo_zip'));
        }
    }
};
