<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->boolean('is_coming_soon')->default(false);
            $table->date('release_date')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('games')->where('is_coming_soon', true)->orWhereNull('release_date')->exists()) {
            throw new RuntimeException('Set release dates and clear Coming Soon before reverting this migration.');
        }

        Schema::table('games', function (Blueprint $table) {
            $table->date('release_date')->nullable(false)->change();
            $table->dropColumn('is_coming_soon');
        });
    }
};
