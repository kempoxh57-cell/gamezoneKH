<?php

use App\Support\YouTube;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RENAMED = ['cover' => 'cover_image', 'banner' => 'banner_image', 'trailer' => 'trailer_url'];

    public function up(): void
    {
        foreach (self::RENAMED as $old => $new) {
            Schema::table('games', fn (Blueprint $t) => $t->renameColumn($old, $new));
        }
        Schema::table('games', function (Blueprint $t) {
            $t->string('catalog_key', 64)->nullable()->unique();
            $t->string('official_url', 500)->nullable();
            $t->string('youtube_video_id', 11)->nullable();
            $t->string('edition')->nullable();
            $t->json('minimum_requirements')->nullable();
            $t->json('recommended_requirements')->nullable();
            $t->string('storage_size')->nullable();
            $t->string('delivery_type', 20)->default('auto');
            $t->boolean('is_available')->default(true);
        });

        DB::table('games')->leftJoin('system_requirements as s', 's.game_id', '=', 'games.id')
            ->select('games.id', 'trailer_url', 's.minimum', 's.recommended')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('games')->where('id', $row->id)->update([
                        'youtube_video_id' => YouTube::id($row->trailer_url),
                        'minimum_requirements' => $row->minimum,
                        'recommended_requirements' => $row->recommended,
                        'storage_size' => json_decode($row->minimum ?? '{}', true)['Storage'] ?? null,
                    ]);
                }
            }, 'games.id', 'id');
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $t) {
            $t->dropUnique(['catalog_key']);
            $t->dropColumn(['catalog_key', 'official_url', 'youtube_video_id', 'edition', 'storage_size',
                'minimum_requirements', 'recommended_requirements', 'delivery_type', 'is_available']);
        });
        foreach (self::RENAMED as $old => $new) {
            Schema::table('games', fn (Blueprint $t) => $t->renameColumn($new, $old));
        }
    }
};
