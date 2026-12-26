<?php

namespace Tests\Feature;

use App\Models\GameKey;
use App\Models\GamePlatform;
use App\Models\Order;
use App\Models\User;
use App\Services\BakongKhqr;
use App\Services\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BakongKhqrTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private GamePlatform $sku;

    private array $checkReply = [];

    private bool $outage = false;

    private bool $aclbGenerateTypeError = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        Storage::fake('local');
        Http::preventStrayRequests();

        $this->buyer = User::factory()->create();
        $this->sku = GamePlatform::factory()->create();
        $this->sku->game->update([
            'price' => 150,
            'discount' => 0,
            'file_path' => 'game_files/test.zip',
            'file_size' => 3,
        ]);
        Storage::disk('local')->put('game_files/test.zip', 'ZIP');
        $this->actingAs($this->buyer);
    }

    private function enableBakong(): void
    {
        config([
            'payments.mode' => 'live',
            'payments.provider' => 'bakong',
            'payments.bakong.gateway_url' => 'https://lorndavid.online',
            'payments.bakong.account_id' => '@kem_poch@aclb',
            'payments.bakong.merchant_name' => 'GameZone KH',
            'payments.bakong.merchant_city' => 'Phnom Penh',
            'payments.bakong.store_label' => 'GameZone KH',
        ]);

        Http::fake(function (Request $request) {
            if ($this->outage) {
                return Http::response(null, 503);
            }

            if ($request->method() === 'POST' && $request->url() === 'https://lorndavid.online/api/v1/khqr/generate') {
                $this->assertSame('kem_poch@aclb', $request['accountId']);
                $this->assertSame('GameZone KH', $request['merchantName']);
                $this->assertSame('USD', $request['currency']);

                if ($this->aclbGenerateTypeError) {
                    return Http::response([
                        'error' => 'TypeError',
                        'message' => "Cannot read properties of undefined (reading 'map')",
                    ], 500);
                }

                $qr = BakongKhqr::buildEmvcoPayload(
                    'kem_poch@aclb',
                    'GameZone KH',
                    'Phnom Penh',
                    150,
                    $request['billNumber'],
                    'GameZone KH'
                );

                return Http::response([
                    'status' => 'success',
                    'accountId' => 'kem_poch@aclb',
                    'merchantName' => 'GameZone KH',
                    'amount' => 1.5,
                    'currency' => 'USD',
                    'billNumber' => $request['billNumber'],
                    'qrString' => $qr,
                    'md5' => md5($qr),
                    'deeplink' => 'https://bakong.page.link/?link='.rawurlencode($qr),
                ]);
            }

            $payment = Order::firstOrFail()->payment;
            $this->assertSame('GET', $request->method());
            $this->assertSame('https://lorndavid.online/api/v1/check/'.$payment->khqr_md5, $request->url());

            return Http::response(array_replace_recursive([
                'responseCode' => 0,
                'responseMessage' => 'Success',
                'md5' => $payment->khqr_md5,
                'data' => [
                    'hash' => $payment->khqr_md5,
                    'fromAccountId' => 'buyer@abaa',
                    'toAccountId' => 'kem_poch@aclb',
                    'amount' => 1.50,
                    'currency' => 'USD',
                ],
            ], $this->checkReply));
        });
    }

    public function test_emvco_payload_matches_lorndavid_crc_and_md5_format(): void
    {
        $qr = BakongKhqr::buildEmvcoPayload(
            'lorn_davit@bkrt',
            'LuyRiel Store',
            'Phnom Penh',
            150,
            'INV-2026-001',
            null,
            1798185846241,
            1798186746241
        );

        $this->assertSame(
            '00020101021229190015lorn_davit@bkrt52045999530384054041.505802KH5913LuyRiel Store6010Phnom Penh62160112INV-2026-0019934001317981858462410113179818674624163046A56',
            $qr
        );
        $this->assertSame('6b59ed17e36ee91e7c24ac27636172fe', md5($qr));
    }

    public function test_bakong_khqr_generates_qr_verifies_settlement_and_delivers_game(): void
    {
        $this->enableBakong();
        $gateway = app(PaymentGateway::class);
        $this->assertSame('bakong', $gateway->provider());
        $this->assertSame('kem_poch@aclb', $gateway->merchant());

        $this->post('/cart', ['variant' => $this->sku->id, 'buy' => 1, 'expected' => 150])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertSame('bakong', $order->payment->provider);
        $this->assertSame('kem_poch@aclb', $order->payment->merchant_id);
        $this->assertNotNull($order->payment->khqr_md5);
        $this->assertStringStartsWith('https://bakong.page.link/', $order->payment->deeplink);

        $this->get('/orders/'.$order->id)
            ->assertOk()
            ->assertSee('GameZone KH')
            ->assertSee('kem_poch@aclb')
            ->assertSee('Open in Bakong App');

        // Pending and mismatched responses never settle the order
        $mismatches = [
            ['responseCode' => 1, 'responseMessage' => 'Transaction not found', 'data' => null],
            ['md5' => str_repeat('0', 32)],
            ['data' => ['toAccountId' => 'attacker@abaa']],
            ['data' => ['currency' => 'KHR']],
            ['data' => ['amount' => 1.49]],
        ];
        foreach ($mismatches as $bad) {
            $this->checkReply = $bad;
            $this->getJson("/orders/{$order->id}/status")->assertJsonPath('status', 'pending');
            $this->assertDatabaseCount('game_ownerships', 0);
        }

        // Exact match settles and grants lifetime ownership
        $this->checkReply = [];
        $this->getJson("/orders/{$order->id}/status")
            ->assertJson(['status' => 'paid', 'redirect' => "/orders/{$order->id}/success"]);

        $this->assertDatabaseCount('game_ownerships', 1);
        $this->assertSame('buyer@abaa', $order->payment->fresh()->payer_account);

        $link = $this->postJson("/library/{$this->sku->game_id}/download-link")->json('url');
        $this->assertSame('ZIP', $this->get($link)->streamedContent());
    }

    public function test_bakong_khqr_falls_back_to_emvco_for_aclb_type_error_and_syncs_via_scheduler(): void
    {
        $this->enableBakong();
        $this->aclbGenerateTypeError = true;

        $this->post('/cart', ['variant' => $this->sku->id, 'buy' => 1, 'expected' => 150])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertStringStartsWith('000201', $order->payment->qr_payload);
        $this->assertStringContainsString('kem_poch@aclb', $order->payment->qr_payload);
        $this->assertStringContainsString('GameZone KH', $order->payment->qr_payload);
        $this->assertSame(md5($order->payment->qr_payload), $order->payment->khqr_md5);
        $this->assertStringStartsWith('bakong://qr?data=', $order->payment->deeplink);

        // Scheduler reconciles pending Bakong payment even after buyer closes checkout
        $this->travel(31)->minutes();
        $this->artisan('payments:sync')->assertSuccessful();
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertDatabaseCount('game_ownerships', 1);
    }

    public function test_bakong_gateway_outage_releases_keys_on_generation_failure(): void
    {
        $this->enableBakong();
        $this->outage = true;
        GameKey::factory()->create(['game_platform_id' => $this->sku->id]);

        $this->post('/cart', ['variant' => $this->sku->id, 'buy' => 1, 'expected' => 150])
            ->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertSame('failed', $order->status);
        $this->assertSame(1, $this->sku->available()->count());
        $this->assertDatabaseCount('game_ownerships', 0);
    }
}
