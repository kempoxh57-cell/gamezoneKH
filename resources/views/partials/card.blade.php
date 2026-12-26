@php
    $isOwned = in_array($game->id, $ownedGameIds ?? [], true);
    $params = ['slug' => $game->slug];
    if (request()->is('store') && request()->filled('platform')) {
        $params['platform'] = request()->integer('platform');
    }
    $gameUrl = route('games.show', $params, false);
@endphp
<article class="game-card publisher-card" data-card>
    <div class="card-media">
        <button type="button" class="icon preview-float" data-preview aria-label="{{ __('Game Preview') }} · {{ $game->title }}"><i data-lucide="images"></i></button>
    <a href="{{ $gameUrl }}" class="artwork"><img loading="lazy" decoding="async" width="600" height="900" src="{{ $game->cover }}"
            @if ($game->catalog_key) srcset="{{ $game::thumbnail($game->cover) }} 360w, {{ $game->cover }} 600w" sizes="(max-width: 680px) 46vw, (max-width: 1024px) 30vw, 260px" @endif
            alt="{{ $game->title }}">
        @if ($isOwned)
            <span class="owned-pill"><i data-lucide="shield-check"></i>{{ __('Owned') }}</span>
        @elseif ($game->saving && $game->canPurchase())
            <span class="cut">-{{ $game->saving }}%</span>
        @endif
        <span class="shine"></span>
    </a>
    @if($game->trailer)
        <button type="button" class="card-play" data-video="{{ $game->trailer }}" data-title="{{ $game->title }}"
                aria-label="{{ __('Watch Trailer') }} · {{ $game->title }}"><i data-lucide="play"></i></button>
    @endif
    </div>
    @include('partials.heart')
    <div class="card-info">
        <div class="between"><small>{{ __($game->categories->first()?->name ?? 'PC') }} ·
                {{ $game->primary()?->platform->name }}</small>
            @if ($game->rating)
                <small class="stars"><i data-lucide="star"></i>{{ number_format($game->rating, 1) }}</small>
            @endif
        </div>
        <a class="card-title" href="{{ $gameUrl }}">{{ $game->title }}</a>
        <div class="card-zip">
            <div class="between">
                @if ($isOwned)
                    <a href="/account/library?game={{ $game->id }}" class="accent text-xs">{{ __('View in Library') }}</a>
                @elseif ($game->canClaimFree())
                    @include('partials.price')
                @elseif ($game->canPurchase())
                    @include('partials.price')
                    <form action="/cart" method="post" data-add>@csrf
                        <input type="hidden" name="variant" value="{{ $game->primary()->id }}">
                        <button class="icon add" aria-label="{{ __('Add to Cart') }} · {{ $game->title }}"><i data-lucide="shopping-cart"></i></button>
                    </form>
                @endif
            </div>
            @include('partials.game-action', ['owned' => $isOwned])
        </div>
    </div>
    <template data-game-preview>
        <section class="game-preview">
            <img src="{{ $game::thumbnail($game->banner) }}" alt="">
            <div class="stack">
                <small>{{ $game->categories->pluck('name')->join(' · ') }} · {{ $game->primary()?->platform->name }}</small>
                <h2>{{ $game->title }}</h2>
                <p>{{ $game->summary }}</p>
                @if (!$isOwned && ($game->canPurchase() || $game->canClaimFree()))
                    @include('partials.price')
                @endif
                <div class="flex flex-wrap gap-3">
                    @include('partials.game-action', ['owned' => $isOwned])
                    @if ($game->trailer)
                        <button class="btn primary" data-video="{{ $game->trailer }}" data-title="{{ $game->title }}"><i data-lucide="play"></i>{{ __('Watch Trailer') }}</button>
                    @endif
                    @if (empty($linkToDetails))
                        <a class="btn secondary" href="{{ $gameUrl }}">{{ __('View Game Details') }}</a>
                    @endif
                </div>
            </div>
        </section>
    </template>
</article>
