<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Game;
use App\Models\GameOwnership;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Support\YouTube;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublisherCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_import_archives_fixtures_and_preserves_history_and_admin_changes(): void
    {
        $old = Game::factory()->create(['title' => 'Ashen Crown', 'slug' => 'ashen-crown', 'cover' => '/art/1.webp']);
        $order = Order::factory()->create(['status' => 'paid', 'paid_at' => now()]);
        $payment = Payment::factory()->create(['order_id' => $order->id, 'status' => 'paid']);
        $owner = GameOwnership::create(['game_id' => $old->id, 'user_id' => $order->user_id, 'order_id' => $order->id,
            'purchased_at' => now(), 'status' => 'active', 'download_count' => 3]);

        $this->artisan('games:import-real')->assertSuccessful();
        $game = Game::where('catalog_key', '3240220')->firstOrFail();
        $game->update(['price' => 1234, 'summary' => 'Edited by the shop']);
        $this->artisan('games:import-real')->assertSuccessful();

        $this->assertSame(30, Game::catalog()->count());
        $this->assertFalse($old->refresh()->active);
        $this->assertSame(1234, $game->refresh()->price);
        $this->assertSame('Edited by the shop', $game->summary);
        $this->assertSame($old->id, $owner->fresh()->game_id);
        $this->assertSame(3, $owner->fresh()->download_count);
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertDatabaseCount('game_ownerships', 1);
        $this->assertDatabaseCount('game_images', 120);
        $this->assertDatabaseCount('reviews', 0);
        $this->assertDatabaseCount('game_keys', 0);
        $this->assertSame(['3240220', '1174180', '1551360', '1091500', '2358720'],
            Banner::orderBy('position')->get()->map(fn ($slot) => $slot->game->catalog_key)->all());
        $this->get('/games/ashen-crown')->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee('Ashen Crown')->assertSeeText('Buy Now')->assertDontSeeText('View Details')
            ->assertSee('File temporarily unavailable')->assertDontSee('$0.00');
        $this->actingAs($order->user)->get('/games/ashen-crown')->assertOk()->assertSee('Owned');
        $this->get('/games/'.$game->slug)->assertOk()->assertDontSee('id="platform-order"', false);
        $this->get('/store?max=9.99')->assertDontSee('Grand Theft Auto');
        $this->get('/store?q=RDR2')->assertSee('Red Dead Redemption 2');
        $this->get('/store?q=GTA')->assertSee('San Andreas')->assertSee('Vice City');
        $this->get('/store?show=best')->assertDontSee('Grand Theft Auto');
    }

    public function test_catalog_import_preserves_admin_trash_and_does_not_duplicate_a_game(): void
    {
        $this->artisan('games:import-real')->assertSuccessful();
        $game = Game::where('catalog_key', '3240220')->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->delete("/admin/games/$game->id")->assertSessionHasNoErrors();
        $this->artisan('games:import-real')->assertSuccessful();
        $this->assertSoftDeleted($game);
        $this->assertSame(29, Game::catalog()->count());
        $this->assertSame(30, Game::withTrashed()->count());
    }

    public function test_all_publisher_assets_and_specs_are_present_and_sales_are_locked(): void
    {
        $this->artisan('games:import-real')->assertSuccessful();
        $games = Game::catalog()->with('images')->get();
        $this->assertCount(30, $games->pluck('youtube_video_id')->unique());
        foreach ($games as $game) {
            $this->assertFalse($game->canPurchase());
            $this->assertFalse($game->hasDownload());
            $this->assertNull($game->rating);
            $this->assertCount(4, $game->images);
            $this->assertSame($game->youtube_video_id, YouTube::id($game->trailer_url));
            $this->assertCount(6, $game->minimum_requirements);
            $this->assertCount(6, $game->recommended_requirements);
            $this->assertSame($game->storage_size, $game->minimum_requirements['Storage']);
            foreach ([$game->cover_image, $game->banner_image, ...$game->images->pluck('path')] as $path) {
                foreach ([$path, Game::thumbnail($path)] as $asset) {
                    $this->assertSame('image/webp', getimagesize(public_path($asset))['mime']);
                }
            }
        }
    }

    public function test_inventory_gate_applies_to_cart_direct_buy_and_stale_cart(): void
    {
        $this->artisan('games:import-real')->assertSuccessful();
        $game = Game::firstOrFail();
        $variant = $game->primary();
        $game->update(['price' => 1000]);
        $user = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $item = ['variant' => $variant->id, 'expected' => 1000];
        $this->actingAs($admin)->post('/admin/keys/import', $item + ['authorized' => 1, 'codes' => 'DEMO-12345'])->assertSessionHasErrors('codes');
        $this->actingAs($user)->post('/cart', $item)->assertSessionHasErrors();
        $this->post('/cart', $item + ['buy' => 1])->assertSessionHasErrors();
        $game->update(['is_available' => true, 'delivery_type' => 'key']);
        $this->post('/cart', $item)->assertSessionHasErrors();
        // Isolated test transaction only. This stand-in can never enter the application database.
        $variant->keys()->create(['code' => 'TEST-FIXTURE-ONLY']);
        $this->post('/cart', $item)->assertSessionHasNoErrors();
        $game->update(['is_available' => false]);
        $this->post('/checkout', ['name' => $user->name, 'method' => 'KHQR', 'expected' => 1000])->assertSessionHasErrors('cart');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_trailer_validation_and_admin_preview(): void
    {
        $id = 'g-WKpapqVU8';
        foreach (["https://youtu.be/$id?t=12", "https://www.youtube.com/watch?list=abc&v=$id", "https://www.youtube-nocookie.com/embed/$id", "https://m.youtube.com/shorts/$id"] as $url) {
            $this->assertSame($id, YouTube::id($url));
        }
        foreach (['https://youtu.be/short', "https://youtube.com.invalid/watch?v=$id", "https://youtube.com@invalid.test/embed/$id", "https://youtu.be/$id/extra"] as $url) {
            $this->assertNull(YouTube::id($url));
        }
        Http::fake(['www.youtube.com/*' => ['title' => 'Red Dead Redemption 2 PC Launch Trailer', 'author_name' => 'Rockstar Games']]);
        $url = '/admin/trailer-preview?trailer='.urlencode("https://youtu.be/$id");
        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->getJson($url)->assertOk()->assertJson(['id' => $id]);
        $this->getJson('/admin/trailer-preview?trailer=invalid')->assertUnprocessable();
        Http::assertSentCount(1);
    }

    public function test_admin_cannot_publish_without_rights_and_matching_inventory(): void
    {
        $this->artisan('games:import-real')->assertSuccessful();
        $game = Game::firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $path = '/admin/games/'.$game->id;
        $data = $game->only('title', 'summary', 'description', 'edition', 'developer', 'publisher', 'region', 'discount', 'trailer') + [
            'release_date' => $game->release_date->toDateString(),
            'categories' => $game->categories->modelKeys(), 'platforms' => $game->platforms->modelKeys(),
            'minimum' => $game->minimum_requirements, 'recommended' => $game->recommended_requirements,
            'is_available' => 1, 'delivery_type' => 'key', 'price' => '24.99',
        ];
        $this->put($path, $data)->assertSessionHasErrors('authorized');
        $data['authorized'] = 1;
        $this->put($path, $data)->assertSessionHasErrors('cart');
        $data['delivery_type'] = 'zip';
        $this->put($path, $data)->assertSessionHasErrors('cart');
        $this->assertFalse($game->refresh()->is_available);
        $data['delivery_type'] = 'external';
        $data['is_available'] = 0;
        $data['minimum']['Storage'] = '105 GB SSD required';
        $this->put($path, $data)->assertSessionHasNoErrors();
        $this->assertSame('105 GB SSD required', $game->refresh()->storage_size);
        $this->assertSame($game->minimum_requirements, $game->requirements->minimum);
        $this->assertSame($game->youtube_video_id, YouTube::id($game->trailer));
    }
}
