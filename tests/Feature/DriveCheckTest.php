<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Services\GoogleDrive;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\DriveFixture;
use Tests\TestCase;

class DriveCheckTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = ['access_token' => 'secret-test-token', 'expires_in' => 3600];

    private const FILE = [
        'name' => 'private-sample.zip', 'size' => '22', 'trashed' => false,
        'mimeType' => 'application/zip', 'capabilities' => ['canDownload' => true],
    ];

    private Game $game;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        DriveFixture::configure();
        $this->game = Game::factory()->create([
            'delivery_type' => 'link', 'download_url' => 'https://drive.google.com/file/d/selected-sample/view',
        ]);
    }

    public function test_empty_or_malformed_credentials_are_rejected_before_contacting_google(): void
    {
        Http::fake();
        $path = config('services.google_drive.credentials');
        foreach (['' => 'JSON file is empty', '{' => 'JSON error 4', '{}' => 'Expected a Google service account'] as $contents => $error) {
            file_put_contents($path, $contents);
            $this->assertFalse(GoogleDrive::configured());
            $this->assertFalse($this->game->hasDownload());
            $this->artisan('drive:check')->expectsOutputToContain($error)->assertFailed();
        }
        Http::assertNothingSent();
    }

    public function test_diagnostic_reauthenticates_and_requests_only_the_four_zip_header_bytes(): void
    {
        $path = config('services.google_drive.credentials');
        file_put_contents($path, "\xEF\xBB\xBF".file_get_contents($path));
        Http::fakeSequence()->push(self::TOKEN)->push(self::TOKEN)->push(self::FILE)
            ->push("PK\x05\x06", 206, ['Content-Range' => 'bytes 0-3/22', 'Content-Length' => '4']);
        $this->artisan('drive:check')->assertSuccessful();
        $this->artisan('drive:check', ['--game' => $this->game->id])
            ->expectsOutputToContain('canDownload=true')
            ->expectsOutputToContain('HTTP 206')
            ->doesntExpectOutputToContain('selected-sample')
            ->doesntExpectOutputToContain('private-sample.zip')
            ->doesntExpectOutputToContain('secret-test-token')->assertSuccessful();
        Http::assertSentCount(4);
        Http::assertSent(fn (Request $request) => ($request['alt'] ?? '') === 'media'
            && $request->hasHeader('Range', 'bytes=0-3') && $request->hasHeader('Authorization', 'Bearer secret-test-token'));
        $this->assertDatabaseCount('game_downloads', 0);
        $this->assertDatabaseCount('game_ownerships', 0);
    }

    public function test_oauth_errors_show_the_http_status_and_reason_without_provider_descriptions(): void
    {
        Http::fakeSequence()->push(['error' => 'invalid_grant', 'error_description' => 'sensitive detail'], 400);
        $this->artisan('drive:check', ['--game' => $this->game->id])
            ->expectsOutputToContain('Google OAuth failed (HTTP 400, invalid_grant)')
            ->doesntExpectOutputToContain('sensitive detail')->assertFailed();
        Http::assertSentCount(1);
    }

    public function test_private_sample_link_is_used_without_displaying_it_or_reading_a_full_response(): void
    {
        $disk = Storage::disk('local');
        $this->app->useStoragePath($disk->path(''));
        $disk->put('app/private/drive-sample.txt', "https://drive.google.com/open?id=private-check-file\n");
        Http::fakeSequence()->push(self::TOKEN)->push(self::FILE)->push('unexpected full response', 200);
        $this->artisan('drive:check', ['--sample' => true])
            ->expectsOutputToContain('canDownload=true')
            ->expectsOutputToContain('unexpected byte range (HTTP 200)')
            ->doesntExpectOutputToContain('private-check-file')
            ->doesntExpectOutputToContain('unexpected full response')->assertFailed();
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/files/private-check-file?')
            && $request->hasHeader('Range', 'bytes=0-3'));
        Http::assertSentCount(3);
    }

    public function test_metadata_errors_and_denied_permissions_stop_before_media(): void
    {
        Http::fakeSequence()->push(self::TOKEN)->push(['error' => [
            'errors' => [['reason' => 'notFound']], 'message' => 'sensitive detail',
        ]], 404)->push(self::TOKEN)->push(['capabilities' => ['canDownload' => false]] + self::FILE);
        foreach (['Drive metadata failed (HTTP 404, notFound)', 'canDownload=false'] as $error) {
            $this->artisan('drive:check', ['--game' => $this->game->id])
                ->expectsOutputToContain($error)->doesntExpectOutputToContain('sensitive detail')->assertFailed();
        }
        Http::assertNotSent(fn (Request $request) => isset($request['alt']));
    }

    public function test_range_error_is_sanitized_and_never_falls_back_to_a_full_download(): void
    {
        Http::fakeSequence()->push(self::TOKEN)->push(self::FILE)->push(['error' => [
            'details' => [['reason' => 'SERVICE_DISABLED']], 'message' => 'sensitive detail',
        ]], 403);
        $this->artisan('drive:check', ['--game' => $this->game->id])
            ->expectsOutputToContain('canDownload=true')
            ->expectsOutputToContain('Drive download failed (HTTP 403, SERVICE_DISABLED)')
            ->doesntExpectOutputToContain('sensitive detail')->assertFailed();
        Http::assertSentCount(3);
    }
}
