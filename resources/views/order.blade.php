@extends('layout')
@section('title', $order->reference)
@section('content')
    <div class="wrap pay-page">
        <a class="pay-back" href="/account/orders"><i data-lucide="arrow-left"></i>{{ __('Order history') }}</a>
        <div class="pay-grid">
            <section class="panel pay-summary">
                <div class="eyebrow"><span></span>{{ __('Checkout') }}</div>
                <h1>{{ __('Order summary') }}</h1>
                @foreach ($order->items as $item)
                    <div class="pay-game">
                        <img src="{{ $item->variant?->game?->cover ?? '/mark.svg' }}" alt="{{ $item->title }}" width="80" height="88">
                        <div class="grow"><h3>{{ $item->title }}</h3>
                            <small>{{ $item->platform }} · {{ $item->is_demo_zip ? __('Demo ZIP') : ($item->variant?->game?->region ?? 'Global') }} × {{ $item->quantity }}</small>
                            @if ($item->is_demo_zip)
                                <small class="zip-notice">{{ __('Sample file only. No game or activation key included.') }}</small>
                            @endif
                            <span class="badge-lifetime"><i data-lucide="infinity"></i>{{ __('Lifetime Access') }}</span>
                        </div>
                        <strong>{{ usd($item->price * $item->quantity) }}</strong>
                    </div>
                @endforeach
                <div class="pay-prices">@include('partials.totals', ['summary' => $order])</div>
                <div class="pay-ref">
                    <small>{{ __('Order reference') }}</small><b>{{ $order->reference }}</b>
                </div>
                <div class="pay-assurance"><i data-lucide="shield-check"></i>
                    <span>{{ __('Your games unlock automatically after payment.') }}</span>
                </div>
            </section>
            @if ($order->status === 'pending')
                <section class="panel pay-qr" data-payment-status="/orders/{{ $order->id }}/status"
                         data-expiry="{{ $order->expires_at->timestamp }}" data-server-time="{{ now()->timestamp }}">
                    <div class="pay-channel">
                        <b><i data-lucide="qr-code"></i> KHQR</b>
                        @if ($demo)
                            <span class="pay-demo">{{ __('Test mode') }}</span>
                        @elseif ($order->payment->provider === 'bakong')
                            <span class="tag">{{ config('payments.bakong.merchant_name', 'GameZone KH') }}</span>
                        @endif
                    </div>
                    <h2>{{ usd($order->total) }} <small>USD</small></h2>
                    @if ($qr)
                        <div data-qr-session>
                            <div class="qr-frame"><img src="{{ $qr }}" width="248" height="248" alt="{{ $demo ? __('Demo QR code') : 'KHQR' }}"></div>
                            @if (! $demo && $order->payment->provider === 'bakong')
                                <small class="mt-2 block text-center">{{ config('payments.bakong.merchant_name', 'GameZone KH') }} · {{ $order->payment->merchant_id }}</small>
                            @endif
                            <p>{{ $demo ? __('Demo QR only. No money will be transferred.') : __('Scan with your banking app. Confirm the merchant and amount.') }}</p>
                            @if (! $demo && $order->payment->deeplink)
                                <a href="{{ $order->payment->deeplink }}" class="btn secondary w-full mb-3"><i data-lucide="qr-code"></i>{{ __('Open in Bakong App') }}</a>
                            @endif
                        </div>
                    @endif
                    <div class="pay-wait" role="status"><span></span>{{ __('Waiting for Payment') }}</div>
                    <p class="pay-timer" data-qr-session>{{ __('Time remaining') }} <time data-end="{{ $order->expires_at->timestamp }}" data-server-time="{{ now()->timestamp }}"></time></p>
                    <p class="pay-warning" data-connection-warning @if ($qr) hidden @endif>
                        {{ __('Checking with the payment provider. If you paid, please do not pay again.') }}
                    </p>
                    @if ($demo)
                        <form data-qr-session action="/orders/{{ $order->id }}/simulate" method="post">
                            @csrf
                            <button class="btn primary w-full"><i data-lucide="zap"></i>{{ __('Simulate Payment Success') }}</button>
                        </form>
                    @endif
                    <noscript><a class="btn secondary" href="/orders/{{ $order->id }}?refresh=1">{{ __('Refresh payment status') }}</a></noscript>
                </section>
            @else
                <section class="panel pay-qr pay-closed">
                    <div class="pay-channel"><i data-lucide="clock"></i> {{ __(ucfirst($order->status)) }}</div>
                    <h2>{{ usd($order->total) }} USD</h2>
                    <p>{{ $order->payment->note ?: __('This payment is closed. If you sent money, contact support before paying again.') }}</p>
                    <a href="/store" class="btn primary">{{ __('Continue Shopping') }}</a>
                    @if ($order->invoice)
                        <a href="/orders/{{ $order->id }}/invoice" class="accent">{{ __('Download Invoice') }}</a>
                    @endif
                </section>
            @endif
        </div>
    </div>
@endsection
