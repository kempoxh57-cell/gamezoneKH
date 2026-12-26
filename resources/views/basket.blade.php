@if (!$basket['count'])
    <div class="empty"><i data-lucide="shopping-cart"></i>
        <h3>{{ __('Your cart is empty') }}</h3><a href="/store" class="btn primary">{{ __('Explore games') }}</a>
    </div>
@else
    @foreach ($basket['items'] as $line)
        @php($g = $line->variant->game)
        <div class="cart-line">
            <img width="76" src="{{ $g->cover }}" alt="">
            <div class="grow"><b>{{ $g->title }}</b><small>{{ $line->variant->platform->name }} · {{ usd($g->cost) }}</small>
                <form action="/cart" method="post" data-update>@csrf<input type="hidden" name="variant"
                        value="{{ $line->game_platform_id }}">
                    @if ($g->is_coming_soon)
                        <small>{{ __('Coming Soon') }}</small>
                    @elseif ($g->hasDownload())
                        <small>{{ __('Lifetime Access') }}</small>
                    @else
                    <button class="icon" name="quantity" aria-label="Decrease"
                        value="{{ $line->quantity - 1 }}">−</button>{{ $line->quantity }}
                    <button class="icon" name="quantity" aria-label="Increase" value="{{ $line->quantity + 1 }}"
                        @disabled($line->quantity >= min($line->variant->available_count, 20))>+</button>
                    @endif
                    <button name="quantity" value="0" aria-label="Remove" class="icon ml-auto"><i
                            data-lucide="trash-2"></i></button>
                </form>
            </div>
        </div>
    @endforeach
    <form action="/coupon" method="post" class="flex gap-2 my-5" data-update>@csrf
        @if ($basket['cart']->coupon_id)
            <span class="grow">{{ $basket['coupon']?->code ?? __('Invalid coupon') }}</span><button
                class="accent">{{ __('Remove') }}</button>
        @else<input name="code" placeholder="{{ __('Coupon code') }}" required><button
                class="btn secondary">{{ __('Apply') }}</button>
        @endif
    </form>
    @include('partials.totals', ['summary' => $basket])
    <a href="/checkout" class="btn primary w-full mt-4">{{ __('Checkout') }} <i data-lucide="arrow-right"></i></a>
    <a class="btn w-full" href="/store">{{ __('Continue shopping') }}</a>
@endif
