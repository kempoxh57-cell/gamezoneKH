<?php

namespace App\Services;

use App\Http\Requests\GameRequest;
use App\Models\Game;
use App\Models\GameVersion;
use App\Notifications\StoreNotice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class GameReleases
{
    public const ZIP_RULE = 'file|extensions:zip|max:2097152';

    private function validateArchive(UploadedFile $file): void
    {
        $zip = new ZipArchive;
        $invalid = fn () => ValidationException::withMessages(['game_zip' => 'Upload a valid ZIP containing files with safe, relative paths.']);
        if ($zip->open($file->getPathname(), ZipArchive::CHECKCONS | ZipArchive::RDONLY) !== true) {
            throw $invalid();
        }

        try {
            $hasFiles = false;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
                if ($name === '' || preg_match('~^/|:|(^|/)\.\.(/|$)~', $name)) {
                    throw $invalid();
                }
                if ($zip->getExternalAttributesIndex($i, $system, $attributes)
                    && $system === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000) {
                    throw $invalid();
                }
                $hasFiles = $hasFiles || ! str_ends_with($name, '/');
            }
            if (! $hasFiles) {
                throw $invalid();
            }
        } finally {
            $zip->close();
        }
    }

    private function cloudSize(string $path): int
    {
        $stream = null;
        try {
            $store = Storage::disk('s3');
            $size = $store->size($path);
            $stream = $store->readStream($path);
            if ($size > 22 && is_resource($stream) && fread($stream, 4) === "PK\x03\x04") {
                return $size;
            }
        } catch (\Throwable $error) {
            report($error);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        throw ValidationException::withMessages(['cloud_file_id' => 'Cannot read a private ZIP with that file ID. Check your S3 configuration and the game-zips folder.']);
    }

    public function save(GameRequest $request, Game $game, ?callable $saveDetails = null): void
    {
        $file = $request->file('game_zip');
        $driveId = $request->driveId();
        $cloudId = $driveId ?? $request->input('cloud_file_id');
        $publishing = $saveDetails === null;
        $path = null;
        $size = null;
        if ($driveId !== null) {
            // A metadata-only edit should work even while Drive is unavailable.
            $verify = $publishing || $game->driveFileId() !== $driveId
                || (! $game->downloads_enabled && $request->boolean('downloads_enabled'))
                || (! $game->is_available && $request->boolean('is_available'))
                || (! $game->is_free && $request->boolean('is_free'))
                || $request->filled('file_size');
            if ($verify) {
                try {
                    $size = app(GoogleDrive::class)->zipSize($driveId);
                } catch (DriveFailure $error) {
                    throw ValidationException::withMessages(['download_url' => $error->getMessage()]);
                }
            }
            if ($publishing) {
                $path = 'drive/'.$driveId;
            }
        } elseif ($cloudId !== null) {
            $size = $this->cloudSize('game-zips/'.$cloudId);
            if ($publishing || $cloudId !== $game->cloud_file_id || $game->driveFileId() !== null) {
                $path = 'game-zips/'.$cloudId;
            }
        } elseif ($file) {
            $this->validateArchive($file);
            $size = $file->getSize();
            // Stream to a new private file before taking the database locks.
            $path = Storage::disk('local')->putFileAs('game_files', $file, Str::uuid().'.zip');
            abort_unless($path, 500, 'Failed to store the archive.');
        } elseif ($publishing) {
            $path = $game->archivePath();
            if (! $path || ! $game->archiveExists(true)) {
                throw ValidationException::withMessages(['game_zip' => 'The saved archive is unavailable. Choose a Drive ZIP link, an S3 file ID or a local ZIP.']);
            }
            $cloudId = $game->cloud_file_id;
            $size = $cloudId ? $this->cloudSize($path) : Storage::disk('local')->size($path);
        }

        try {
            if ($request->filled('file_size') && $size === null) {
                throw ValidationException::withMessages(['file_size' => 'Leave this blank unless you are uploading a ZIP or linking a cloud file.']);
            }
            if ($request->filled('file_size') && $request->integer('file_size') !== $size) {
                throw ValidationException::withMessages(['file_size' => 'The file size does not match the actual ZIP size of '.$size.' bytes.']);
            }
            DB::transaction(function () use ($request, $game, $cloudId, $driveId, $path, $size, $saveDetails) {
                if ($game->exists) {
                    $current = Game::lockForUpdate()->findOrFail($game->id);
                    if ($game->driveFileId() !== $current->driveFileId() || $game->file_path !== $current->file_path
                        || $game->version !== $current->version) {
                        throw ValidationException::withMessages(['version' => 'The release changed while saving. Refresh the editor and try again.']);
                    }
                    $game = $current;
                }
                if ($saveDetails) {
                    if ($driveId !== null && $size !== null && ! $game->file_path) {
                        $game->file_size = $size;
                    }
                    $saveDetails($game);
                }
                if (! $path) {
                    return;
                }

                $version = $request->filled('version') ? trim($request->input('version')) : $game->version;
                if ($game->versions()->where('version', $version)->exists()
                    || (($game->file_path || $game->driveFileId() !== null) && $game->version === $version)) {
                    throw ValidationException::withMessages(['version' => 'Choose a new version for this release.']);
                }
                $build = [
                    'version' => $version,
                    'file_path' => $path,
                    'file_size' => $size,
                    'release_notes' => $request->input('release_notes'),
                ];
                $release = $build + ['cloud_file_id' => $cloudId, 'version_updated_at' => now()];
                if ($driveId !== null) {
                    $release['delivery_type'] = in_array($game->delivery_type, ['key', 'bundle'], true) ? 'bundle' : 'link';
                    $release['download_url'] = $request->input('download_url');
                    // Keep any previous private archive intact. The version history stores the Drive reference.
                    unset($release['file_path']);
                    if ($game->file_path) {
                        unset($release['file_size']);
                    }
                } elseif ($game->usesDownloadLink()) {
                    $release['delivery_type'] = $game->delivery_type === 'bundle' ? 'bundle' : 'zip';
                    $release['download_url'] = null;
                }
                $game->update($release);
                $game->versions()->create($build + ['disk' => $game->archiveDisk(), 'uploaded_by' => $request->user()->id]);
                $game->activeOwnerships()->update(['update_available' => true]);
                $game->activeOwnerships()->with('user')->chunkById(200, function ($owners) use ($game) {
                    foreach ($owners as $owner) {
                        $owner->user?->notify(new StoreNotice(
                            "New update available · {$game->title} v{$game->version} is ready for free download in your library.",
                            '/account/library?game='.$game->id
                        ));
                    }
                });
            });
        } catch (\Throwable $error) {
            // A queued notification could fail after commit. Keep any published file.
            if ($file && $path && ! GameVersion::where('file_path', $path)->exists()) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
    }
}
