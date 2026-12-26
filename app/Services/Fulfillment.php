<?php

namespace App\Services;

use App\Models\Game;
use App\Models\GameKey;
use App\Models\GameOwnership;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\StoreNotice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Fulfillment
{
    public function __construct(private PaymentGateway $gateway) {}

    public function buyNow(User $customer, int $variant, int $expected): Order
    {
        abort_unless($customer->hasVerifiedEmail(), 403);
        self::expire();
        $customer->orders()->where('status', 'pending')
            ->whereHas('items', fn ($q) => $q->where('game_platform_id', $variant))
            ->whereHas('payment', fn ($q) => $q->whereNull('qr_payload'))
            ->get()
            ->each(fn (Order $broken) => $this->transition($broken, 'failed'));
        $open = $customer->orders()->where('status', 'pending')
            ->whereHas('items', fn ($q) => $q->where('game_platform_id', $variant))->first();

        return $open ?? $this->place(app(Basket::class), $customer, $customer->name, $expected, $variant);
    }

    public function place(Basket $basket, User $customer, string $name, int $expected, ?int $variant = null): Order
    {
        self::expire();

        Basket::check($this->gateway->merchant() !== '', 'Payment service unavailable. Please contact the store.');
        // Check Drive before locking the cart. Verify the same files are still selected inside the transaction.
        $variants = $variant ? [$variant] : $basket->current(false)?->items()->pluck('game_platform_id');
        $driveIds = Game::whereNotNull('download_url')
            ->whereHas('variants', fn ($query) => $query->whereKey($variants ?? []))
            ->get()->mapWithKeys(fn (Game $game) => [$game->id => $game->driveFileId()]);
        foreach ($driveIds as $id) {
            if ($id !== null) {
                Basket::check(app(GoogleDrive::class)->metadata($id) !== null, 'File temporarily unavailable');
            }
        }

        $order = DB::transaction(function () use ($basket, $customer, $name, $expected, $variant, $driveIds) {
            User::lockForUpdate()->findOrFail($customer->id);
            $s = $variant ? $basket->single($variant) : $basket->summary(true);
            Basket::check($s['count'] > 0 && $s['total'] > 0, 'Your cart is empty.');
            Basket::check($s['total'] === $expected, 'The price changed. Check the new total before continuing.');
            foreach ($s['items'] as $line) {
                $game = $line->variant->game;
                Basket::check(! $game->is_coming_soon, $game->title.' is coming soon. Remove it from your cart before checkout.');
                Basket::check($line->quantity <= $line->variant->purchasable_count, $game->title.' is no longer available in this quantity.');
                Basket::check($game->driveFileId() === $driveIds->get($game->id), 'The download changed. Please try again.');
                Basket::check(! $game->archivePath() || $game->hasDownload(true), 'The download package is temporarily unavailable.');
                Basket::check(! $customer->ownsGame($game->id), $game->title.' is already in your library.');
                Basket::check(! $customer->hasOpenPurchase($game->id), 'An order for this game is already pending. Check your order history.');
                Basket::check(! $game->hasDownload() || $line->quantity === 1, 'Each game needs only one lifetime purchase.');
            }
            Basket::check($s['items']->pluck('variant.game_id')->unique()->count() === $s['items']->count(), 'Select one platform per game.');
            $order = $customer->orders()->create(['reference' => 'GZ-'.strtoupper(Str::random(12)), 'name' => $name, 'email' => $customer->email,
                'subtotal' => $s['subtotal'], 'discount' => $s['discount'], 'total' => $s['total'], 'status' => 'pending', 'expires_at' => now()->addMinutes(30)]);
            foreach ($s['items'] as $line) {
                $v = $line->variant;
                if ($v->isDigitalUnlimited()) {
                    Basket::check($v->game->active && $line->quantity === 1, $v->game->title.' is no longer available in this quantity.');
                    $order->items()->create(['game_platform_id' => $v->id, 'requires_key' => false, 'price' => $v->game->cost, 'quantity' => 1, 'title' => $v->game->title, 'platform' => $v->platform->name]);
                } else {
                    $keys = $v->available()->orderBy('id')->limit($line->quantity)->lockForUpdate()->pluck('id');
                    Basket::check($v->game->active && $keys->count() === $line->quantity, $v->game->title.' is no longer available in this quantity.');
                    $item = $order->items()->create(['game_platform_id' => $v->id, 'requires_key' => true, 'price' => $v->game->cost, 'quantity' => $line->quantity, 'title' => $v->game->title, 'platform' => $v->platform->name]);
                    GameKey::whereKey($keys)->update(['order_item_id' => $item->id]);
                }
            }
            if ($s['coupon']) {
                $s['coupon']->usages()->create(['user_id' => $customer->id, 'order_id' => $order->id]);
            }
            $order->payment()->create([
                'amount' => $order->total, 'status' => 'pending', 'method' => 'KHQR',
                'provider' => $this->gateway->provider(), 'merchant_id' => $this->gateway->merchant(),
                'transaction_id' => ($this->gateway->provider() === 'test' ? 'TEST' : 'GZ').strtoupper(Str::random(15)),
                'currency' => 'USD',
            ]);
            if (! $variant) {
                $s['cart']->items()->delete();
                $s['cart']->update(['coupon_id' => null]);
            }

            return $order;
        }, 3);

        // Never hold inventory locks during a provider network request.
        try {
            $qr = $this->gateway->generate($order->payment);
        } catch (\Throwable $e) {
            report($e);
            $qr = null;
        }
        if (! $qr) {
            $this->transition($order, 'failed');
        } else {
            $order->payment()->where('status', 'pending')->update(['qr_payload' => $qr]);
        }

        return $order->refresh();
    }

    private static function release(Order $order): void
    {
        GameKey::whereIn('order_item_id', $order->items()->select('id'))->whereNull('sold_at')->update(['order_item_id' => null]);
        $order->redemption()->delete();
    }

    public static function expire(): void
    {
        // A live payment needs a final server check before releasing inventory.
        Order::where('status', 'pending')->where(function ($q) {
            $q->where('expires_at', '<=', now())
                ->orWhere(fn ($old) => $old->whereHas('payment', fn ($p) => $p->where('provider', 'test'))
                    ->whereHas('items', fn ($i) => $i->where('is_demo_zip', true)));
        })
            ->whereHas('payment', fn ($q) => $q->whereNotIn('provider', ['payway', 'bakong'])->orWhereNull('qr_payload'))
            ->chunkById(100, function ($orders) {
                foreach ($orders as $order) {
                    app(self::class)->transition($order, 'expired');
                }
            });
    }

    public function matches(Payment $payment): bool
    {
        return $payment->provider === $this->gateway->provider()
            && $payment->merchant_id === $this->gateway->merchant() && filled($payment->merchant_id);
    }

    public function check(Order $order): bool
    {
        if ($order->status !== 'pending') {
            return true;
        }
        $payment = $order->payment;
        if (! $this->matches($payment) || ! $payment->qr_payload) {
            return false;
        }

        $result = Cache::lock('khqr-check:'.$payment->id, 12)->get(function () use ($order, $payment) {
            $state = $this->gateway->verify($payment);
            if ($state === null) {
                return false;
            }
            if ($state === 'pending' && $order->expires_at->isPast()) {
                $state = 'expired';
            }
            if (in_array($state, ['failed', 'paid', 'expired'], true)) {
                $this->transition($order, $state);
            }

            return true;
        });

        return (bool) $result;
    }

    public function simulate(Order $order, User $customer): void
    {
        abort_unless(DemoKhqr::enabled() && $order->user_id === $customer->id
            && $order->payment->provider === 'test' && $this->matches($order->payment), 403);
        $this->transition($order, 'paid');
    }

    public function refund(Order $order, User $admin, string $note): void
    {
        abort_unless($admin->isAdmin() && $admin->id !== $order->user_id, 403);
        $this->transition($order, 'refunded', $admin, $note);
    }

    private function transition(Order $original, string $state, ?User $admin = null, ?string $note = null): void
    {
        $snapshot = $original->payment;
        DB::transaction(function () use ($original, $snapshot, $state, $admin, $note) {
            // A payment can still be refunded after the buyer's account was removed.
            User::withTrashed($state === 'refunded')->lockForUpdate()->findOrFail($original->user_id);
            $order = Order::lockForUpdate()->findOrFail($original->id);
            $payment = $order->payment()->lockForUpdate()->firstOrFail();
            if ($order->status === $state || ($order->status !== 'pending' && $state !== 'refunded')) {
                return;
            }
            Basket::check($payment->status === $order->status && $payment->amount === $order->total
                && $payment->transaction_id === $snapshot->transaction_id && $payment->currency === 'USD'
                && $payment->amount === $snapshot->amount && $payment->merchant_id === $snapshot->merchant_id
                && $payment->provider === $snapshot->provider, 'Payment data changed. Please reload.');
            if ($payment->provider === 'test' && $order->status === 'pending' && $order->expires_at->isPast()) {
                $state = 'expired';
            }
            if ($state === 'paid') {
                Basket::check($this->matches($payment) && $payment->transaction_id && $payment->qr_payload, 'Invalid payment session.');
                $payment->bank_reference = $payment->transaction_id;
                $this->deliver($order);
                $payment->verified_at = $order->paid_at;
            } elseif ($state === 'refunded') {
                Basket::check($admin && $order->status === 'paid', 'Only paid orders can be refunded.');
                $order->ownerships()->where('user_id', $order->user_id)->update(['status' => 'refunded']);
                $admin->activities()->create(['action' => 'refunded', 'subject' => $order->reference]);
            } else {
                Basket::check(in_array($state, ['failed', 'expired'], true), 'Invalid payment state.');
                self::release($order);
            }

            $payment->fill(['status' => $state, 'note' => $note, 'qr_payload' => null])->save();
            $order->status = $state;
            $order->save();
            if (in_array($state, ['paid', 'refunded'], true)) {
                $message = $state === 'paid'
                    ? "Purchase confirmed · {$order->reference}. Your games and invoice are ready in your library."
                    : "Order {$order->reference} refunded. ".$note;
                $order->user?->notify(new StoreNotice($message, '/orders/'.$order->id, true));
            }
        }, 3);
    }

    private function deliver(Order $order): void
    {
        $paidAt = now();
        $purchasedGameIds = [];
        $items = $order->items()->with('variant')->orderBy('game_platform_id')->get();
        Basket::check($items->isNotEmpty(), 'This order has no items.');
        foreach ($items as $item) {
            $v = $item->variant;
            // A confirmed order placed before removal still needs delivery.
            $v->setRelation('game', Game::withTrashed()->lockForUpdate()->findOrFail($v->game_id));
            Basket::check(! $item->is_demo_zip, 'This sample is no longer available. Restart checkout.');
            if ($item->requires_key ?? ($item->keys()->exists() || ! $v->isDigitalUnlimited())) {
                $keys = $item->keys()->where('game_platform_id', $item->game_platform_id)->whereNull('sold_at')->lockForUpdate()->get();
                Basket::check($keys->count() === $item->quantity, 'Reserved inventory mismatch. Delivery stopped.');
                GameKey::whereKey($keys->modelKeys())->update(['sold_at' => $paidAt]);
                $v->refresh();
                if ($v->available_count <= (int) Setting::read('threshold', '3')) {
                    foreach (User::whereRole('admin')->get() as $recipient) {
                        $recipient->notify(new StoreNotice("Low stock · {$item->title} ({$item->platform})", '/admin/keys'));
                    }
                }
            } else {
                Basket::check($v->game->hasDownload(), 'The download package is unavailable.');
            }

            $gameId = $v->game_id;
            $purchasedGameIds[] = $gameId;
            $ownership = GameOwnership::where('user_id', $order->user_id)
                ->where('game_id', $gameId)
                ->lockForUpdate()
                ->first();
            if (! $ownership) {
                GameOwnership::create([
                    'user_id' => $order->user_id,
                    'game_id' => $gameId,
                    'order_id' => $order->id,
                    'purchased_at' => $paidAt,
                    'is_demo_zip' => $item->is_demo_zip,
                    'download_count' => 0,
                    'last_downloaded_at' => null,
                    'status' => 'active',
                ]);
            } elseif ($ownership->status === 'refunded' || ($ownership->is_demo_zip && ! $item->is_demo_zip)) {
                $ownership->update([
                    'order_id' => $order->id,
                    'is_free' => false,
                    'purchased_at' => $paidAt,
                    'is_demo_zip' => $item->is_demo_zip,
                    'status' => 'active',
                    'update_available' => false,
                ]);
            } else {
                Basket::check($ownership->order_id === $order->id, 'This game is already in the library.');
            }
        }
        if ($purchasedGameIds && $order->user->cart) {
            $order->user->cart->items()->whereHas('variant', fn ($q) => $q->whereIn('game_id', $purchasedGameIds))->delete();
        }
        $order->paid_at = $paidAt;
        $order->invoice = 'INV-'.$order->reference;
    }
}
