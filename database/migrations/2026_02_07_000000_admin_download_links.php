<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', fn (Blueprint $table) => $table->text('download_url')->nullable());

        // Detach generated catalog samples only. Never replace an uploaded release.
        DB::table('games')->whereNotNull('demo_zip_path')->update([
            'demo_zip_path' => null,
            'demo_zip_size' => null,
        ]);
        DB::table('games')->where('is_checkout_demo', true)
            ->where('slug', 'gamezone-match-checkout-demo')
            ->where('file_path', 'like', 'game_files/demo/%')
            ->update(['active' => false, 'is_available' => false, 'downloads_enabled' => false]);
    }

    public function down(): void
    {
        DB::table('games')->where('delivery_type', 'link')
            ->update(['delivery_type' => 'external', 'is_available' => false, 'downloads_enabled' => false]);
        Schema::table('games', fn (Blueprint $table) => $table->dropColumn('download_url'));
    }
};
