<?php

namespace Database\Seeders;

use App\Models\Game;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class DemoDownloadSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local') || ! str_starts_with(DB::connection()->getDatabaseName(), 'gamezone_kh_qa_')) {
            return;
        }

        $catalog = json_decode(file_get_contents(__DIR__.'/catalog.json'), true, flags: JSON_THROW_ON_ERROR);
        $disk = Storage::disk('local');
        $disk->makeDirectory('game_files/demo');
        foreach ($catalog as $index => [$title]) {
            DB::transaction(function () use ($title, $index, $disk) {
                $game = Game::whereNull('catalog_key')->where('slug', Str::slug($title))->where('cover_image', "/art/$index.webp")
                    ->whereNull('file_path')->lockForUpdate()->first();
                if (! $game || $game->versions()->exists()) {
                    return;
                }

                $path = 'game_files/demo/'.Str::uuid().'.zip';
                $zip = new ZipArchive;
                if ($zip->open($disk->path($path), ZipArchive::CREATE | ZipArchive::EXCL) !== true
                    || ! $zip->addFile(public_path("art/$index.webp"), 'cover.webp')
                    || ! $zip->addFromString('Play.html', view('demo-memory', compact('title'))->render())
                    || ! $zip->addFromString('Readme.txt', "GameZone KH | $title\r\nLocal demo package. Extract the ZIP, then open Play.html to play a sample matching game offline.")
                    || ! $zip->close()) {
                    throw new RuntimeException("Could not build the local demo for $title.");
                }
                $build = [
                    'file_path' => $path,
                    'file_size' => $disk->size($path),
                    'version' => $game->version,
                    'release_notes' => 'Local demo · Extract the ZIP and open Play.html to play offline.',
                ];
                $game->update($build + ['version_updated_at' => now()]);
                $game->versions()->create($build);
            });
        }
    }
}
