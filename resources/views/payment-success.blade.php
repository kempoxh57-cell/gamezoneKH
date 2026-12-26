@extends('layout')
@section('title', __('Payment Successful!'))
@section('content')
    <div class="wrap pay-page pay-complete" data-payment-success>
        <header class="payment-victory">
            <div class="pay-confetti" aria-hidden="true"></div>
            <div class="pay-check" aria-hidden="true">
                <svg viewBox="0 0 40 40" fill="none"><path d="M9 21L16 28L32 12" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </div>
            <h1>{{ __('Payment Successful!') }}</h1>
            <p>{{ __('Your games are ready') }} · {{ __('Lifetime Ownership Unlocked') }}</p>
            @if ($order->payment->provider === 'test')
                <span class="pay-demo">{{ __('Test mode') }} · {{ __('No funds transferred') }}</span>
            @endif
        </header>
        <section class="panel pay-delivery">
            <div class="pay-meta">
                <div><small>{{ __('Amount paid') }}</small><strong>{{ usd($order->total) }} USD</strong></div>
                <div><small>{{ __('Transaction ID') }}</small><b>{{ $order->payment->transaction_id ?? $order->payment->bank_reference ?? $order->reference }}</b></div>
                <a class="pay-back" href="/orders/{{ $order->id }}/invoice"><i data-lucide="receipt-text"></i>{{ __('Download Invoice') }}</a>
            </div>
            @foreach ($order->items as $item)
                @php($game = $item->variant?->game)
                <article class="pay-product">
                    <div class="pay-game">
                        <img src="{{ $game?->cover ?? '/mark.svg' }}" width="104" height="116" alt="{{ $item->title }}">
                        <div class="grow">
                            <span class="badge-lifetime"><i data-lucide="infinity"></i>{{ __('Lifetime Access') }}</span>
                            <h2>
                                @if ($game)
                                    <a href="/games/{{ $game->slug }}">{{ $item->title }}</a>
                                @else
                                    {{ $item->title }}
                                @endif
                            </h2>
                            <small>{{ $item->platform }} @if ($game) · v{{ $game->version }} @endif
                                @if ($game && $game->driveFileId() !== null && $game->hasDownload())
                                    · {{ __('Unlimited downloads') }}
                                @elseif ($game && $game->hasDownload())
                                    · {{ $game->usesDownloadLink() ? __('Download link') : 'ZIP '.$game->formatted_file_size }}
                                @endif
                            </small>
                        </div>
                        @if ($game && $order->ownerships->contains('game_id', $game->id) && ! $item->is_demo_zip)
                            @include('partials.game-action', ['owned' => true])
                        @else
                            <small>{{ __('File temporarily unavailable') }}</small>
                        @endif
                    </div>
                    @if ($item->keys->whereNotNull('sold_at')->isNotEmpty())
                        <details class="pay-keys">
                            <summary><i data-lucide="key-round"></i>{{ __('Activation keys') }} <i data-lucide="chevron-down"></i></summary>
                            @include('partials.keys')
                        </details>
                    @endif
                </article>
            @endforeach
            <div class="pay-links">
                <a href="/account/library" class="btn secondary"><i data-lucide="library"></i>{{ __('Go to My Library') }}</a>
                <a href="/store" class="btn">{{ __('Continue Shopping') }}<i data-lucide="arrow-right"></i></a>
            </div>
        </section>
        <small class="pay-foot">{{ __('Order reference') }} · {{ $order->reference }}</small>
    </div>
@endsection
