@forelse ($games as $game)
    @php($gameUrl = route('games.show', $game->slug, false))
    <div class="zip-suggestion">
        <a class="cart-line" href="{{ $gameUrl }}">
            <img width="52" src="{{ $game::thumbnail($game->cover) }}" alt="">
            <span>{{ $game->title }}
                @unless (in_array($game->id, $ownedGameIds, true))
                    @if ($game->canClaimFree())
                        <small class="price-free">{{ __('Free') }}</small>
                    @elseif ($game->canPurchase())
                        <small>{{ usd($game->cost) }}</small>
                    @endif
                @endunless
            </span>
        </a>
        @include('partials.game-action', ['linkToDetails' => true])
    </div>
@empty
    <span class="muted">{{ __('No matching games') }}</span>
@endforelse
