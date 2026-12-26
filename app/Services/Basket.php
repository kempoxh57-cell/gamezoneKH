<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\GamePlatform;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Basket
{
    public function current(bool $create = true): ?Cart
    {
        if (auth()->check()) {
            return $create ? Cart::firstOrCreate(['user_id' => auth()->id()]) : auth()->user()->cart()->first();
        }
        $cart = Cart::whereNull('user_id')->find(session('guest_cart'));
        if (! $cart && $create) {
            $cart = Cart::create();
            session(['guest_cart' => $cart->id]);
        }

        return $cart;
    }

    public function mergeGuest(): void
    {
        $id = session()->pull('guest_cart');
        if (! $id) {
            return;
        }
        DB::transaction(function () use ($id) {
            User::lockForUpdate()->findOrFail(auth()->id());
            $guest = Cart::whereNull('user_id')->lockForUpdate()->find($id);
            if (! $guest) {
                return;
            }
            $target = $this->current();
            $ownedGameIds = auth()->user()?->ownedGameIds() ?? [];
            foreach ($guest->items as $item) {
                $gameId = $item->variant->game_id;
                if (in_array($gameId, $ownedGameIds, true) || auth()->user()->hasOpenPurchase($gameId)
                    || $target->items()->where('game_platform_id', '!=', $item->game_platform_id)
                        ->whereHas('variant', fn ($q) => $q->where('game_id', $gameId))->exists()) {
                    continue;
                }
                $line = $target->items()->firstOrNew(['game_platform_id' => $item->game_platform_id]);
                $qty = min($item->variant->game->hasDownload() ? 1 : 20, $item->variant->purchasable_count, $item->quantity + ($line->quantity ?? 0));
                if ($qty) {
                    $line->quantity = $qty;
                    $line->save();
                }
            }
            if ($guest->coupon_id) {
                $target->update(['coupon_id' => $guest->coupon_id]);
            }
            $guest->delete();
        });
    }

    public static function check(bool $ok, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['cart' => __($message)]);
        }
    }

    public function change(int $id, int $quantity, bool $add = false): void
    {
        DB::transaction(function () use ($id, $quantity, $add) {
            if (auth()->check()) {
                User::lockForUpdate()->findOrFail(auth()->id());
            }
            $cart = Cart::lockForUpdate()->findOrFail($this->current()->id);
            $line = $cart->items()->firstOrNew(['game_platform_id' => $id]);
            if ($quantity === 0) {
                $line->delete();

                return;
            }
            $variant = GamePlatform::with('game')->findOrFail($id);
            self::check(! $variant->game->is_coming_soon, 'Coming Soon');
            if (auth()->check()) {
                self::check(! auth()->user()->ownsGame($variant->game_id), 'You already own this game. Download it anytime from your library.');
                self::check(! auth()->user()->hasOpenPurchase($variant->game_id), 'An order for this game is already pending. Check your order history.');
            }
            self::check(! $cart->items()->where('game_platform_id', '!=', $id)
                ->whereHas('variant', fn ($q) => $q->where('game_id', $variant->game_id))->exists(),
                'This game is already in your cart on another platform.');
            if ($variant->game->hasDownload()) {
                self::check($quantity === 1, 'Each game needs only one lifetime purchase.');
            } elseif ($add) {
                $quantity += $line->quantity ?? 0;
            }
            self::check($variant->game->active && $quantity <= min(20, $variant->purchasable_count), 'Quantity exceeds available stock or the 20-key limit.');
            $line->quantity = $quantity;
            $line->save();
        });
    }

    public function coupon(?string $code): void
    {
        $coupon = null;
        if ($code) {
            $coupon = Coupon::whereCode(strtoupper(trim($code)))->first();
            self::check($coupon && $this->valid($coupon), 'Coupon invalid, expired or already redeemed.');
        }
        $this->current()->update(['coupon_id' => $coupon?->id]);
    }

    private function valid(Coupon $coupon, bool $lock = false): bool
    {
        if (! $coupon->active || ! $coupon->expires_at->isFuture()) {
            return false;
        }
        if ($lock) {
            // Read current redemptions after acquiring the coupon lock, including concurrent checkouts.
            $used = $coupon->usages()->lockForUpdate()->pluck('user_id');

            return $used->count() < $coupon->max_uses && ! $used->contains(auth()->id());
        }

        return $coupon->usages()->count() < $coupon->max_uses && (! auth()->check() || ! $coupon->usages()->where('user_id', auth()->id())->exists());
    }

    public function single(int $id): array
    {
        $variant = GamePlatform::with([
            'game' => fn ($q) => $q->lockForUpdate(),
            'game.sale' => fn ($q) => $q->lockForUpdate(),
            'platform',
        ])->findOrFail($id);
        $item = (new CartItem(['quantity' => 1]))->setRelation('variant', $variant);

        return [
            'items' => collect([$item]), 'count' => 1, 'coupon' => null,
            'subtotal' => $variant->game->cost, 'discount' => 0, 'total' => $variant->game->cost,
        ];
    }

    public function summary(bool $lock = false): array
    {
        $cart = $lock ? Cart::where('user_id', auth()->id())->lockForUpdate()->first() : $this->current(false);
        $items = $cart?->items()->when($lock, fn ($q) => $q->lockForUpdate())->with([
            'variant.game' => fn ($q) => $q->when($lock, fn ($q) => $q->lockForUpdate()),
            'variant.game.sale' => fn ($q) => $q->when($lock, fn ($q) => $q->lockForUpdate()),
            'variant.platform',
        ])->orderBy('game_platform_id')->get() ?? collect();
        // Order history can still resolve trashed games through the same variant.
        $items = $items->reject(fn ($line) => $line->variant->game->trashed())->values();
        $count = $items->sum('quantity');
        $subtotal = $items->sum(fn ($line) => $line->quantity * $line->variant->game->cost);
        $coupon = $cart?->coupon_id ? Coupon::when($lock, fn ($q) => $q->lockForUpdate())->find($cart->coupon_id) : null;
        if ($coupon && ! $this->valid($coupon, $lock)) {
            self::check(! $lock, 'Please remove the expired or redeemed coupon.');
            $coupon = null;
        }
        $discount = $coupon ? (int) round($subtotal * $coupon->percent / 100) : 0;
        $total = $subtotal - $discount;

        return compact('items', 'subtotal', 'count', 'discount', 'total', 'cart', 'coupon');
    }
}
