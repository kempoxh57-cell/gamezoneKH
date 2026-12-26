<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\FlashSale;
use App\Models\Game;
use App\Models\GameKey;
use App\Models\GamePlatform;
use App\Models\Order;
use App\Models\Platform;
use App\Models\Review;
use App\Models\Setting;
use App\Models\SystemRequirement;
use App\Models\User;
use App\Notifications\StoreNotice;
use App\Services\Fulfillment;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $customer;

    private GamePlatform $variant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('public');
        Storage::fake('local');
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->customer = User::factory()->create();
        $this->variant = GamePlatform::factory()->create();
        GameKey::factory()->count(2)->create(['game_platform_id' => $this->variant->id]);
        $this->variant->refresh();
    }

    public function test_key_only_game_offers_one_buy_button_without_a_download(): void
    {
        $game = $this->variant->game;
        $game->update(['delivery_type' => 'key']);
        $response = $this->get('/games/'.$game->slug)->assertOk()
            ->assertSeeText('Buy Now')->assertSee('action="/cart" method="post" data-zip-checkout', false)
            ->assertDontSee('File temporarily unavailable')->assertDontSee('data-free-download');
        $this->assertSame(1, substr_count($response->getContent(), 'name="buy"'));
    }

    public function test_registration_verification_password_login_and_admin_gates(): void
    {
        Notification::fake();
        $email = 'test@gamezone.test';
        $this->post('/register', ['email' => $email, 'name' => 'Dara', 'password' => 'Secret321', 'password_confirmation' => 'Secret321', 'role' => 'admin'])->assertRedirect('/email/verify');
        $user = User::whereEmail($email)->firstOrFail();
        $this->assertTrue(Hash::check('Secret321', $user->password));
        $this->assertFalse($user->isAdmin());
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->get('/checkout')->assertRedirect('/email/verify');
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($email)]))->assertRedirect();
        $this->get('/admin')->assertForbidden();
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->post('/forgot-password', compact('email'))->assertSessionHasNoErrors();
        $token = Password::createToken($user);
        $this->post('/reset-password', compact('email', 'token') + ['password' => 'Reset456!', 'password_confirmation' => 'Reset456!'])->assertRedirect('/login');
        $this->post('/login', ['email' => $email, 'password' => 'Reset456!', 'remember' => 1])->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->post('/profile', ['name' => 'Dara S', 'avatar' => UploadedFile::fake()->image('a.jpg')])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('/storage/avatars/', $user->fresh()->avatar);
        $this->post('/password', ['current_password' => 'Reset456!', 'password' => 'Change456!', 'password_confirmation' => 'Change456!'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('Change456!', $user->fresh()->password));
        $this->post('/logout');
        $this->actingAs($this->admin)->get('/admin')->assertOk();
    }

    public function test_demo_accounts_cannot_sign_in_outside_local(): void
    {
        User::factory()->create(['email' => 'admin@gamezone.test', 'role' => 'admin', 'password' => 'Admin123!']);
        $this->post('/login', ['email' => 'admin@gamezone.test', 'password' => 'Admin123!'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_game_management_uploads_and_archive(): void
    {
        $category = Category::factory()->create();
        $platform = Platform::factory()->create();
        $spec = array_fill_keys(SystemRequirement::SPECS, 'x64');
        $data = ['title' => 'Test Game', 'summary' => 'Summary', 'description' => 'Game body', 'release_date' => '2025-02-03', 'region' => 'Global', 'price' => '12.25', 'discount' => 20, 'developer' => 'Dev', 'publisher' => 'Pub', 'categories' => [$category->id], 'platforms' => [$platform->id], 'minimum' => $spec, 'recommended' => $spec, 'featured' => '1', 'trailer' => 'https://youtu.be/g-WKpapqVU8'];
        \Illuminate\Support\Facades\Http::fake(['www.youtube.com/*' => ['title' => 'Red Dead Redemption 2 PC Launch Trailer', 'author_name' => 'Rockstar Games']]);
        $this->actingAs($this->customer)->post('/admin/games', $data)->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/games', $data + ['cover' => UploadedFile::fake()->image('cover.jpg'), 'banner' => UploadedFile::fake()->image('art.png'), 'screenshots' => [UploadedFile::fake()->image('shot.jpg')]])->assertSessionHasNoErrors();
        $game = Game::whereTitle('Test Game')->firstOrFail();
        $this->assertEquals(980, $game->cost);
        $this->assertCount(1, $game->images);
        $this->assertEquals($platform->id, $game->primary()->platform_id);
        $data['price'] = '0.10';
        $data['discount'] = 0;
        $data['is_available'] = 1;
        $data['authorized'] = 1;
        $data['delivery_type'] = 'link';
        $data['download_url'] = 'https://files.example.org/test-game.zip';
        $this->put('/admin/games/'.$game->id, $data)->assertSessionHasNoErrors();
        $this->assertEquals(10, $game->fresh()->price);
        $data['price'] = '32.99';
        $data['discount'] = 20;
        $data['is_available'] = 0;
        $data['delivery_type'] = 'external';
        unset($data['authorized'], $data['download_url']);
        $this->put('/admin/games/'.$game->id, $data)->assertSessionHasNoErrors();
        $this->assertEquals(3299, $game->fresh()->price);
        $this->post('/admin/games/'.$game->id.'/archive')->assertRedirect();
        $this->get('/games/'.$game->slug)->assertNotFound();
        $this->assertDatabaseHas('activity_logs', ['user_id' => $this->admin->id, 'action' => 'PUT']);
    }

    public function test_admin_can_save_a_listing_with_one_image_and_add_partial_specs_later(): void
    {
        $this->actingAs($this->admin)->get('/admin/games/create')->assertOk()
            ->assertSee('data-game-editor', false)
            ->assertSeeInOrder([
                '<input type="hidden" name="downloads_enabled" value="0">',
                '<input type="checkbox" name="downloads_enabled" value="1"',
            ], false);
        $listing = [
            'title' => 'Forest Rally', 'release_date' => '2026-11-01', 'summary' => 'Race through the forest.',
            'categories' => [Category::factory()->create()->id], 'platforms' => [$this->variant->platform_id],
            'price' => '0', 'discount' => '0', 'delivery_type' => 'external',
        ];
        $this->withHeader('Accept', 'application/json')->post('/admin/games', $listing + [
            'cover' => UploadedFile::fake()->image('forest.jpg'),
            'minimum' => array_fill_keys(SystemRequirement::SPECS, ''),
        ])->assertOk()->assertJson(['saved' => true])->assertSessionHas('success');

        $game = Game::whereTitle('Forest Rally')->sole();
        $this->assertSame($game->cover, $game->banner);
        $this->assertSame($listing['summary'], $game->description);
        $this->assertFalse($game->canPurchase());
        $this->get('/games/'.$game->slug)->assertOk()->assertDontSee('System Requirements');
        $this->put('/admin/games/'.$game->id, $listing + ['minimum' => ['Storage' => '2 GB', 'CPU' => '']])
            ->assertOk()->assertJson(['saved' => true]);
        $this->assertSame(['Storage' => '2 GB'], $game->refresh()->minimum_requirements);
        $this->get('/games/'.$game->slug)->assertOk()->assertSee('System Requirements')->assertSee('2 GB');
    }

    public function test_admin_can_list_an_undated_coming_soon_game_then_release_it(): void
    {
        $data = [
            'title' => 'Harbour Lights', 'summary' => 'Navigate a moonlit harbour.',
            'categories' => [Category::factory()->create()->id], 'platforms' => [$this->variant->platform_id],
            'delivery_type' => 'external', 'price' => 0, 'discount' => 0, 'featured' => 1,
        ];
        $this->actingAs($this->admin)->get('/admin/games/create')->assertSee('name="is_coming_soon"', false);
        $this->post('/admin/games', $data + ['is_coming_soon' => '1', 'cover' => UploadedFile::fake()->image('cover.jpg')])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/games');
        $game = Game::whereTitle('Harbour Lights')->sole();
        $this->assertTrue($game->is_coming_soon);
        $this->assertNull($game->release_date);
        $edit = '/admin/games/'.$game->id;
        $this->get($edit.'/edit')->assertOk()->assertSee('name="is_coming_soon" value="1" checked', false);
        $this->get('/admin/games')->assertSeeText('Coming Soon');
        $this->get('/')->assertSeeText('Coming Soon');
        $this->get('/store?q=Harbour')->assertSeeText('Coming Soon')->assertDontSeeText('Buy Now')
            ->assertDontSeeText('File temporarily unavailable');
        $this->get('/search?q=Harbour')->assertJsonPath('0.is_coming_soon', true)->assertJsonPath('0.price', null);
        $this->get('/games/'.$game->slug)->assertSeeText('To be announced')->assertSeeText('Coming Soon')
            ->assertDontSee('data-zip-checkout')->assertDontSee('data-free-download');
        $this->put($edit, $data)->assertSessionHasErrors('release_date');
        $this->assertTrue($game->refresh()->is_coming_soon);
        $this->put($edit, array_replace($data, [
            'release_date' => today()->toDateString(), 'delivery_type' => 'link', 'is_free' => 1,
            'download_url' => 'https://files.example.org/game.zip', 'authorized' => 1,
        ]))->assertSessionHasNoErrors();
        $this->assertFalse($game->refresh()->is_coming_soon);
        $this->get('/games/'.$game->slug)->assertSee('data-free-download')->assertDontSeeText('Coming Soon');
    }

    public function test_coming_soon_blocks_purchases_even_for_a_previously_carted_game(): void
    {
        $game = $this->variant->game;
        $item = ['variant' => $this->variant->id];
        $this->actingAs($this->customer)->postJson('/cart', $item)->assertOk();
        $game->update(['is_coming_soon' => true]);
        $this->assertFalse($game->canPurchase());
        $this->get('/store?show=new', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertDontSeeText($game->title);
        $this->get('/cart')->assertSeeText($game->title)->assertSeeText('Coming Soon');
        $this->get('/checkout')->assertSeeText('Edit cart')->assertDontSeeText('Confirm order');
        $this->postJson('/cart', $item)->assertJsonValidationErrors('cart');
        $this->postJson('/cart', $item + ['buy' => 1, 'expected' => $game->cost])->assertJsonValidationErrors('cart');
        $this->postJson('/checkout', ['name' => 'Customer', 'expected' => $game->cost, 'method' => 'KHQR'])
            ->assertJsonValidationErrors('cart');
        $this->assertDatabaseCount('orders', 0);
        $this->postJson('/cart', $item + ['quantity' => 0])->assertOk();
    }

    public function test_game_form_reports_invalid_fields_without_creating_a_listing(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/games', [
            'title' => $this->variant->game->title, 'release_date' => '2026-12-01',
            'delivery_type' => 'zip', 'is_available' => 1, 'price' => '12', 'discount' => 0,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'summary', 'description', 'cover', 'categories', 'platforms', 'authorized'])
            ->assertJsonMissingValidationErrors(['banner', 'minimum.OS', 'recommended.Storage']);
        $this->assertDatabaseCount('games', 1);
    }

    public function test_catalog_search_price_promotion_rating_and_wishlist(): void
    {
        $game = $this->variant->game;
        $game->update(['title' => 'Comet']);
        $cat = Category::factory()->create();
        $game->categories()->attach($cat);
        Review::factory()->create(['game_id' => $game->id, 'approved' => true]);
        FlashSale::factory()->create(['game_id' => $game->id]);
        $this->get('/search?q=Comet')->assertJsonPath('0.price', '9.99');
        $this->get('/store?category='.$cat->id.'&rating=4&platform='.$this->variant->platform_id.'&show=flash&max=10&discount=40&sort=low')->assertOk()->assertSee('Comet');
        $this->get('/store?min=10')->assertDontSee('Comet');
        $this->actingAs($this->customer)->postJson('/wishlist/'.$game->id)->assertJson(['saved' => true]);
        $this->get('/wishlist')->assertSee('Comet');
        $this->postJson('/wishlist/'.$game->id)->assertJson(['saved' => false]);
    }

    private function createOrder(int $qty = 1): Order
    {
        $this->actingAs($this->customer)->postJson('/cart', ['variant' => $this->variant->id, 'quantity' => $qty])->assertOk();
        $this->post('/checkout', ['name' => 'Tester', 'method' => 'KHQR', 'expected' => 1799 * $qty])->assertSessionHasNoErrors();

        return Order::latest('id')->firstOrFail();
    }

    public function test_cart_quantity_coupon_checkout_and_expiry()
    {
        $v = ['variant' => $this->variant->id];
        $this->actingAs($this->customer)->postJson('/cart', $v)->assertJsonPath('count', 1);
        $this->postJson('/cart', $v + ['quantity' => 3])->assertUnprocessable();
        $this->postJson('/cart', $v + ['quantity' => 0])->assertJsonPath('count', 0);
        $this->postJson('/cart', $v + ['quantity' => 2])->assertJsonPath('count', 2);
        $this->postJson('/coupon', ['code' => 'INVALID'])->assertUnprocessable();
        Coupon::factory()->create(['code' => 'OFF10']);
        $this->postJson('/coupon', ['code' => 'off10'])->assertOk();
        $body = ['name' => 'Tester', 'method' => 'KHQR', 'total' => 1];
        $this->post('/checkout', $body + ['expected' => 1])->assertSessionHasErrors();
        $this->post('/checkout', $body + ['expected' => 3238])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['subtotal' => 3598, 'discount' => 360, 'total' => 3238]);
        $this->assertDatabaseCount('coupon_usages', 1);
        $this->assertSame(0, $this->variant->available()->count());
        $this->postJson('/cart', $v)->assertUnprocessable();
        $this->travel(31)->minutes();
        Fulfillment::expire();
        $this->assertDatabaseCount('coupon_usages', 0);
        $this->assertEquals(2, $this->variant->available()->count());
        $this->assertDatabaseHas('orders', ['status' => 'expired']);
    }

    public function test_verified_delivery_is_private_encrypted_and_idempotent(): void
    {
        Notification::fake();
        $order = $this->createOrder(2);
        $path = '/orders/'.$order->id;
        $key = $this->variant->keys()->first();
        $this->assertNotEquals($key->code, DB::table('game_keys')->where('id', $key->id)->value('code'));
        $this->get($path)->assertOk()->assertDontSee($key->code);
        $this->get($path)->assertSee('Simulate Payment Success')->assertSee('Waiting for Payment');
        $this->get($path.'/success')->assertNotFound();
        $this->assertSame(0, $this->variant->sold()->count());
        $this->get($path.'/invoice')->assertNotFound();
        $this->actingAs(User::factory()->create())->get($path)->assertForbidden();
        $this->post($path.'/simulate')->assertForbidden();
        $this->actingAs($this->customer);
        foreach ([1, 2] as $attempt) {
            $this->post($path.'/simulate')->assertRedirect($path.'/success');
        }
        $this->assertEquals(2, $this->variant->sold()->count());
        $this->assertDatabaseHas('payments', ['status' => 'paid', 'provider' => 'test']);
        Notification::assertSentToTimes($this->customer, StoreNotice::class, 1);
        $this->actingAs($this->admin)->get($path.'/invoice')->assertForbidden();
        $this->actingAs($this->customer)->get($path.'/invoice')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get('/account/library')->assertSee($key->code);
        $this->actingAs($this->admin)->post('/admin'.$path.'/refund', ['verified' => 1, 'note' => 'Returned'])->assertSessionHasNoErrors();
        $this->actingAs($this->customer)->get('/account/library')->assertDontSee($key->code);
        $this->assertSame(0, $this->variant->available()->count());
    }

    public function test_expiry_releases_stock_and_duplicate_import_rolls_back(): void
    {
        $order = $this->createOrder();
        $this->travel(31)->minutes();
        $this->post("/orders/$order->id/simulate")->assertRedirect();
        $this->assertSame('expired', $order->fresh()->status);
        $this->actingAs($this->admin);
        $this->assertSame(2, $this->variant->available()->count());
        $body = ['variant' => $this->variant->id];
        $this->post('/admin/keys/import', $body + ['codes' => "DEMO-123\nDEMO-456"])->assertSessionHasNoErrors();
        $this->post('/admin/keys/import', $body + ['codes' => "demo-987\ndemo-123"])->assertSessionHasErrors('keys');
        $this->assertDatabaseCount('game_keys', 4);
        $this->get('/admin/reports/csv')->assertDownload('sales.csv');
        $this->get('/admin/reports/pdf')->assertOk();
    }

    public function test_review_requires_purchase_and_roles_are_enforced(): void
    {
        $this->actingAs($this->customer)->post('/reviews/'.$this->variant->game_id, ['rating' => 5, 'body' => 'Hello'])->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/categories/save', ['name' => 'Sports'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('categories', ['name' => 'Sports']);
        $this->post('/admin/settings', ['name' => 'Test shop', 'threshold' => 3])->assertSessionHasNoErrors();
        $this->assertSame('Test shop', Setting::read('name'));
        $this->post('/admin/users/'.$this->customer->id, ['role' => 'customer'])->assertSessionHasNoErrors();
        $this->actingAs($this->customer->fresh())->get('/account')->assertRedirect('/login');
    }
}
