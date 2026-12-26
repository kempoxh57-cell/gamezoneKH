<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GameKey;
use App\Models\GamePlatform;
use App\Models\Order;
use App\Models\Review;
use App\Models\Subscriber;
use App\Models\User;
use App\Notifications\StoreNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class RemoveAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('public');
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->customer = User::factory()->create();
        $this->url = '/admin/users/'.$this->customer->id;
    }

    public function test_only_an_admin_can_confirm_and_remove_a_customer(): void
    {
        $otherAdmin = User::factory()->create(['role' => 'admin', 'active' => false]);
        $this->get($this->url.'/remove')->assertRedirect('/login');
        $this->actingAs($this->customer)->get($this->url.'/remove')->assertForbidden();
        $this->delete($this->url, ['confirm_removal' => 1])->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/users')->assertOk()
            ->assertSee($this->url.'/remove')->assertDontSee('/admin/users/'.$this->admin->id.'/remove')
            ->assertDontSee('/admin/users/'.$otherAdmin->id.'/remove');
        foreach ([$this->admin, $otherAdmin] as $protected) {
            $this->get('/admin/users/'.$protected->id.'/remove')->assertForbidden();
            $this->delete('/admin/users/'.$protected->id, ['confirm_removal' => 1])->assertForbidden();
        }
        $this->get($this->url.'/remove')->assertOk()->assertSee($this->customer->email)->assertSee('Cancel');
        $this->deleteJson($this->url)->assertJsonValidationErrors('confirm_removal');
        $this->assertSame(3, User::count());
    }

    public function test_removal_clears_credentials_sessions_and_personal_items(): void
    {
        $customer = $this->customer;
        $avatar = 'avatars/'.Str::uuid().'.webp';
        Storage::disk('public')->put($avatar, 'avatar');
        $customer->forceFill(['avatar' => '/storage/'.$avatar])->save();
        $customer->cart()->create();
        $customer->wishlist()->create(['game_id' => Game::factory()->create()->id]);
        Subscriber::create(['email' => $customer->email]);
        $customer->notifications()->create(['id' => (string) Str::uuid(), 'type' => StoreNotice::class, 'data' => ['text' => 'Hello']]);
        $token = Password::createToken($customer);
        config(['session.driver' => 'database']);
        DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $customer->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($this->admin)->delete($this->url, ['confirm_removal' => 1])
            ->assertRedirect('/admin/users')->assertSessionHas('success');
        $this->assertSoftDeleted($customer);
        $this->assertDatabaseMissing('users', ['email' => $customer->email]);
        $this->assertDatabaseMissing('sessions', ['user_id' => $customer->id]);
        $this->assertDatabaseMissing('subscribers', ['email' => $customer->email]);
        $this->assertFalse(Password::tokenExists($customer, $token));
        $this->assertNull(User::withTrashed()->find($customer->id)->remember_token);
        foreach (['carts', 'wishlists', 'notifications'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        Storage::disk('public')->assertMissing($avatar);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $this->admin->id, 'action' => 'DELETE', 'subject' => ltrim($this->url, '/')]);
        $this->get('/admin/users')->assertDontSee($customer->email);
        $this->delete($this->url, ['confirm_removal' => 1])->assertNotFound();
        $this->post('/logout');
        $this->post('/login', ['email' => $customer->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_pending_payment_blocks_removal_even_if_created_after_confirmation_page_loaded(): void
    {
        $this->actingAs($this->admin)->get($this->url.'/remove')->assertSee('confirm_removal');
        $order = Order::factory()->create(['user_id' => $this->customer->id]);
        $this->deleteJson($this->url, ['confirm_removal' => 1])->assertJsonValidationErrors('account');
        $this->get($this->url.'/remove')->assertOk()->assertSee($order->reference)->assertDontSee('confirm_removal');
        $this->assertNotSoftDeleted($this->customer);
        $this->assertSame('pending', $order->refresh()->status);
    }

    public function test_removal_keeps_billing_history_and_refunds_without_transferring_purchases(): void
    {
        Notification::fake();
        $variant = GamePlatform::factory()->create();
        $key = GameKey::factory()->create(['game_platform_id' => $variant->id]);
        $this->actingAs($this->customer)->post('/cart', [
            'buy' => 1, 'expected' => $variant->game->cost, 'variant' => $variant->id,
        ])->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->post('/orders/'.$order->id.'/simulate')->assertRedirect('/orders/'.$order->id.'/success');
        Review::factory()->create(['user_id' => $this->customer->id, 'game_id' => $variant->game_id, 'approved' => true]);
        Notification::fake();
        $this->actingAs($this->admin)->delete($this->url, ['confirm_removal' => 1])->assertRedirect('/admin/users');
        $this->get('/admin/ownerships')->assertOk()->assertSee('Account removed');
        $this->get('/admin/reviews')->assertOk()->assertSee('Removed customer');
        $this->get('/games/'.$variant->game->slug)->assertOk()->assertSee('Removed customer');
        $this->assertSame('paid', $order->refresh()->payment->status);
        $this->assertNotNull($order->invoice);
        $this->assertSame('removed', $order->ownerships()->sole()->status);
        $new = User::factory()->create(['email' => $this->customer->email]);
        $this->assertFalse($new->ownsGame($variant->game_id));
        $this->actingAs($new)->get('/orders/'.$order->id)->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/orders/'.$order->id.'/refund', [
            'verified' => 1, 'note' => 'Returned',
        ])->assertSessionHasNoErrors();
        $this->assertSame('refunded', $order->refresh()->status);
        $this->assertNotNull($key->refresh()->sold_at);
        Notification::assertNothingSent();
    }
}
