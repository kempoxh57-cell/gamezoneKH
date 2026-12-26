<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Game;
use App\Models\GameDownload;
use App\Models\GameOwnership;
use App\Models\GamePlatform;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Platform;
use App\Models\SystemRequirement;
use App\Models\User;
use App\Notifications\StoreNotice;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class LifetimeOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $customer;

    private Game $game;

    private GamePlatform $variant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('public');
        Storage::fake('local');

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->customer = User::factory()->create();

        $zipPath = 'game_files/seed/game-v1.zip';
        Storage::disk('local')->put($zipPath, 'PK-GAME-V1-BINARY-CONTENT');

        $this->game = Game::factory()->create([
            'title' => 'Cyber Blade KH',
            'price' => 2500,
            'discount' => 0,
            'version' => '1.0.0',
            'file_path' => $zipPath,
            'file_size' => strlen('PK-GAME-V1-BINARY-CONTENT'),
            'active' => true,
        ]);

        $platform = Platform::factory()->create(['name' => 'Windows PC']);
        $this->variant = GamePlatform::create([
            'game_id' => $this->game->id,
            'platform_id' => $platform->id,
        ]);
    }

    private function archive(string $name = 'Play.html'): UploadedFile
    {
        $zip = new ZipArchive;
        $path = tempnam(sys_get_temp_dir(), 'gzk');
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString($name, 'GameZone test build');
        $zip->close();
        $file = UploadedFile::fake()->createWithContent('release.zip', file_get_contents($path));
        unlink($path);

        return $file;
    }

    private function completePurchaseFor(User $user): Order
    {
        $this->actingAs($user)->postJson('/cart', ['variant' => $this->variant->id])->assertOk();
        $this->post('/checkout', ['name' => $user->name, 'method' => 'KHQR', 'expected' => 2500])->assertSessionHasNoErrors();
        $order = Order::latest('id')->firstOrFail();

        $this->post("/orders/$order->id/simulate")->assertRedirect("/orders/$order->id/success");

        return $order->fresh();
    }

    public function test_game_ownerships_schema_and_unique_constraint(): void
    {
        $columns = Schema::getColumnListing('game_ownerships');
        foreach (['id', 'user_id', 'game_id', 'order_id', 'purchased_at', 'download_count', 'last_downloaded_at', 'status', 'created_at', 'updated_at'] as $col) {
            $this->assertContains($col, $columns);
        }
        $this->assertNotContains('expires_at', $columns);

        $order = $this->completePurchaseFor($this->customer);

        $this->expectException(UniqueConstraintViolationException::class);
        GameOwnership::create([
            'user_id' => $this->customer->id,
            'game_id' => $this->game->id,
            'order_id' => $order->id,
            'purchased_at' => now(),
            'download_count' => 0,
            'status' => 'active',
        ]);
    }

    public function test_smart_purchase_button_and_server_duplicate_prevention(): void
    {
        $this->actingAs($this->customer)
            ->get('/games/'.$this->game->slug)
            ->assertOk()
            ->assertSeeText('Buy Now')
            ->assertSee('data-zip-checkout')
            ->assertSee('Add to Cart')
            ->assertDontSee('View in Library');

        $order = $this->completePurchaseFor($this->customer);

        $this->actingAs($this->customer)
            ->get('/orders/'.$order->id.'/success')
            ->assertOk()
            ->assertSee('Lifetime Ownership Unlocked')
            ->assertSee('Payment Successful!')
            ->assertSee('Download')
            ->assertSee('Go to My Library');

        $this->actingAs($this->customer)
            ->get('/games/'.$this->game->slug)
            ->assertOk()
            ->assertSee('Owned')
            ->assertSee('Download')
            ->assertSee('View in Library')
            ->assertDontSee('Buy Now')
            ->assertDontSee('Add to Cart');

        $this->actingAs($this->customer)
            ->postJson('/cart', ['variant' => $this->variant->id])
            ->assertUnprocessable();
    }

    public function test_my_library_unlimited_signed_downloads_expiry_and_security(): void
    {
        $order = $this->completePurchaseFor($this->customer);

        $this->actingAs($this->customer)
            ->get('/account/library')
            ->assertOk()
            ->assertSee('Cyber Blade KH')
            ->assertSee('Lifetime Access')
            ->assertSee('v1.0.0')
            ->assertSee('Download')
            ->assertSee('View Game Details')
            ->assertSee('Never downloaded');

        $this->actingAs($this->customer)
            ->get('/account/library?q=Cyber&filter=not_downloaded&sort=title')
            ->assertOk()
            ->assertSee('Cyber Blade KH');

        $this->actingAs($this->customer)
            ->get('/account/library?q=NonExistentGame')
            ->assertOk()
            ->assertDontSee('Cyber Blade KH');

        // Generate fresh 15-min signed URL and download multiple times
        $res1 = $this->actingAs($this->customer)
            ->postJson('/library/'.$this->game->id.'/download-link')
            ->assertOk()
            ->assertJsonPath('expires_in_minutes', 15);
        $signedUrl1 = $res1->json('url');
        $this->assertNotSame($signedUrl1, $this->postJson('/library/'.$this->game->id.'/download-link')->json('url'));
        $this->head($signedUrl1)->assertOk();
        $this->assertDatabaseCount('game_downloads', 0);

        // Unauthorized user cannot use owner's shared signed URL
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get($signedUrl1)->assertForbidden();

        // Unauthenticated guest cannot download
        $this->post('/logout');
        $this->get($signedUrl1)->assertRedirect('/login');

        // Owner logs back in (new session / PC / Windows reinstall simulation) and downloads
        $this->actingAs($this->customer);
        $download1 = $this->get($signedUrl1);
        $download1->assertOk();
        $this->assertSame('PK-GAME-V1-BINARY-CONTENT', $download1->streamedContent());

        // Unlimited re-download #2 with a fresh signed URL
        $signedUrl2 = $this->postJson('/library/'.$this->game->id.'/download-link')->assertOk()->json('url');
        $this->get($signedUrl2)->assertOk();

        $ownership = GameOwnership::where('user_id', $this->customer->id)->where('game_id', $this->game->id)->firstOrFail();
        $this->assertSame(2, $ownership->download_count);
        $this->assertNotNull($ownership->last_downloaded_at);
        $this->assertDatabaseCount('game_downloads', 2);
        $this->getJson('/library/'.$this->game->id.'/stats')->assertJson(['count' => 2, 'total' => 2]);

        // Signed URL expires after 15 minutes, but ownership NEVER expires
        $this->travel(16)->minutes();
        $this->get($signedUrl2)->assertForbidden();

        // Automatically generate a fresh URL for download #3
        $signedUrl3 = $this->postJson('/library/'.$this->game->id.'/download-link')->assertOk()->json('url');
        $this->get($signedUrl3)->assertOk();
        $this->assertSame(3, $ownership->fresh()->download_count);

        // ZIP file stays in private storage, never on public disk
        Storage::disk('public')->assertMissing($this->game->file_path);
        $this->assertSame($order->id, $ownership->order_id);
    }

    public function test_game_updates_notify_owners_and_archived_games_stay_accessible(): void
    {
        Notification::fake();
        $this->completePurchaseFor($this->customer);

        Notification::fake();
        $zipUpload = $this->archive();
        $contents = $zipUpload->get();
        $this->actingAs($this->admin)
            ->post("/admin/games/{$this->game->id}/version", [
                'version' => '2.0.0',
                'game_zip' => $zipUpload,
                'release_notes' => 'Added Phnom Penh DLC and bug fixes.',
            ])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($this->customer, StoreNotice::class);
        $this->assertSame('2.0.0', $this->game->fresh()->version);

        // Owner sees New Update Available badge in library
        $this->actingAs($this->customer)
            ->get('/account/library')
            ->assertOk()
            ->assertSee('v2.0.0')
            ->assertSee('data-update-badge')
            ->assertSee('New Update Available')
            ->assertSee('Added Phnom Penh DLC');

        // Owner downloads latest version for free
        $signedUrl = $this->postJson('/library/'.$this->game->id.'/download-link')->assertOk()->json('url');
        $response = $this->get($signedUrl)->assertOk();
        $this->assertSame($contents, $response->streamedContent());

        // Badge clears once latest version is downloaded
        $this->actingAs($this->customer)
            ->get('/account/library')
            ->assertOk()
            ->assertDontSee('data-update-badge');

        // Admin archives the game
        $this->actingAs($this->admin)->post("/admin/games/{$this->game->id}/archive")->assertRedirect();
        $this->assertFalse($this->game->fresh()->active);

        // Non-owner gets 404 on archived game
        $nonOwner = User::factory()->create();
        $this->actingAs($nonOwner)->get('/games/'.$this->game->slug)->assertNotFound();

        // Existing owner retains access to archived game detail, library, and downloads
        $this->actingAs($this->customer)->get('/games/'.$this->game->slug)->assertOk()->assertSee('Archived');
        $this->actingAs($this->customer)->get('/account/library')->assertOk()->assertSee('Cyber Blade KH');
        $archivedDownload = $this->postJson('/library/'.$this->game->id.'/download-link')->assertOk()->json('url');
        $this->get($archivedDownload)->assertOk();
    }

    public function test_only_admins_can_trash_and_restore_a_game_without_revoking_ownership(): void
    {
        $game = $this->game;
        $adminUrl = "/admin/games/$game->id";
        $linkUrl = "/library/$game->id/download-link";
        $game->bannerSlot()->create(['active' => true, 'position' => 1]);
        $this->delete($adminUrl)->assertRedirect('/login');
        $order = $this->completePurchaseFor($this->customer);
        $link = $this->postJson($linkUrl)->assertOk()->json('url');
        $this->delete($adminUrl)->assertForbidden();
        $this->assertNotSoftDeleted($game);

        $this->actingAs($this->admin)->postJson('/cart', ['variant' => $this->variant->id])->assertOk();
        $this->actingAs($this->admin)->get('/admin/games')->assertOk()
            ->assertSee('Delete Cyber Blade KH')->assertSee('data-confirm');
        $this->from('/admin/games')->delete($adminUrl)->assertRedirect('/admin/games')->assertSessionHasNoErrors();
        $this->assertSoftDeleted($game);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $this->admin->id, 'action' => 'DELETE', 'subject' => ltrim($adminUrl, '/')]);
        $this->get('/admin/games')->assertDontSeeText('Cyber Blade KH');
        $this->get('/admin/games?trash=1&q=Cyber')->assertOk()->assertSeeText('Cyber Blade KH')->assertSeeText('Restore as archived');
        $this->get("$adminUrl/edit")->assertNotFound();
        $this->post("$adminUrl/archive")->assertNotFound();
        $this->get('/admin/banners')->assertOk();
        $this->get('/admin/keys')->assertOk()->assertDontSeeText('Cyber Blade KH');
        $this->get('/cart')->assertOk()->assertDontSeeText('Cyber Blade KH');
        $this->get('/')->assertOk()->assertDontSeeText('Cyber Blade KH');
        $this->get('/store?q=Cyber')->assertOk()->assertDontSeeText('Cyber Blade KH');
        $this->get("/games/$game->slug")->assertNotFound();
        $this->postJson($linkUrl)->assertForbidden();
        $this->get($link)->assertForbidden();
        $this->postJson('/cart', ['variant' => $this->variant->id])->assertUnprocessable();

        $this->actingAs($this->customer)->post("$adminUrl/restore")->assertForbidden();
        $this->get("/orders/$order->id")->assertRedirect("/orders/$order->id/success");
        $this->get("/orders/$order->id/success")->assertOk()->assertSeeText('Cyber Blade KH');
        $this->get('/account/library')->assertOk()->assertSeeText('Cyber Blade KH');
        $this->get("/games/$game->slug")->assertOk();
        $this->assertSame('PK-GAME-V1-BINARY-CONTENT', $this->get($link)->assertOk()->streamedContent());
        $freshLink = $this->postJson($linkUrl)->assertOk()->json('url');
        $this->get($freshLink)->assertDownload($game->archiveName());
        $this->getJson("/library/$game->id/stats")->assertOk()->assertJsonPath('count', 2);
        $this->assertDatabaseCount('game_downloads', 2);
        $this->assertDatabaseCount('orders', 1);
        Storage::disk('local')->assertExists($game->file_path);

        $this->actingAs($this->admin)->get('/admin/downloads')->assertOk()->assertSeeText('Cyber Blade KH');
        $this->post("$adminUrl/restore")->assertRedirect('/admin/games');
        $this->assertNotSoftDeleted($game);
        $this->assertFalse($game->fresh()->active);
        $this->post("$adminUrl/archive")->assertRedirect();
        $this->get("/games/$game->slug")->assertOk();
    }

    public function test_admin_can_permanently_remove_trashed_games_from_the_website(): void
    {
        $game = $this->game;
        $publicCover = 'games/delete-me-cover.webp';
        Storage::disk('public')->put($publicCover, 'cover-bytes');
        $game->update(['cover' => '/storage/'.$publicCover]);

        $game->bannerSlot()->create(['active' => true, 'position' => 1]);
        $order = $this->completePurchaseFor($this->customer);

        // Cannot force-delete before moving to Trash
        $this->actingAs($this->admin)
            ->delete("/admin/games/{$game->id}/force")
            ->assertNotFound();

        // Move to Trash
        $this->actingAs($this->admin)
            ->delete("/admin/games/{$game->id}")
            ->assertRedirect();
        $this->assertSoftDeleted($game);

        // Customer cannot permanently delete or empty trash
        $this->actingAs($this->customer)
            ->delete("/admin/games/{$game->id}/force")
            ->assertForbidden();
        $this->actingAs($this->customer)
            ->delete('/admin/games/trash/empty')
            ->assertForbidden();

        // Trash page shows Delete permanently and Empty Trash buttons
        $this->actingAs($this->admin)
            ->get('/admin/games?trash=1')
            ->assertOk()
            ->assertSee('Delete permanently')
            ->assertSee('Empty Trash');

        // Permanently delete from Trash
        $this->actingAs($this->admin)
            ->delete("/admin/games/{$game->id}/force")
            ->assertRedirect('/admin/games?trash=1')
            ->assertSessionHasNoErrors();

        $this->assertNull(Game::withTrashed()->find($game->id));
        $this->assertDatabaseMissing('game_platforms', ['game_id' => $game->id]);
        $this->assertDatabaseMissing('game_ownerships', ['game_id' => $game->id]);
        $this->assertDatabaseMissing('banners', ['game_id' => $game->id]);
        Storage::disk('public')->assertMissing($publicCover);
        Storage::disk('local')->assertMissing('game_files/seed/game-v1.zip');

        // Completely gone from Trash, Store, and Library while historical order stays intact
        $this->actingAs($this->admin)
            ->get('/admin/games?trash=1')
            ->assertOk()
            ->assertDontSeeText('Cyber Blade KH');
        $this->actingAs($this->customer)
            ->get('/account/library')
            ->assertOk()
            ->assertDontSeeText('Cyber Blade KH');
        $this->get("/orders/{$order->id}/success")
            ->assertOk()
            ->assertSeeText('Cyber Blade KH');

        // Empty Trash deletes all remaining trashed games
        $second = Game::factory()->create(['title' => 'Second Trashed Game']);
        $second->delete();
        $third = Game::factory()->create(['title' => 'Third Trashed Game']);
        $third->delete();

        $this->actingAs($this->admin)
            ->delete('/admin/games/trash/empty')
            ->assertRedirect('/admin/games?trash=1')
            ->assertSessionHasNoErrors();

        $this->assertNull(Game::withTrashed()->find($second->id));
        $this->assertNull(Game::withTrashed()->find($third->id));
    }

    public function test_deleting_a_game_does_not_break_an_order_already_awaiting_payment(): void
    {
        $game = $this->game;
        $this->actingAs($this->customer)->postJson('/cart', ['variant' => $this->variant->id])->assertOk();
        $this->post('/checkout', ['name' => $this->customer->name, 'method' => 'KHQR', 'expected' => 2500])->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->actingAs($this->admin)->delete("/admin/games/$game->id")->assertSessionHasNoErrors();
        $this->actingAs($this->customer)->postJson("/library/$game->id/download-link")->assertForbidden();
        $this->post("/orders/$order->id/simulate")->assertRedirect("/orders/$order->id/success");
        $this->postJson("/library/$game->id/download-link")->assertOk();
        $this->assertSoftDeleted($game);
    }

    public function test_admin_dashboard_views_and_refund_revocation(): void
    {
        $order = $this->completePurchaseFor($this->customer);

        $signedUrl = $this->actingAs($this->customer)->postJson('/library/'.$this->game->id.'/download-link')->assertOk()->json('url');
        $this->get($signedUrl)->assertOk();

        $this->actingAs($this->admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Lifetime owners')
            ->assertSee('Total downloads');

        $this->actingAs($this->admin)
            ->get('/admin/ownerships')
            ->assertOk()
            ->assertSee($this->customer->email)
            ->assertSee('Cyber Blade KH');

        $this->actingAs($this->admin)
            ->get('/admin/downloads')
            ->assertOk()
            ->assertSee('Cyber Blade KH')
            ->assertSee('v1.0.0');

        $this->assertSame(1, GameDownload::count());

        // Refund revokes active ownership and blocks future downloads
        $this->actingAs($this->admin)
            ->post("/admin/orders/{$order->id}/refund", [
                'verified' => 1,
                'note' => 'Customer refunded',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('game_ownerships', [
            'user_id' => $this->customer->id,
            'game_id' => $this->game->id,
            'status' => 'refunded',
        ]);

        $this->actingAs($this->customer)->postJson('/library/'.$this->game->id.'/download-link')->assertForbidden();
        $this->get($signedUrl)->assertForbidden();
        $this->actingAs($this->customer)->get('/account/library')->assertOk()->assertDontSee('Cyber Blade KH');
    }

    public function test_admin_can_create_game_with_private_zip_archive(): void
    {
        $category = Category::factory()->create();
        $platform = Platform::factory()->create();
        $spec = array_fill_keys(SystemRequirement::SPECS, 'x64');

        $this->actingAs($this->admin)->post('/admin/games', [
            'title' => 'Angkor Quest',
            'summary' => 'Adventure in Angkor',
            'description' => 'Full story description',
            'release_date' => '2026-01-15',
            'region' => 'Global',
            'price' => '19.99',
            'discount' => 0,
            'developer' => 'Lotus',
            'publisher' => 'Lotus',
            'categories' => [$category->id],
            'platforms' => [$platform->id],
            'minimum' => $spec,
            'recommended' => $spec,
            'version' => '1.0.0',
            'release_notes' => 'Initial launch build',
            'cover' => UploadedFile::fake()->image('cover.jpg'),
            'banner' => UploadedFile::fake()->image('banner.png'),
            'game_zip' => $this->archive(),
        ])->assertSessionHasNoErrors();

        $created = Game::where('title', 'Angkor Quest')->firstOrFail();
        $this->assertTrue($created->hasDownload());
        $this->assertSame('1.0.0', $created->version);
        Storage::disk('local')->assertExists($created->file_path);
        Storage::disk('public')->assertMissing($created->file_path);
        $this->assertDatabaseHas('game_versions', ['game_id' => $created->id, 'version' => '1.0.0']);
    }

    public function test_pending_or_duplicate_copies_cannot_be_bought_even_on_another_platform(): void
    {
        $other = GamePlatform::factory()->create(['game_id' => $this->game->id]);
        $this->actingAs($this->customer);
        $body = ['variant' => $this->variant->id];
        $this->postJson('/cart', $body + ['quantity' => 2])->assertUnprocessable();
        $this->postJson('/cart', $body)->assertOk();
        $this->postJson('/cart', ['variant' => $other->id])->assertUnprocessable();
        $checkout = ['name' => 'Dara', 'method' => 'KHQR', 'expected' => 2500];
        $this->post('/checkout', $checkout)->assertSessionHasNoErrors();
        $order = Order::firstOrFail();
        $this->postJson('/cart', $body)->assertUnprocessable();
        $this->getJson("/orders/$order->id/status")->assertJson(['status' => 'pending']);
        $this->postJson('/cart', ['variant' => $other->id])->assertUnprocessable();
        $this->customer->cart->items()->create(['game_platform_id' => $other->id, 'quantity' => 1]);
        $this->post('/checkout', $checkout)->assertSessionHasErrors('cart');
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('game_ownerships', 0);
        $this->actingAs(User::factory()->create())->getJson("/orders/$order->id/status")->assertForbidden();
    }

    public function test_invalid_archive_or_duplicate_version_never_replaces_a_working_release(): void
    {
        $path = "/admin/games/{$this->game->id}/version";
        $this->actingAs($this->customer)->post($path)->assertForbidden();
        $this->actingAs($this->admin);
        foreach ([$this->archive('../outside.txt'), UploadedFile::fake()->createWithContent('game.zip', 'broken')] as $invalid) {
            $this->post($path, ['version' => '2', 'game_zip' => $invalid])->assertSessionHasErrors('game_zip');
        }
        $this->post($path, ['version' => '1.0.0', 'game_zip' => $this->archive()])->assertSessionHasErrors('version');
        $this->assertSame($this->game->file_path, $this->game->fresh()->file_path);
        $this->assertCount(1, Storage::disk('local')->allFiles('game_files'));
    }

    public function test_a_second_owner_cannot_share_links_and_missing_files_do_not_count(): void
    {
        $this->completePurchaseFor($this->customer);
        $other = User::factory()->create();
        $this->completePurchaseFor($other);
        $route = "/library/{$this->game->id}/download";
        $url = $this->actingAs($other)->get($route)->assertRedirect()->headers->get('location');
        $this->actingAs($this->customer)->get($url)->assertForbidden();
        Storage::disk('local')->delete($this->game->file_path);
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->postJson($route.'-link')->assertNotFound();
        $this->assertDatabaseCount('game_downloads', 0);
        $this->assertDatabaseCount('game_ownerships', 2);
    }

    public function test_payment_for_a_duplicate_order_cannot_deliver_twice(): void
    {
        $original = $this->completePurchaseFor($this->customer);
        $duplicate = Order::factory()->create(['user_id' => $this->customer->id, 'status' => 'pending']);
        OrderItem::factory()->create(['order_id' => $duplicate->id, 'game_platform_id' => $this->variant->id]);
        Payment::factory()->create(['order_id' => $duplicate->id, 'status' => 'pending', 'method' => 'KHQR', 'provider' => 'test', 'merchant_id' => 'local-demo', 'currency' => 'USD', 'transaction_id' => 'TEST-DUPLICATE', 'qr_payload' => 'demo']);
        $this->actingAs($this->customer)->post("/orders/$duplicate->id/simulate")->assertSessionHasErrors('cart');
        $this->assertSame('pending', $duplicate->fresh()->status);
        $this->assertDatabaseCount('game_ownerships', 1);
        $this->assertDatabaseHas('game_ownerships', ['order_id' => $original->id, 'status' => 'active']);
    }

    public function test_full_refund_revokes_all_downloads_and_repurchase_keeps_history(): void
    {
        $second = Game::factory()->create(['file_path' => $this->game->file_path, 'price' => 1000, 'discount' => 0]);
        $variant = GamePlatform::factory()->create(['game_id' => $second->id]);
        $this->actingAs($this->customer);
        foreach ([$this->variant, $variant] as $sku) {
            $this->postJson('/cart', ['variant' => $sku->id])->assertOk();
        }
        $this->post('/checkout', ['name' => 'Dara', 'method' => 'KHQR', 'expected' => 3500])->assertSessionHasNoErrors();
        $order = Order::firstOrFail();
        $this->post("/orders/$order->id/simulate")->assertRedirect("/orders/$order->id/success");
        $decision = "/admin/orders/$order->id/refund";
        $this->assertEquals(2, $this->customer->activeOwnerships()->count());

        $link = $this->actingAs($this->customer)->postJson("/library/{$this->game->id}/download-link")->json('url');
        $this->get($link)->assertOk();
        $refund = ['note' => 'Bank returned payment'];
        $this->actingAs($this->admin)->post($decision, $refund)->assertSessionHasErrors('verified');
        $this->assertEquals(2, $this->customer->activeOwnerships()->count());
        $this->post($decision, $refund + ['verified' => 1])->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->customer->activeOwnerships()->count());
        $this->completePurchaseFor($this->customer);
        $this->actingAs($this->customer)->get($link)->assertForbidden();
        $this->assertEquals(1, $this->customer->activeOwnerships()->count());
        $this->assertDatabaseCount('game_ownerships', 2);
        $this->assertDatabaseCount('game_downloads', 1);
    }
}
