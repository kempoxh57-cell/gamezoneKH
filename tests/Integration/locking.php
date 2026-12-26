<?php

// Run only on an isolated, migrated QA database. All records use unique test identifiers.
use App\Models\Coupon;
use App\Models\GameKey;
use App\Models\GamePlatform;
use App\Models\Order;
use App\Models\User;
use App\Services\Basket;
use App\Services\Fulfillment;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || DB::getDriverName() !== 'mysql' || ! str_starts_with(DB::connection()->getDatabaseName(), 'gamezone_kh_qa_')) {
    throw new RuntimeException('Use a dedicated gamezone_kh_qa_* database with APP_ENV=testing.');
}
Notification::fake();

if (isset($argv[1])) {
    [, $operation,$id,$target,$start] = $argv;
    Auth::loginUsingId($id);
    while (microtime(true) < $start) {
        usleep(1000);
    }
    $service = app(Fulfillment::class);
    try {
        if ($operation === 'place') {
            $order = $service->place(new Basket, Auth::user(), 'QA', (int) $target);
            echo $order->id;
        } else {
            $service->simulate(Order::findOrFail($target), Auth::user());
            echo 'confirmed';
        }
    } catch (ValidationException $e) {
        echo 'blocked';
    }
    exit;
}

function race(string $operation, array $players, int $target): array
{
    $start = microtime(true) + 1.2;
    $workers = [];
    foreach ($players as $user) {
        $process = new Process([PHP_BINARY, __FILE__, $operation, $user->id, $target, $start]);
        $process->start();
        $workers[] = $process;
    }
    $outputs = [];
    foreach ($workers as $worker) {
        $worker->wait();
        if (! $worker->isSuccessful()) {
            throw new RuntimeException($worker->getErrorOutput().$worker->getOutput());
        }
        $outputs[] = trim($worker->getOutput());
    }

    return $outputs;
}
function ensure(bool $ok, string $error): void
{
    if (! $ok) {
        throw new RuntimeException($error);
    }
}

$admin = User::factory()->create(['role' => 'admin']);
$players = User::factory()->count(2)->create()->all();
$sku = GamePlatform::factory()->create();
GameKey::factory()->create(['game_platform_id' => $sku->id]);
foreach ($players as $user) {
    Auth::login($user);
    (new Basket)->change($sku->id, 1);
}
$results = race('place', $players, $sku->game->cost);
ensure(count(array_keys($results, 'blocked')) === 1, 'Expected only one checkout to reserve the final key.');
$order = Order::findOrFail(max(array_map('intval', $results)));
ensure(race('pay', [$order->user, $order->user], $order->id) === ['confirmed', 'confirmed'], 'Duplicate confirmations must be idempotent.');
ensure($sku->sold()->count() === 1 && $order->fresh()->status === 'paid', 'Unexpected duplicate confirmation.');
ensure($order->ownerships()->count() === 1, 'Expected a single permanent ownership after concurrent confirmation.');
echo "PASS · One reservation, one key, one payment.\n";
$promo = Coupon::factory()->create(['max_uses' => 1]);
$sku2 = GamePlatform::factory()->create();
GameKey::factory()->count(2)->create(['game_platform_id' => $sku2->id]);
foreach ($players as $user) {
    Auth::login($user);
    $basket = new Basket;
    $basket->change($sku->id, 0);
    $basket->change($sku2->id, 1);
    $basket->coupon($promo->code);
}
$results = race('place', $players, 1619);
ensure(count(array_keys($results, 'blocked')) === 1 && $promo->usages()->count() === 1, 'Coupon redeemed more than once.');
echo "PASS · One redemption of a single-use coupon.\n";
