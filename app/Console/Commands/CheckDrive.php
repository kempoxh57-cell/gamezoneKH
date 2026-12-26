<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Services\DriveFailure;
use App\Services\GoogleDrive;
use App\Support\DownloadLink;
use Illuminate\Console\Command;

class CheckDrive extends Command
{
    protected $signature = 'drive:check
        {--sample : Read an authorized ZIP link from storage/app/private/drive-sample.txt}
        {--game= : Use the Drive link of an authorized sample game by local record ID}';

    protected $description = 'Check Google OAuth and optionally verify four bytes of a restricted Drive ZIP';

    public function handle(GoogleDrive $drive): int
    {
        if ($this->option('sample') && $this->option('game') !== null) {
            $this->error('Choose one sample source.');

            return self::INVALID;
        }

        try {
            $drive->checkAuthentication();
            $this->info('Google OAuth succeeded with a fresh read-only token.');
            if (! $this->option('sample') && $this->option('game') === null) {
                $this->line('No sample selected. Skipped metadata and byte range.');

                return self::SUCCESS;
            }

            $id = $this->sampleId();
            $file = $drive->requireMetadata($id);
            $this->info('Drive metadata succeeded. canDownload=true.');
            if (! str_ends_with(strtolower($file['name']), '.zip')) {
                throw new DriveFailure('The selected file is not named as a ZIP. Skipped byte range.');
            }
            $drive->checkZipHeader($id, (int) $file['size']);
            $this->info('Drive returned HTTP 206 for bytes 0-3. ZIP header verified.');

            return self::SUCCESS;
        } catch (DriveFailure $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
    }

    private function sampleId(): string
    {
        if ($this->option('sample')) {
            $path = storage_path('app/private/drive-sample.txt');
            if (! is_file($path) || ! is_readable($path)) {
                throw new DriveFailure('Missing private sample link in storage/app/private/drive-sample.txt.');
            }
            $link = trim(file_get_contents($path));
        } else {
            $record = (string) $this->option('game');
            if (! ctype_digit($record)) {
                throw new DriveFailure('Use a numeric game record ID.');
            }
            $link = Game::whereIn('delivery_type', ['link', 'bundle'])->find($record)?->download_url;
        }
        $id = DownloadLink::valid($link) ? DownloadLink::driveFileId($link) : null;
        if ($id === null) {
            throw new DriveFailure('The selected sample has no valid Drive file link.');
        }

        return $id;
    }
}
