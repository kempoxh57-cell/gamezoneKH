<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_ownerships', function (Blueprint $table) {
            // A publish and a download may happen within the same second.
            $table->boolean('update_available')->default(false);
        });
        Schema::table('order_items', function (Blueprint $table) {
            // Preserve the delivery method agreed at checkout even if inventory changes.
            $table->boolean('requires_key')->nullable();
        });

        DB::transaction(function () {
            DB::table('game_ownerships')->whereIn('order_id', DB::table('orders')
                ->where('status', 'refunded')->select('id'))->update(['status' => 'refunded']);

            // Earlier installations issued keys before the ownership table existed.
            DB::table('order_items as i')
                ->join('orders as o', 'o.id', '=', 'i.order_id')
                ->join('payments as p', 'p.order_id', '=', 'o.id')
                ->join('game_platforms as v', 'v.id', '=', 'i.game_platform_id')
                ->where('o.status', 'paid')->where('p.status', 'paid')
                ->select('i.id', 'o.user_id', 'v.game_id', 'i.order_id', 'o.paid_at', 'o.created_at')
                ->chunkById(250, function ($rows) {
                    $now = now();
                    DB::table('game_ownerships')->insertOrIgnore($rows->map(fn ($row) => [
                        'user_id' => $row->user_id,
                        'game_id' => $row->game_id,
                        'order_id' => $row->order_id,
                        'purchased_at' => $row->paid_at ?? $row->created_at,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all());
                }, 'i.id', 'id');

            DB::table('game_ownerships')->whereExists(fn ($q) => $q->selectRaw('1')
                ->from('games')->whereColumn('games.id', 'game_ownerships.game_id')
                ->whereNotNull('games.file_path')
                ->whereRaw('games.version_updated_at > COALESCE(game_ownerships.last_downloaded_at, game_ownerships.purchased_at)'))
                ->update(['update_available' => true]);
        });
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('requires_key'));
        Schema::table('game_ownerships', fn (Blueprint $table) => $table->dropColumn('update_available'));
    }
};
