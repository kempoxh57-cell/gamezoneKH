<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Order;
use App\Services\Basket;
use App\Services\DemoKhqr;
use App\Services\Fulfillment;
use Barryvdh\DomPDF\Facade\Pdf;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    private function own(Order $order): void
    {
        abort_unless(auth()->id() === $order->user_id, 403);
    }

    public function account(Request $r, string $tab = 'overview')
    {
        Fulfillment::expire();
        $user = $r->user();
        if ($tab === 'notifications') {
            $user->unreadNotifications()->update(['read_at' => now()]);
        }
        $orders = $tab === 'library' ? null : $user->orders()->with(['payment', 'items.variant.game'])->latest('id')->paginate(12);
        $library = $tab === 'library' ? LibraryController::queryLibrary($user, $r) : ['ownerships' => null, 'libraryStats' => []];

        return view('account', compact('tab', 'user', 'orders') + $library);
    }

    public function checkout(Basket $basket)
    {
        Fulfillment::expire();

        return view('checkout', ['summary' => $basket->summary()]);
    }

    public function place(Request $r, Fulfillment $delivery, Basket $basket)
    {
        $r->validate(['name' => 'required|string|max:120', 'method' => 'required|in:KHQR', 'expected' => 'required|integer|min:1']);
        $order = $delivery->place($basket, $r->user(), $r->name, $r->integer('expected'));

        return redirect('/orders/'.$order->id)->with('success', 'Order placed. Payment pending.');
    }

    public function status(Order $order, Fulfillment $payments)
    {
        $this->own($order);
        $available = $payments->check($order);
        $order->refresh();
        $paid = $order->status === 'paid' && Order::confirmedFor(auth()->id())->whereKey($order->id)->exists();
        abort_if($order->status === 'paid' && ! $paid, 403);

        return response()->json([
            'status' => $order->status,
            'available' => $available,
            'qr_ready' => $order->status === 'pending' && $order->expires_at->isFuture()
                && $payments->matches($order->payment) && filled($order->payment->qr_payload),
            'redirect' => $paid ? '/orders/'.$order->id.'/success' : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(Order $order, Fulfillment $payments)
    {
        $this->own($order);
        if ($order->status === 'paid') {
            return redirect('/orders/'.$order->id.'/success');
        }
        if ($order->status === 'pending' && ($order->expires_at->isPast() || request()->boolean('refresh'))) {
            $payments->check($order);
            $order->refresh();
            if ($order->status === 'paid') {
                return redirect('/orders/'.$order->id.'/success');
            }
        }
        $order->load(['payment', 'items.variant.game']);
        $qr = null;
        if ($order->status === 'pending' && $order->expires_at->isFuture()
            && $payments->matches($order->payment) && $order->payment->qr_payload) {
            $writer = extension_loaded('gd') ? new PngWriter : new SvgWriter;
            $qr = $writer->write(new QrCode($order->payment->qr_payload, size: 480, margin: 44))->getDataUri();
        }
        $demo = $qr && DemoKhqr::enabled() && $order->payment->provider === 'test';

        return response()->view('order', compact('order', 'qr', 'demo'))->header('Cache-Control', 'private, no-store');
    }

    public function success(Order $order)
    {
        $this->own($order);
        abort_unless(Order::confirmedFor(auth()->id())->whereKey($order->id)->exists(), 404);
        $order->load(['payment', 'items.variant.game', 'items.keys', 'ownerships' => fn ($q) => $q->active()->where('user_id', auth()->id())]);

        return response()->view('payment-success', compact('order'))->header('Cache-Control', 'private, no-store');
    }

    public function simulate(Request $request, Order $order, Fulfillment $payments)
    {
        abort_unless(DemoKhqr::enabled(), 404);
        $this->own($order);
        $payments->simulate($order, $request->user());

        return redirect('/orders/'.$order->id.($order->refresh()->status === 'paid' ? '/success' : ''));
    }

    public function invoice(Order $order)
    {
        $this->own($order);
        abort_unless($order->invoice, 404);

        return Pdf::loadView('pdf', ['order' => $order])->download($order->invoice.'.pdf');
    }

    public function review(Request $r, Game $game)
    {
        abort_unless(
            $r->user()->ownsGame($game->id)
            || $r->user()->orders()->whereStatus('paid')->whereHas('items.variant', fn ($q) => $q->where('game_id', $game->id))->exists(),
            403
        );
        $data = $r->validate(['rating' => 'required|integer|between:1,5', 'body' => 'required|string|min:5|max:800']);
        $r->user()->reviews()->updateOrCreate(['game_id' => $game->id], $data + ['approved' => false]);

        return back()->with('success', 'Review submitted for moderation.');
    }
}
