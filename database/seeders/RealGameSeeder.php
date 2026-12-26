<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Game;
use App\Models\Platform;
use App\Support\YouTube;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class RealGameSeeder extends Seeder
{
    public function run(): void
    {
        $records = json_decode(file_get_contents(__DIR__.'/real-games.json'), true, flags: JSON_THROW_ON_ERROR);
        $legacy = json_decode(file_get_contents(__DIR__.'/catalog.json'), true, flags: JSON_THROW_ON_ERROR);

        foreach ($records as $record) {
            if (! YouTube::id($record['trailer_url'])) {
                throw new RuntimeException('Invalid trailer for '.$record['title']);
            }
            foreach (['cover', 'banner', 'shot1', 'shot2', 'shot3', 'shot4'] as $name) {
                foreach (['', '-sm'] as $suffix) {
                    $path = "games/real/{$record['catalog_key']}/$name$suffix.webp";
                    if (! is_file(public_path($path))) {
                        throw new RuntimeException("Missing $path. Run node scripts/game-media.mjs first.");
                    }
                }
            }
        }

        DB::transaction(function () use ($records, $legacy) {
            // Archive only the original local fixtures, never repurpose a sold game's ID.
            foreach ($legacy as $index => [$title]) {
                $fixture = Game::whereNull('catalog_key')->where('slug', Str::slug($title))
                    ->where('cover_image', "/art/$index.webp")->lockForUpdate()->first();
                if ($fixture) {
                    $fixture->update(['active' => false, 'is_available' => false, 'featured' => false]);
                    $fixture->bannerSlot()->where('active', true)->update(['active' => false]);
                }
            }

            foreach ($records as $record) {
                $key = $record['catalog_key'];
                $existing = Game::withTrashed()->where('catalog_key', $key)->lockForUpdate()->first();
                if ($existing) {
                    if (isset($record['replaces_trailer']) && $existing->trailer_url === $record['replaces_trailer']) {
                        $existing->update(['trailer_url' => $record['trailer_url']]);
                    }

                    continue; // Preserve admin edits, sales settings and released versions.
                }
                $slug = Str::slug($record['title']);
                if (Game::withTrashed()->where('slug', $slug)->orWhere('title', $record['title'])->exists()) {
                    throw new RuntimeException("Existing unrelated record conflicts with $slug. No changes were made.");
                }
                $base = "/games/real/$key";
                $game = Game::create(collect($record)->only('catalog_key', 'title', 'edition', 'summary', 'description',
                    'release_date', 'developer', 'publisher', 'featured', 'official_url', 'trailer_url')->all() + [
                        'slug' => $slug, 'region' => 'Not specified',
                        'price' => 0, 'discount' => 0, 'active' => true,
                        'delivery_type' => 'external', 'is_available' => false,
                        'cover_image' => "$base/cover.webp", 'banner_image' => "$base/banner.webp",
                    ]);
                $game->setSpecs($record['minimum'], $record['recommended']);
                $game->categories()->sync(collect($record['genres'])->map(fn ($name) => Category::firstOrCreate(['name' => $name])->id));
                $game->platforms()->attach(Platform::firstOrCreate(['name' => $record['platform']])->id);
                foreach (range(1, 4) as $n) {
                    $game->images()->create(['path' => "$base/shot$n.webp"]);
                }
                if ($record['hero']) {
                    $game->bannerSlot()->create(['active' => true, 'position' => $record['hero'] - 1]);
                }
            }
        }, 3);
    }
}
