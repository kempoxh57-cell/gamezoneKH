<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Keep the original version records and private archives for recovery.
    private function samples()
    {
        return DB::table('game_versions')
            ->whereNull('uploaded_by')->where('disk', 'local')
            ->where('file_path', 'like', 'game_files/demo/%')
            ->whereIn('release_notes', [
                'Local demo · Extract the ZIP and open Play.html to play offline.',
                'Extract the ZIP and open Play.html in your browser.',
            ]);
    }

    public function up(): void
    {
        DB::table('games')->where('active', false)->whereNull('cloud_file_id')->whereNull('download_url')
            ->whereExists($this->samples()->select('id')
                ->whereColumn('game_versions.game_id', 'games.id')
                ->whereColumn('game_versions.file_path', 'games.file_path')
                ->whereColumn('game_versions.release_notes', 'games.release_notes'))
            ->update(['file_path' => null, 'file_size' => null, 'release_notes' => null]);
    }

    public function down(): void
    {
        foreach ($this->samples()->get() as $sample) {
            DB::table('games')->where('id', $sample->game_id)->where('version', $sample->version)
                ->where('active', false)->whereNull('cloud_file_id')->whereNull('download_url')
                ->whereNull('file_path')->whereNull('release_notes')
                ->update([
                    'file_path' => $sample->file_path,
                    'file_size' => $sample->file_size,
                    'release_notes' => $sample->release_notes,
                ]);
        }
    }
};
