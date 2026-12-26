<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->boolean('is_checkout_demo')->default(false);
        });

        Schema::table('payments', function (Blueprint $table) {
            // Older orders have no reliable verification timestamp. Preserve their original history.
            $table->timestamp('verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('verified_at'));
        Schema::table('games', fn (Blueprint $table) => $table->dropColumn('is_checkout_demo'));
    }
};
