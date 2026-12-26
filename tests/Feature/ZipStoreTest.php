<?php

namespace Tests\Feature;

use App\Models\FlashSale;
use App\Models\Game;
use App\Models\GameOwnership;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\RealGameSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\DriveFixture;
use Tests\TestCase;
use ZipArchive;

class ZipStoreTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private Game $game;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        Storage::fake('local');
        Storage::fake('s3');
        $this->customer = User::factory()->create();
        $this->seed(RealGameSeeder::class);
        $this->game = Game::where('catalog_key', '3240220')->firstOrFail();
    }

    private function start(Game $game)
    {
        return $this->post("/games/$game->id/download", [
            'variant' => $game->primary()->id, 'expected' => $game->cost,
        ]);
    }

    private function buy(Game $game): Order
    {
        $this->actingAs($this->customer);
        $this->start($game)->assertSessionHasNoErrors();
        $order = Order::latest('id')->firstOrFail();
        $this->get("/orders/$order->id")->assertOk()->assertSee('Waiting for Payment');
        $this->post("/orders/$order->id/simulate")->assertRedirect("/orders/$order->id/success");

        return $order->refresh();
    }

    private function attachArchive(Game $game): void
    {
        $path = 'fixture-'.$game->id.'.zip';
        $zip = new ZipArchive;
        $zip->open(Storage::disk('local')->path($path), ZipArchive::CREATE);
        $zip->addFromString('title.txt', $game->title);
        $zip->close();
        $game->update([
            'file_path' => $path, 'file_size' => Storage::disk('local')->size($path),
            'is_available' => true, 'delivery_type' => 'zip', 'price' => 100,
        ]);
    }

    private function fakeDrive(string $id, int $mediaStatus = 200, array $metadata = []): void
    {
        DriveFixture::configure();
        Http::fake(function (Request $request, array $options) use ($id, $mediaStatus, $metadata) {
            $this->assertFalse($options['allow_redirects']);
            if ($request->url() === 'https://oauth2.googleapis.com/token') {
                $this->assertSame('POST', $request->method());
                $this->assertNotEmpty($request['assertion']);

                return Http::response(['access_token' => 'test-drive-token', 'expires_in' => 3600]);
            }
            $this->assertStringStartsWith("https://www.googleapis.com/drive/v3/files/$id?", $request->url());
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer test-drive-token'));
            $this->assertStringNotContainsString('resourcekey', $request->url());
            if (isset($request['fields'])) {
                return Http::response($metadata + [
                    'name' => 'Release.zip', 'size' => '8', 'trashed' => false,
                    'capabilities' => ['canDownload' => true], 'mimeType' => 'application/zip',
                ]);
            }
            $this->assertSame('media', $request['alt']);
            $this->assertTrue($options['stream']);
            if ($request->hasHeader('Range', 'bytes=0-3')) {
                return Http::response("PK\x03\x04", 206, ['Content-Range' => 'bytes 0-3/8', 'Content-Length' => '4']);
            }
            if ($request->hasHeader('Range')) {
                $this->assertTrue($request->hasHeader('Range', 'bytes=3-7'));

                return Http::response('bytes', 206, ['Content-Range' => 'bytes 3-7/8', 'Content-Length' => '5']);
            }

            return Http::response($mediaStatus === 200 ? 'PK-bytes' : 'private upstream error', $mediaStatus, [
                'Location' => 'https://drive.google.com/private', 'X-Goog-Private' => 'test-drive-token',
            ]);
        });
    }

    public function test_imported_games_wait_for_an_admin_download_source(): void
    {
        $this->artisan('games:import-real')->assertSuccessful();
        $this->assertEmpty(Storage::disk('local')->allFiles());
        foreach (Game::catalog()->get() as $game) {
            $this->assertNull($game->file_path);
            $this->assertNull($game->download_url);
            $this->assertFalse($game->canPurchase());
            $this->get('/games/'.$game->slug)->assertOk()->assertDontSee("/games/$game->id/download")
                ->assertDontSee('Demo ZIP')->assertSee('File temporarily unavailable')->assertDontSee($game->official_url, false);
        }
        $this->get('/')->assertOk()->assertDontSee('store.steampowered.com')->assertDontSee('minecraft.net');
        $this->get('/store')->assertDontSee('Test QR checkout')->assertDontSee('Demo ZIP')
            ->assertSeeText('Buy Now')->assertDontSeeText('View Details')->assertDontSee('data-zip-checkout');
        $this->get('/checkout/demo')->assertNotFound();
        $this->get('/search?q=GTA', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSeeText('Buy Now')
            ->assertDontSeeText('View Details')->assertDontSee('data-zip-game');
    }

    public function test_paid_game_switches_from_buy_now_to_download_after_purchase(): void
    {
        $game = $this->game;
        $this->attachArchive($game);
        $details = '/games/'.$game->slug;
        $platform = $game->primary()->platform_id;
        $this->get('/')->assertOk()->assertSee('href="'.$details.'" data-game-link', false)->assertSeeText('Buy Now')
            ->assertDontSee('data-zip-checkout')->assertDontSee('data-download-game');
        $this->get('/store?platform='.$platform.'&q=GTA5', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee('href="'.$details.'?platform='.$platform.'" data-game-link', false)->assertSeeText('Buy Now')
            ->assertDontSee('data-zip-checkout');
        $this->get($details)->assertOk()->assertSee('data-zip-checkout')->assertSeeText('Buy Now')
            ->assertDontSee('data-free-download');
        $this->assertDatabaseCount('orders', 0);

        $this->buy($game);
        $this->get('/store?q=GTA5')->assertOk()->assertSee('Owned')
            ->assertSee('href="'.$details.'" data-game-link', false)->assertSeeText('Download')
            ->assertDontSeeText('Buy Now')->assertDontSee('data-download-game');
        $this->get($details)->assertOk()->assertSee('View in Library')->assertSee('data-download-game="'.$game->id.'"', false)
            ->assertDontSee('data-zip-checkout')->assertSeeText('Download');
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('game_downloads', 0);
    }

    public function test_each_title_can_be_paid_for_once_and_its_zip_matches_the_library(): void
    {
        foreach (Game::catalog()->get() as $index => $game) {
            if ($index % 8 === 0) {
                $this->travel(61)->seconds();
            }
            $this->attachArchive($game);
            $order = $this->buy($game);
            $this->assertSame(100, $order->total);
            $this->assertSame('paid', $order->payment->status);
            $this->assertTrue($this->customer->ownsGame($game->id));
            $link = $this->postJson("/library/$game->id/download-link")->assertOk()->json('url');
            $this->assertSame(Storage::disk('local')->get($game->file_path), $this->get($link)->assertDownload($game->archiveName())->streamedContent());
            $this->start($game)->assertRedirect();
        }
        $this->assertDatabaseCount('orders', 30);
        $this->assertDatabaseCount('game_ownerships', 30);
        $this->assertDatabaseCount('game_downloads', 30);
    }

    public function test_flash_sale_and_disabled_file_use_the_same_checkout_checks(): void
    {
        $game = $this->game;
        $this->attachArchive($game);
        FlashSale::factory()->create(['game_id' => $game->id, 'percent' => 50]);
        $this->get('/store?show=flash')->assertOk()->assertSee('$0.50')
            ->assertSee('href="/games/'.$game->slug.'" data-game-link', false)->assertSeeText('Buy Now')
            ->assertDontSee("/games/$game->id/download");
        $this->get('/')->assertOk()->assertSee('Flash Sale')->assertSee('Buy Now');
        $this->actingAs($this->customer);
        $game->update(['downloads_enabled' => false]);
        $this->start($game)->assertSessionHasErrors('cart');
        $this->assertDatabaseCount('orders', 0);
        $game->update(['downloads_enabled' => true]);
        $order = $this->buy($game);
        $this->assertSame(50, $order->total);
    }

    public function test_guest_returns_to_selected_game_then_owner_gets_the_uploaded_archive(): void
    {
        $g = $this->game;
        $this->attachArchive($g);
        $this->start($g)->assertRedirect('/login');
        $this->post('/login', ['email' => $this->customer->email, 'password' => 'password'])->assertRedirect('/games/'.$g->slug);
        $this->assertDatabaseCount('orders', 0);
        $order = $this->buy($g);
        $this->assertFalse((bool) $order->items->first()->is_demo_zip);
        $this->get("/orders/$order->id/success")->assertOk()->assertDontSee('Demo ZIP');
        $this->get('/account/library')->assertOk()->assertDontSee('Demo ZIP')->assertSee('Download');
        $link = $this->postJson("/library/$g->id/download-link")->assertOk()->json('url');
        $this->get($link)->assertDownload($g->archiveName());
        $this->assertStringStartsNotWith('DEMO-', $g->archiveName());
        $this->start($g)->assertRedirect();
        $this->assertDatabaseCount('orders', 1);
        $g->update(['downloads_enabled' => false]);
        $this->get('/store?q=GTA5')->assertSeeText('Download')->assertDontSeeText('Buy Now');
        $this->get($link)->assertNotFound();
        $this->postJson("/library/$g->id/download-link")->assertNotFound();
        $this->get('/games/'.$g->slug)->assertSee('File temporarily unavailable')->assertSeeText('Unavailable')
            ->assertDontSee('data-download-game')->assertDontSee('data-zip-checkout');
        $g->update(['downloads_enabled' => true]);
        config(['payments.mode' => 'live']);
        $this->assertTrue($g->hasDownload());
        $this->get($link)->assertForbidden();
        $this->get('/store')->assertDontSee('Demo ZIP')->assertSee('File temporarily unavailable');
    }

    public function test_coming_soon_pauses_new_downloads_and_preserves_owners_access(): void
    {
        $game = $this->game;
        $this->attachArchive($game);
        $this->buy($game);
        $game->update(['is_coming_soon' => true]);
        $this->get('/games/'.$game->slug)->assertSee('data-download-game="'.$game->id.'"', false);
        $url = $this->postJson("/library/$game->id/download-link")->assertOk()->json('url');
        $this->get($url)->assertDownload($game->archiveName());

        $this->actingAs(User::factory()->create());
        $path = "/games/$game->id/download";
        $this->postJson($path, ['variant' => $game->primary()->id, 'expected' => $game->cost])
            ->assertJsonValidationErrors('cart');
        $game->update(['price' => 0, 'is_free' => true, 'is_available' => false]);
        $this->assertFalse($game->canClaimFree());
        $this->postJson($path)->assertJsonValidationErrors('cart');
        $this->get('/store?q=GTA5')->assertSeeText('Coming Soon')->assertDontSeeText('Download');
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('game_ownerships', 1);
    }

    public function test_free_drive_game_is_claimed_once_and_never_creates_a_payment(): void
    {
        $this->fakeDrive('qa_id-1');
        $game = $this->game;
        $game->update([
            'delivery_type' => 'link', 'download_url' => 'https://drive.google.com/file/d/qa_id-1/view?usp=sharing&resourcekey=abc-3',
            'price' => 0, 'is_free' => true, 'is_available' => false,
        ]);
        $path = "/games/$game->id/download";
        $this->get('/store?q=GTA5')->assertOk()->assertSee('Free')
            ->assertSee('href="/games/'.$game->slug.'" data-game-link', false)->assertSeeText('Download')
            ->assertDontSeeText('Buy Now')->assertDontSee('data-free-download')->assertDontSee('drive.google.com');
        $this->get('/search?q=GTA5', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertSeeText('Download')->assertDontSeeText('Buy Now');
        $this->withSession(['locale' => 'km'])->get('/store?q=GTA5')
            ->assertSeeText('ទាញយក')->assertDontSeeText('ទិញឥឡូវ');
        $this->withSession(['locale' => 'en']);
        $this->get('/games/'.$game->slug)->assertOk()->assertSee('data-free-download', false)->assertSee('Free')
            ->assertDontSee('drive.google.com')->assertDontSee('data-zip-checkout');
        $this->post($path)->assertRedirect('/login');
        $this->assertDatabaseCount('game_ownerships', 0);
        $this->actingAs($this->customer);
        $first = $this->postJson($path)->assertOk()->assertJsonPath('hosted', false)->assertDontSee('drive.google.com')->json('url');
        $this->assertSame('PK-bytes', $this->get($first)->assertDownload('Release.zip')->assertHeader('Referrer-Policy', 'no-referrer')->streamedContent());
        $this->post($path)->assertRedirect();
        $this->get('/account/library')->assertOk()->assertSee($game->title)->assertSee('Date added')->assertDontSee('drive.google.com');
        $this->assertDatabaseHas('game_ownerships', [
            'game_id' => $game->id, 'user_id' => $this->customer->id, 'order_id' => null, 'is_free' => true, 'download_count' => 1,
        ]);
        $this->assertDatabaseCount('game_ownerships', 1);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->actingAs(User::factory()->create())->get($first)->assertForbidden();
        $game->update(['downloads_enabled' => false]);
        $this->actingAs($this->customer)->get($first)->assertNotFound();
        $game->update(['downloads_enabled' => true, 'is_free' => false, 'price' => 1000, 'is_available' => true]);
        $this->travel(16)->minutes();
        $this->get($first)->assertForbidden();
        $repeat = $this->postJson("/library/$game->id/download-link")->assertOk()->json('url');
        $this->get($repeat)->assertDownload('Release.zip');
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/admin/ownerships')->assertOk()->assertSee('Free');
    }

    public function test_link_with_no_price_is_private_until_the_admin_explicitly_offers_it_for_free(): void
    {
        $this->fakeDrive('qa_item');
        $game = $this->game;
        $admin = User::factory()->create(['role' => 'admin']);
        $game->update([
            'delivery_type' => 'link', 'download_url' => 'https://drive.google.com/open?id=qa_item',
            'price' => 0, 'is_available' => false,
        ]);
        $testUrl = "/admin/games/$game->id/test-download";
        $this->actingAs($admin)->get($testUrl)->assertDownload('Release.zip')->assertHeaderMissing('Location');
        $this->assertDatabaseCount('game_downloads', 0);
        $this->actingAs($this->customer)->get($testUrl)->assertForbidden();
        $this->get('/games/'.$game->slug)->assertSee('Not for sale')->assertSeeText('Unavailable')
            ->assertDontSee('data-zip-checkout')->assertDontSee('data-free-download')->assertDontSee('drive.google.com');
        $fake = ['is_free' => 1, 'expected' => 0, 'variant' => $game->primary()->id];
        $this->postJson("/games/$game->id/download", $fake)->assertUnprocessable();
        $game->update(['price' => 500, 'is_available' => true]);
        $this->postJson("/games/$game->id/download", $fake)->assertUnprocessable();
        $this->postJson("/library/$game->id/download-link")->assertForbidden();
        $this->assertDatabaseCount('game_ownerships', 0);
        $this->assertDatabaseCount('orders', 0);
        $game->update(['downloads_enabled' => false]);
        $this->actingAs($admin)->get($testUrl)->assertNotFound();
    }

    public function test_drive_streams_only_to_the_paid_account_and_allows_unlimited_new_links_until_refund(): void
    {
        $this->fakeDrive('private-file');
        $game = $this->game;
        $admin = User::factory()->create(['role' => 'admin']);
        $edit = "/admin/games/$game->id";
        $data = $game->only('title', 'summary', 'discount') + [
            'release_date' => $game->release_date->toDateString(),
            'platforms' => $game->platforms->modelKeys(), 'categories' => $game->categories->modelKeys(),
            'delivery_type' => 'link', 'is_available' => 1, 'price' => '5.00', 'authorized' => 1,
            'downloads_enabled' => 1, 'download_url' => 'https://drive.google.com/file/d/private-file/view?usp=sharing',
        ];
        $this->actingAs($admin);
        foreach ([
            'https://drive.google.com/drive/folders/123', 'https://drive.google.com/uc?id=wrong%2Fid',
            'https://drive.google.com:8000/open?id=test', 'https://www.googleapis.com/drive/v3/files/test?key=example',
        ] as $bad) {
            $this->putJson($edit, ['download_url' => $bad] + $data)->assertJsonValidationErrors('download_url');
        }
        $credentials = config('services.google_drive.credentials');
        $disk = Storage::disk('local');
        config(['services.google_drive.credentials' => $disk->path('invalid.json')]);
        $disk->put('invalid.json', '');
        $this->putJson($edit, $data)->assertJsonValidationErrors('download_url')->assertSee('JSON file is empty');
        $disk->put('invalid.json', '{"api_key":"placeholder"}');
        $this->putJson($edit, $data)->assertJsonValidationErrors('download_url')->assertDontSee('placeholder');
        config(['services.google_drive.credentials' => $credentials]);
        Http::assertNothingSent();
        $this->putJson($edit, $data)->assertOk();
        $game->refresh();
        $this->assertNotSame($data['download_url'], $game->getRawOriginal('download_url'));
        $this->assertArrayNotHasKey('download_url', $game->toArray());
        $requestLink = "/library/$game->id/download-link";
        $this->actingAs($this->customer)->postJson($requestLink)->assertForbidden();
        $this->start($game)->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->postJson($requestLink)->assertForbidden();
        $this->post("/orders/$order->id/simulate")->assertRedirect("/orders/$order->id/success");
        foreach (["/orders/$order->id/success", '/account/library'] as $page) {
            $this->get($page)->assertOk()->assertSee("data-download-game=\"$game->id\"", false)
                ->assertSee('Unlimited downloads')->assertDontSee('private-file')->assertDontSee('drive.google.com');
        }
        $link = $this->postJson($requestLink)->assertOk()->assertJsonPath('hosted', false)
            ->assertDontSee('private-file')->assertDontSee('test-drive-token')->json('url');
        $this->assertMatchesRegularExpression('~/downloads/file/\d+/\d+/[a-z0-9-]+\.zip$~', parse_url($link, PHP_URL_PATH));
        $requests = Http::recorded()->count();
        auth()->logout();
        $this->get($link)->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get($link)->assertForbidden();
        $this->postJson($requestLink)->assertForbidden();
        $this->actingAs($this->customer)->get($link.'&edited=1')->assertForbidden();
        $this->get(preg_replace('~/[^/]+\.zip\?~', '/changed.zip?', $link))
            ->assertForbidden()->assertHeaderMissing('Content-Disposition')
            ->assertSeeText('Download unavailable')->assertSeeText('Go to My Library');
        Http::assertSentCount($requests);
        $this->call('HEAD', $link)->assertOk()->assertHeader('Content-Length', '8')
            ->assertHeader('Content-Type', 'application/zip');
        $this->assertDatabaseCount('game_downloads', 0);
        $download = $this->get($link)->assertOk()->assertDownload('Release.zip')
            ->assertHeader('Content-Type', 'application/zip')
            ->assertHeaderMissing('Location')->assertHeaderMissing('X-Goog-Private')
            ->assertHeader('Content-Length', '8')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame('PK-bytes', $download->streamedContent());
        $this->get($link, ['Range' => 'bytes=100-'])->assertStatus(416)->assertHeader('Content-Range', 'bytes */8');
        $this->assertDatabaseCount('game_downloads', 1);
        $partial = $this->get($link, ['Range' => 'bytes=3-'])->assertStatus(206)
            ->assertHeader('Content-Type', 'application/zip')
            ->assertHeader('Content-Range', 'bytes 3-7/8')->assertHeader('Content-Length', '5');
        $this->assertSame('bytes', $partial->streamedContent());
        $this->assertCount(1, Http::recorded(fn (Request $request) => $request->url() === 'https://oauth2.googleapis.com/token'));

        $this->travel(16)->minutes();
        $this->get($link)->assertForbidden();
        $game->update(['active' => false, 'is_available' => false]);
        $order->ownerships()->update(['download_count' => 10000]);
        $next = $this->postJson($requestLink)->assertOk()->json('url');
        $this->assertNotSame($link, $next);
        $this->assertSame('PK-bytes', $this->get($next)->assertDownload('Release.zip')->streamedContent());
        $this->assertSame(10001, $order->ownerships()->sole()->download_count);
        $this->assertDatabaseCount('orders', 1);
        $this->actingAs($admin)->post("/admin/orders/$order->id/refund", ['verified' => 1, 'note' => 'Returned'])
            ->assertSessionHasNoErrors();
        $requests = Http::recorded()->count();
        $this->actingAs($this->customer)->get($next)->assertForbidden();
        $this->postJson($requestLink)->assertForbidden();
        Http::assertSentCount($requests);
    }

    public function test_drive_failures_do_not_redirect_expose_provider_errors_or_count_downloads(): void
    {
        $this->fakeDrive('hidden', 403);
        $game = $this->game;
        $game->update([
            'delivery_type' => 'link', 'download_url' => 'https://drive.google.com/uc?export=download&id=hidden',
            'price' => 500, 'is_available' => true,
        ]);
        $order = $this->buy($game);
        $url = $this->postJson("/library/$game->id/download-link")->assertOk()->json('url');
        $this->get($url)->assertStatus(503)->assertHeaderMissing('Location')
            ->assertHeaderMissing('Content-Disposition')->assertSeeText('File temporarily unavailable')
            ->assertSeeText('Go to My Library')->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertDontSee('private upstream error')->assertDontSee('test-drive-token');
        config(['services.google_drive.credentials' => null]);
        $this->assertFalse($game->canPurchase());
        $this->get($url)->assertNotFound()->assertHeaderMissing('Location');
        $this->postJson("/library/$game->id/download-link")->assertNotFound();
        $this->assertDatabaseCount('game_downloads', 0);
        $this->assertSame(0, $order->ownerships()->sole()->download_count);
    }

    public function test_inaccessible_drive_files_cannot_be_sold_through_buy_now_or_cart(): void
    {
        $this->fakeDrive('locked', metadata: ['capabilities' => ['canDownload' => false]]);
        $game = $this->game;
        $game->update([
            'delivery_type' => 'link', 'download_url' => 'https://drive.usercontent.google.com/download?id=locked',
            'price' => 500, 'is_available' => true,
        ]);
        $this->actingAs($this->customer);
        $this->start($game)->assertSessionHasErrors('cart');
        $this->postJson('/cart', ['variant' => $game->primary()->id])->assertOk();
        $this->post('/checkout', ['name' => $this->customer->name, 'method' => 'KHQR', 'expected' => 500])
            ->assertSessionHasErrors('cart');
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('cart_items', 1);
    }

    public function test_drive_rejects_public_sharing_when_reported_by_google(): void
    {
        $this->fakeDrive('public', metadata: ['permissions' => [['type' => 'anyone']]]);
        $game = $this->game;
        $game->update([
            'delivery_type' => 'link', 'download_url' => 'https://drive.google.com/file/d/public/view',
            'price' => 500, 'is_available' => true,
        ]);
        $this->actingAs($this->customer);
        $this->start($game)->assertSessionHasErrors('cart');
        $this->assertDatabaseCount('orders', 0);
        Http::assertNotSent(fn (Request $request) => isset($request['alt']));
    }

    public function test_admin_link_is_private_until_payment_and_rechecked_on_every_download(): void
    {
        $game = $this->game;
        $admin = User::factory()->create(['role' => 'admin']);
        $edit = "/admin/games/$game->id";
        $destination = 'https://files.example.org/open?id=game%2B123&v=4#file';
        $data = $game->only('title', 'summary', 'description', 'developer', 'publisher', 'region', 'discount') + [
            'release_date' => $game->release_date->toDateString(),
            'platforms' => $game->platforms->modelKeys(), 'categories' => $game->categories->modelKeys(),
            'delivery_type' => 'link', 'is_available' => 1, 'price' => '9.50',
            'downloads_enabled' => 1, 'download_url' => $destination,
        ];
        $this->actingAs($this->customer)->put($edit, $data)->assertForbidden();
        $this->actingAs($admin)->put($edit, $data)->assertSessionHasErrors('authorized');
        $data['authorized'] = 1;
        foreach (['', 'http://files.example.org/file', 'https://name:pass@example.org/file', 'javascript:alert(1)', 'https://localhost/file'] as $bad) {
            $this->put($edit, ['download_url' => $bad] + $data)->assertSessionHasErrors('download_url');
        }
        $this->put($edit, $data)->assertSessionHasNoErrors();
        $game->refresh();
        $this->assertNotSame($destination, $game->getRawOriginal('download_url'));
        $this->assertArrayNotHasKey('download_url', $game->toArray());
        $this->assertTrue($game->hasDownload());
        $this->assertNull($game->file_path);
        $this->assertTrue($game->primary()->isDigitalUnlimited());
        $this->actingAs($this->customer)->get('/games/'.$game->slug)->assertSee('$9.50')->assertDontSee('files.example.org');
        $requestLink = "/library/$game->id/download-link";
        $this->postJson($requestLink)->assertForbidden();
        $order = $this->buy($game);
        $this->assertSame(950, $order->total);
        $this->get('/account/library')->assertSee('Download link')->assertDontSee('files.example.org');
        $link = $this->postJson($requestLink)->assertOk()->assertJsonPath('hosted', true)->assertDontSee('files.example.org')->json('url');
        $this->get($link)->assertRedirect($destination)->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertSame(1, $order->ownerships->first()->download_count);
        $this->actingAs(User::factory()->create())->get($link)->assertForbidden();
        $this->actingAs($admin)->put($edit, ['downloads_enabled' => 0] + $data)->assertSessionHasNoErrors();
        $this->actingAs($this->customer)->get($link)->assertNotFound();
        $new = 'https://drive.example.org/new';
        $this->actingAs($admin)->put($edit, ['download_url' => $new] + $data)->assertSessionHasNoErrors();
        $fresh = $this->actingAs($this->customer)->postJson($requestLink)->json('url');
        $this->get($fresh)->assertRedirect($new);
        $this->travel(16)->minutes();
        $this->get($fresh)->assertForbidden();
        $this->postJson($requestLink)->assertOk();
        $this->assertDatabaseCount('orders', 1);
        $order->ownerships()->update(['status' => 'refunded']);
        $this->postJson($requestLink)->assertForbidden();
    }

    public function test_private_cloud_release_authorization_size_name_and_stale_demo_link(): void
    {
        $g = $this->game;
        $this->attachArchive($g);
        $order = $this->buy($g);
        $old = $this->postJson("/library/$g->id/download-link")->json('url');
        // Reproduce a sample purchase recorded before demo delivery was retired.
        $order->items()->update(['is_demo_zip' => true]);
        $order->ownerships()->update(['is_demo_zip' => true]);
        $bytes = Storage::disk('local')->get($g->file_path);
        Storage::disk('s3')->put('game-zips/qa-release.zip', $bytes);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $path = "/admin/games/$g->id/version";
        $data = ['version' => '2.0', 'cloud_file_id' => 'qa-release.zip'];
        $this->post($path, $data)->assertSessionHasErrors('authorized');
        $data['authorized'] = 1;
        $this->post($path, ['cloud_file_id' => '../wrong'] + $data)->assertSessionHasErrors('cloud_file_id');
        $this->post($path, ['file_size' => 1] + $data)->assertSessionHasErrors('file_size');
        $this->post($path, $data)->assertSessionHasNoErrors();
        $g->refresh();
        $this->assertSame(strlen($bytes), $g->file_size);
        $this->assertSame('s3', $g->archiveDisk());
        $this->assertFalse($g->usesDownloadLink());
        $settings = $g->only('title', 'summary', 'description', 'edition', 'developer', 'publisher', 'region', 'discount', 'trailer') + [
            'release_date' => $g->release_date->toDateString(), 'categories' => $g->categories->modelKeys(),
            'platforms' => $g->platforms->modelKeys(), 'minimum' => $g->minimum_requirements, 'recommended' => $g->recommended_requirements,
            'authorized' => 1, 'is_available' => 1, 'delivery_type' => 'zip', 'price' => '14.00',
            'downloads_enabled' => 1, 'download_filename' => 'QA-Release.zip',
        ];
        $this->put("/admin/games/$g->id", ['download_filename' => '../bad.zip'] + $settings)->assertSessionHasErrors('download_filename');
        $this->put("/admin/games/$g->id", $settings)->assertSessionHasNoErrors();
        $this->actingAs($this->customer);
        $this->get($old)->assertForbidden();
        $this->postJson("/library/$g->id/download-link")->assertForbidden();
        $this->buy($g->refresh());
        $link = $this->postJson("/library/$g->id/download-link")->assertOk()->json('url');
        $this->assertStringNotContainsString('qa-release.zip', $link);
        $this->assertSame($bytes, $this->get($link)->assertDownload('QA-Release.zip')->streamedContent());
        $this->assertCount(1, GameOwnership::active()->get());
        $this->actingAs(User::factory()->create())->get($link)->assertForbidden();
        Storage::disk('s3')->delete('game-zips/qa-release.zip');
        $this->actingAs($this->customer)->get($link)->assertNotFound();
    }
}
