<?php

namespace Tests\Feature;

use App\Models\GameKey;
use App\Models\GamePlatform;
use App\Models\Order;
use App\Models\User;
use App\Notifications\StoreNotice;
use App\Services\DemoKhqr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AutomaticPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private GamePlatform $sku;

    private array $reply = [];

    private bool $outage = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        Storage::fake('local');
        Http::preventStrayRequests();
        $this->buyer = User::factory()->create();
        $this->sku = GamePlatform::factory()->create();
        $this->sku->game->update(['price' => 1299, 'discount' => 0, 'file_path' => 'game_files/test.zip', 'file_size' => 3]);
        Storage::disk('local')->put('game_files/test.zip', 'ZIP');
        $this->actingAs($this->buyer);
    }

    private function live(): void
    {
        config(['payments.mode' => 'live', 'payments.merchant' => 'fixture-merchant', 'payments.key' => 'local-http-fixture']);
        Http::fake(function (Request $request) {
            $this->assertSame('POST', $request->method());
            $this->assertStringStartsWith('https://checkout.payway.com.kh/api/payment-gateway/v1/payments/', $request->url());
            $this->assertSame('fixture-merchant', $request['merchant_id']);
            $this->assertSame(Order::firstOrFail()->payment->transaction_id, $request['tran_id']);
            $signed = $request['req_time'].$request['merchant_id'].$request['tran_id'];
            $generate = str_ends_with($request->url(), '/generate-qr');
            if ($generate) {
                $this->assertSame('12.99', $request['amount']);
                $signed .= '12.99purchaseabapay_khqrUSD30template3_color';
            } else {
                $this->assertStringEndsWith('/check-transaction-2', $request->url());
            }
            $this->assertSame(base64_encode(hash_hmac('sha512', $signed, 'local-http-fixture', true)), $request['hash']);
            if ($this->outage) {
                return Http::response(null, 503);
            }
            if ($generate) {
                return Http::response(['status' => ['code' => '0'], 'qrString' => '000201TESTONLY', 'currency' => 'USD', 'amount' => 12.99]);
            }

            return Http::response(array_replace_recursive([
                'status' => ['code' => '00', 'tran_id' => $request['tran_id']],
                'data' => [
                    'payment_status_code' => 0, 'payment_status' => 'APPROVED', 'total_amount' => 12.99,
                    'original_amount' => '12.99', 'payment_amount' => '12.9900', 'payment_currency' => 'USD', 'refund_amount' => 0,
                ],
            ], $this->reply));
        });
    }

    private function buy(): Order
    {
        $this->post('/cart', ['variant' => $this->sku->id, 'buy' => 1, 'expected' => 1299])->assertSessionHasNoErrors()->assertRedirect();

        return Order::firstOrFail();
    }

    public function test_live_payment_confirms_only_after_an_exact_server_match(): void
    {
        $this->live();
        GameKey::factory()->create(['game_platform_id' => $this->sku->id]);
        $order = $this->buy();
        $url = '/orders/'.$order->id;
        $this->get($url)->assertOk()->assertSee('Waiting for Payment')->assertDontSee('Simulate Payment Success');
        $this->post($url.'/simulate')->assertNotFound();
        $this->get($url.'/success')->assertNotFound();
        $this->postJson("/library/{$this->sku->game_id}/download-link")->assertForbidden();
        $this->outage = true;
        $this->getJson($url.'/status?status=paid')->assertJson(['status' => 'pending', 'available' => false]);
        $this->outage = false;
        $mismatches = [
            ['status' => ['tran_id' => 'WRONG']],
            ['status' => ['code' => '6']],
            ['data' => ['transaction_id' => 'OTHER']],
            ['merchant_id' => 'wrong-merchant'],
            ['data' => ['merchant_id' => 'wrong-merchant']],
            ['data' => ['payment_status' => 'PRE-AUTH']],
            ['data' => ['payment_status' => 'PENDING', 'payment_status_code' => 2]],
            ['data' => ['payment_amount' => '12.98']],
            ['data' => ['payment_amount' => '12.991']],
            ['data' => ['total_amount' => '12.98']],
            ['data' => ['original_amount' => '12.98']],
            ['data' => ['refund_amount' => 1]],
            ['data' => ['payment_currency' => 'KHR']],
        ];
        foreach ($mismatches as $mismatch) {
            $this->reply = $mismatch;
            $this->getJson($url.'/status')->assertJsonPath('status', 'pending');
            $this->assertDatabaseCount('game_ownerships', 0);
        }
        $this->assertSame(0, $this->sku->sold()->count());
        $this->reply = [];
        $this->getJson($url.'/status')->assertJson(['status' => 'paid', 'redirect' => $url.'/success']);
        $this->getJson($url.'/status')->assertJsonPath('status', 'paid');
        $this->get($url.'/success')->assertOk()->assertSee('Download')->assertSee($order->payment->transaction_id);
        $this->assertSame(1, $this->sku->sold()->count());
        $this->assertDatabaseCount('game_ownerships', 1);
        Notification::assertSentToTimes($this->buyer, StoreNotice::class, 1);
        $link = $this->postJson("/library/{$this->sku->game_id}/download-link")->json('url');
        $this->assertSame('ZIP', $this->get($link)->streamedContent());
    }

    public function test_live_failure_releases_inventory_and_never_grants_access(): void
    {
        $this->live();
        GameKey::factory()->create(['game_platform_id' => $this->sku->id]);
        $order = $this->buy();
        $this->reply = ['data' => ['payment_status' => 'DECLINED', 'payment_status_code' => 3]];
        $this->getJson("/orders/$order->id/status")->assertJsonPath('status', 'failed');
        $this->assertSame(1, $this->sku->available()->count());
        $this->assertDatabaseCount('game_ownerships', 0);
    }

    public function test_live_generation_failure_releases_reservations(): void
    {
        $this->live();
        $this->outage = true;
        GameKey::factory()->create(['game_platform_id' => $this->sku->id]);
        $order = $this->buy();
        $this->assertSame('failed', $order->status);
        $this->assertSame(1, $this->sku->available()->count());
        $this->assertDatabaseCount('game_ownerships', 0);
    }

    public function test_scheduler_settles_an_approved_payment_after_buyer_leaves(): void
    {
        $this->live();
        $order = $this->buy();
        $this->travel(31)->minutes();
        $this->outage = true;
        $this->artisan('payments:sync')->assertSuccessful();
        $this->assertSame('pending', $order->fresh()->status);
        $this->outage = false;
        $this->artisan('payments:sync')->assertSuccessful();
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertDatabaseCount('game_ownerships', 1);
    }

    public function test_no_test_fallback_or_live_simulation_when_configuration_changes(): void
    {
        $this->live();
        config(['payments.key' => '']);
        $this->post('/cart', ['variant' => $this->sku->id, 'buy' => 1, 'expected' => 1299])->assertSessionHasErrors('cart');
        $this->assertDatabaseCount('orders', 0);
        config(['payments.key' => 'local-http-fixture']);
        $order = $this->buy();
        config(['payments.mode' => 'test']);
        $this->post("/orders/$order->id/simulate")->assertForbidden();
        $this->assertSame('pending', $order->fresh()->status);
        $this->app['env'] = 'production';
        $this->assertFalse(DemoKhqr::enabled());
    }

    public function test_direct_buy_preserves_cart_and_reuses_only_an_open_checkout(): void
    {
        $other = GamePlatform::factory()->create();
        GameKey::factory()->create(['game_platform_id' => $other->id]);
        $this->postJson('/cart', ['variant' => $other->id])->assertOk();
        $this->post('/cart', ['variant' => $this->sku->id, 'buy' => 1, 'expected' => 1])->assertSessionHasErrors('cart');
        $order = $this->buy();
        $this->buy();
        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(1299, $order->total);
        $this->assertSame($this->sku->id, $order->items->sole()->game_platform_id);
        $this->assertSame($other->id, $this->buyer->cart->items->sole()->game_platform_id);
        $this->post("/orders/$order->id/simulate")->assertRedirect("/orders/$order->id/success");
        $this->post('/cart', ['variant' => $this->sku->id, 'buy' => 1, 'expected' => 1299])->assertSessionHasErrors('cart');
        $this->assertDatabaseCount('orders', 1);
        Http::assertNothingSent();
    }

    public function test_guest_buy_now_continues_after_login_and_recognises_an_existing_owner(): void
    {
        $this->buyer->update(['password' => 'ShopExample123!']);
        $login = ['email' => $this->buyer->email, 'password' => 'ShopExample123!'];
        $buy = ['variant' => $this->sku->id, 'buy' => 1, 'expected' => 1299];
        $this->post('/logout');
        $this->post('/cart', $buy)->assertRedirect('/login');
        $this->assertDatabaseCount('orders', 0);
        $response = $this->post('/login', $login);
        $order = Order::sole();
        $response->assertRedirect("/orders/$order->id");
        $this->post("/orders/$order->id/simulate")->assertRedirect("/orders/$order->id/success");
        $this->post('/logout');
        $this->post('/cart', $buy)->assertRedirect('/login');
        $this->post('/login', $login)->assertRedirect("/account/library?game={$this->sku->game_id}");
        $this->assertDatabaseCount('orders', 1);
    }
}
