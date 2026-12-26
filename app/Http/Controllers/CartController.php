<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Services\Basket;
use App\Services\Fulfillment;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function index(Basket $basket)
    {
        Fulfillment::expire();

        return view('cart', ['basket' => $basket->summary()]);
    }

    public function update(Request $r, Basket $basket, Fulfillment $delivery)
    {
        Fulfillment::expire();
        $data = $r->validate(['variant' => 'required|integer|exists:game_platforms,id', 'quantity' => 'sometimes|required|integer|min:0|max:20']);
        if ($r->boolean('buy')) {
            $r->validate(['expected' => 'required|integer|min:1']);
            if (! $r->user()?->hasVerifiedEmail()) {
                $r->session()->put('buy_now', [
                    'variant' => $r->integer('variant'), 'expected' => $r->integer('expected'),
                    'until' => now()->addMinutes(15)->timestamp,
                ]);

                return redirect($r->user() ? '/email/verify' : '/login');
            }
            $order = $delivery->buyNow($r->user(), $r->integer('variant'), $r->integer('expected'));

            return redirect('/orders/'.$order->id);
        }
        $basket->change($data['variant'], $data['quantity'] ?? 1, ! isset($data['quantity']));

        return $this->refresh($r, $basket);
    }

    public function coupon(Request $r, Basket $basket)
    {
        $r->validate(['code' => 'nullable|string|max:40']);
        $basket->coupon($r->code);

        return $this->refresh($r, $basket);
    }

    private function refresh(Request $r, Basket $basket)
    {
        if (! $r->expectsJson()) {
            return redirect('/cart')->with('success', 'Cart updated.');
        }
        $state = $basket->summary();

        return ['html' => view('basket', ['basket' => $state])->render(), 'count' => $state['count']];
    }

    public function wishlist(Request $r)
    {
        $games = Game::catalog()->whereIn('games.id', $r->user()->wishlist()->select('game_id'))->get();

        return view('wishlist', compact('games'));
    }

    public function toggle(Request $r, Game $game)
    {
        abort_unless($game->active, 404);
        $item = $r->user()->wishlist()->firstOrCreate(['game_id' => $game->id]);
        $saved = $item->wasRecentlyCreated;
        if (! $saved) {
            $item->delete();
        }

        return $r->expectsJson() ? ['saved' => $saved, 'id' => $game->id] : back();
    }
}
