<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Game;
use App\Models\Platform;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\DriveFixture;
use Tests\TestCase;

class GameFileTest extends TestCase
{
    use RefreshDatabase;

    private const LINK = 'https://drive.google.com/file/d/_release-42/view?usp=drive_link';

    private const META = [
        'name' => 'Game.zip', 'trashed' => false, 'size' => '123456789',
        'capabilities' => ['canDownload' => true], 'mimeType' => 'application/zip',
    ];

    private array $details;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Storage::fake('public');
        Storage::fake('local');
        Storage::fake('s3');
        DriveFixture::configure();
        $this->details = [
            'title' => 'Sample Game', 'description' => 'First release.', 'release_date' => '2026-01-01',
            'price' => '10.50', 'discount' => 0, 'authorized' => 1, 'downloads_enabled' => 1, 'is_available' => 1,
            'categories' => [Category::factory()->create()->id], 'platforms' => [Platform::factory()->create()->id],
        ];
    }

    private function fakeZip(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'test-token', 'expires_in' => 3600]),
            'https://www.googleapis.com/drive/v3/files/_release-42?*' => function (Request $request) {
                $this->assertTrue($request->hasHeader('Authorization', 'Bearer test-token'));
                if (isset($request['fields'])) {
                    return Http::response(self::META);
                }
                $this->assertSame('media', $request['alt']);
                $this->assertTrue($request->hasHeader('Range', 'bytes=0-3'));

                return Http::response("PK\x03\x04", 206, ['Content-Range' => 'bytes 0-3/123456789']);
            },
        ]);
    }

    public function test_create_with_link_extracts_id_and_details_only_edits_keep_the_file(): void
    {
        $this->fakeZip();
        $this->post('/admin/games', $this->details + [
            'delivery_type' => 'zip', 'download_url' => self::LINK, 'cloud_file_id' => '',
            'cover' => UploadedFile::fake()->image('cover.jpg'),
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/games');
        $game = Game::sole();
        $this->assertSame('link', $game->delivery_type);
        $this->assertSame('_release-42', $game->cloud_file_id);
        $this->assertSame('drive', $game->archiveDisk());
        $this->assertNull($game->archivePath());
        $this->assertNull($game->file_path);
        $this->assertSame(123456789, $game->file_size);
        $this->assertSame(self::LINK, $game->download_url);
        $this->assertNotSame(self::LINK, $game->getRawOriginal('download_url'));
        $this->assertArrayNotHasKey('cloud_file_id', $game->toArray());
        $this->assertEmpty(Storage::disk('local')->allFiles('game_files'));
        $this->assertEmpty(Storage::disk('s3')->allFiles());
        $this->get("/admin/games/$game->id/edit")->assertOk()->assertSee('data-version-editor');
        Http::assertSentCount(3);

        $this->putJson("/admin/games/$game->id", ['description' => 'Edited details.'] + $this->details)->assertOk();
        $game->refresh();
        $this->assertSame('Edited details.', $game->description);
        $this->assertSame('_release-42', $game->cloud_file_id);
        $this->assertSame(self::LINK, $game->download_url);
        $this->assertDatabaseCount('game_versions', 0);
        Http::assertSentCount(3);
    }

    public function test_release_can_use_a_drive_link_or_the_existing_drive_file_without_uploading(): void
    {
        $this->fakeZip();
        $game = Game::factory()->create(['delivery_type' => 'external', 'is_available' => false]);
        $path = "/admin/games/$game->id/version";
        $this->postJson($path, ['version' => '2'])->assertJsonValidationErrors('game_zip');
        $this->postJson($path, ['version' => '2', 'download_url' => self::LINK])
            ->assertJsonValidationErrors('authorized')->assertJsonMissingValidationErrors('game_zip');
        $this->post($path, [
            'version' => '2', 'authorized' => 1, 'download_url' => 'https://drive.google.com/open?id=_release-42',
        ])->assertSessionHasNoErrors();
        $this->assertSame('_release-42', $game->refresh()->cloud_file_id);
        $this->assertSame('drive', $game->archiveDisk());
        $this->assertSame('2', $game->version);
        $this->post($path, ['version' => '3', 'authorized' => 1])->assertSessionHasNoErrors();
        $this->assertSame('3', $game->refresh()->version);
        $this->assertSame('_release-42', $game->driveFileId());
        $this->assertSame(2, $game->versions()->where('disk', 'drive')->count());
        $this->assertEmpty(Storage::disk('local')->allFiles('game_files'));
        Http::assertSentCount(5);
    }

    public function test_bad_cloud_replacements_never_fall_back_to_upload_or_replace_an_existing_file(): void
    {
        $game = Game::factory()->create(['delivery_type' => 'zip', 'file_path' => 'game_files/first.zip']);
        Storage::disk('local')->put($game->file_path, 'existing');
        $path = "/admin/games/$game->id/version";
        $data = ['version' => '2', 'authorized' => 1, 'download_url' => self::LINK];
        Http::fakeSequence()->push(['access_token' => 'test-token', 'expires_in' => 3600])
            ->push(['error' => ['errors' => [['reason' => 'notFound']]]], 404)
            ->push(['capabilities' => ['canDownload' => false]] + self::META)
            ->push(['permissions' => [['type' => 'anyone']]] + self::META)
            ->push(['name' => 'notes.txt'] + self::META)
            ->push(self::META)->push('junk', 206, ['Content-Range' => 'bytes 0-3/123456789']);
        $this->postJson($path, ['download_url' => 'https://drive.google.com/drive/folders/abc'] + $data)
            ->assertJsonValidationErrors('download_url')->assertJsonMissingValidationErrors('game_zip');
        $this->postJson($path, ['cloud_file_id' => 'different.zip'] + $data)->assertJsonValidationErrors('cloud_file_id');
        $this->postJson($path, ['game_zip' => UploadedFile::fake()->create('file.zip')] + $data)
            ->assertJsonValidationErrors('game_zip');
        Http::assertNothingSent();
        foreach (['HTTP 404, notFound', 'canDownload=false', 'Restricted', '.zip file', 'ZIP header'] as $error) {
            $this->postJson($path, $data)->assertJsonValidationErrors('download_url')
                ->assertJsonMissingValidationErrors('game_zip')->assertSee($error);
        }
        $this->assertSame('game_files/first.zip', $game->refresh()->file_path);
        $this->assertNull($game->cloud_file_id);
        $this->assertNull($game->download_url);
        $this->assertDatabaseCount('game_versions', 0);
        $this->post($path, ['version' => '2'])->assertSessionHasNoErrors();
        $this->assertSame('game_files/first.zip', $game->refresh()->file_path);
        $this->assertSame('local', $game->versions()->sole()->disk);
    }

    public function test_switching_to_drive_and_back_preserves_the_original_s3_archive(): void
    {
        $this->fakeZip();
        $game = Game::factory()->create([
            'delivery_type' => 'zip', 'cloud_file_id' => 'old.zip', 'file_path' => 'game-zips/old.zip', 'file_size' => 30,
        ]);
        Storage::disk('s3')->put($game->file_path, "PK\x03\x04".str_repeat('a', 26));
        $edit = "/admin/games/$game->id";
        $this->putJson($edit, ['delivery_type' => 'link', 'download_url' => self::LINK] + $this->details)->assertOk();
        $this->assertSame('_release-42', $game->refresh()->cloud_file_id);
        $this->putJson($edit, ['delivery_type' => 'zip'] + $this->details)->assertOk();
        $this->assertSame('old.zip', $game->refresh()->cloud_file_id);
        $this->assertSame('s3', $game->archiveDisk());
        $this->assertSame(30, $game->file_size);
        $this->assertTrue($game->hasDownload(true));
    }
}
