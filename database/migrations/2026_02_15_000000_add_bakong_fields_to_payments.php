<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('khqr_md5', 32)->nullable()->unique();
            $table->text('deeplink')->nullable();
            $table->string('payer_account', 128)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['khqr_md5']);
            $table->dropColumn(['khqr_md5', 'deeplink', 'payer_account']);
        });
    }
};
