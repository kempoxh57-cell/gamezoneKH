@extends('layout')
@section('title', __('Checkout'))
@section('content')
    <div class="wrap page stack">
        <h1>{{ __('Checkout') }}</h1>
        @if (!$summary['count'])
            <div class="empty">{{ __('Your cart is empty') }}<a class="btn primary" href="/store">{{ __('Store') }}</a></div>
        @elseif ($summary['items']->contains('variant.game.is_coming_soon', true))
            <div class="panel stack">
                <p>{{ __('Remove Coming Soon games from your cart before checkout.') }}</p>
                <a class="btn primary" href="/cart">{{ __('Edit cart') }}</a>
            </div>
        @else<div class="grid md:grid-cols-2 gap-6">
                <form action="/checkout" method="post" class="panel stack">@csrf
                    <h2>{{ __('Customer information') }}</h2>
                    <label>{{ __('Name') }}<input name="name" value="{{ auth()->user()->name }}" required></label>
                    <label>{{ __('Email') }}<input disabled value="{{ auth()->user()->email }}"></label>
                    <h3>{{ __('Payment method') }}</h3>
                    <label class="panel"><input type="radio" name="method" value="KHQR" checked> KHQR · USD</label>
                    <p>{{ __('Scan the QR code on the next page. Your games unlock automatically once payment is confirmed.') }}
                    </p>
                    <input type="hidden" name="expected" value="{{ $summary['total'] }}">
                    <button class="btn primary">{{ __('Confirm order') }} · {{ usd($summary['total']) }}</button>
                </form>
                <div class="panel stack">
                    <div class="between">
                        <h2>{{ __('Order summary') }}</h2><a href="/cart" @click.prevent="cart=true" class="accent">{{ __('Edit cart') }}</a>
                    </div>
                    @foreach ($summary['items'] as $line)
                        <div class="cart-line"><img width="64" src="{{ $line->variant->game->cover }}" alt="">
                            <div class="grow">{{ $line->variant->game->title }} ×
                                {{ $line->quantity }}<small>{{ $line->variant->platform->name }}</small>
                            </div>
                            {{ usd($line->variant->game->cost * $line->quantity) }}
                        </div>
                    @endforeach
                    @include('partials.totals')
                </div>
            </div>
        @endif
    </div>
@endsection
