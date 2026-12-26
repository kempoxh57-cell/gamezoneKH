<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $t) {
            $t->string('version', 40)->default('1.0.0')->after('active');
            $t->string('file_path')->nullable()->after('version');
            $t->unsignedBigInteger('file_size')->nullable()->after('file_path');
            $t->dateTime('version_updated_at')->nullable()->after('file_size');
            $t->text('release_notes')->nullable()->after('version_updated_at');
        });

        Schema::create('game_ownerships', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('game_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->constrained();
            $t->dateTime('purchased_at');
            $t->unsignedBigInteger('download_count')->default(0);
            $t->dateTime('last_downloaded_at')->nullable();
            $t->string('status', 30)->default('active')->index();
            $t->timestamps();

            $t->unique(['user_id', 'game_id']);
        });

        Schema::create('game_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('game_id')->constrained()->cascadeOnDelete();
            $t->string('version', 40);
            $t->string('file_path');
            $t->unsignedBigInteger('file_size');
            $t->text('release_notes')->nullable();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['game_id', 'created_at']);
        });

        Schema::create('game_downloads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('game_ownership_id')->constrained('game_ownerships')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('game_id')->constrained()->cascadeOnDelete();
            $t->string('version', 40);
            $t->string('ip_address', 45)->nullable();
            $t->string('user_agent', 500)->nullable();
            $t->dateTime('downloaded_at')->index();
            $t->timestamps();

            $t->index(['game_id', 'downloaded_at']);
            $t->index(['user_id', 'downloaded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_downloads');
        Schema::dropIfExists('game_versions');
        Schema::dropIfExists('game_ownerships');
        Schema::table('games', function (Blueprint $t) {
            $t->dropColumn(['version', 'file_path', 'file_size', 'version_updated_at', 'release_notes']);
        });
    }
};
