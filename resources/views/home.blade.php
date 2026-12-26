@extends('layout')
@section('content')
    @if ($slides->count())
        <div class="intro" aria-hidden="true">
            <img src="/mark.svg" alt=""><span></span>
        </div>
        <section class="hero swiper" aria-label="{{ __('Featured Games') }}">
            <div class="swiper-wrapper">
                @foreach ($slides as $game)
                    @php($gameUrl = route('games.show', $game->slug, false))
                    @php($artwork = $bannerImages[$game->id] ?? $game->banner)
                    <div class="swiper-slide" @if (!$loop->first) inert @endif>
                        <div class="pan"><img class="scene" src="{{ $artwork }}" alt=""
                                @if(str_starts_with($artwork, '/games/real/')) srcset="{{ $game::thumbnail($artwork) }} 1080w, {{ $artwork }} 1920w" sizes="100vw" @endif
                                @if ($loop->first) fetchpriority="high" @else loading="lazy" @endif></div>
                        <div class="wrap stage">
                            <div class="hero-copy">
                                <div class="eyebrow"><span></span>{{ __('Spotlight') }}</div>
                                <h1 class="{{ mb_strlen($game->title) > 13 ? 'long' : '' }}"><a
                                        href="{{ $gameUrl }}">{{ $game->title }}</a></h1>
                                <div class="meta">
                                    @if ($game->rating)
                                        <span class="stars"><i
                                                data-lucide="star"></i>{{ number_format($game->rating, 1) }}</span><em></em>
                                    @endif
                                    @foreach ($game->categories->take(3) as $c)
                                        <a href="/store?category={{ $c->id }}">{{ __($c->name) }}</a>
                                        @unless ($loop->last)
                                            <b>•</b>
                                        @endunless
                                    @endforeach
                                    <em></em><span><i data-lucide="monitor"></i>{{ $game->primary()?->platform->name }}</span>
                                </div>
                                <p>{{ __($game->summary) }}</p>
                                @if (in_array($game->id, $ownedGameIds, true))
                                    <div class="price"><span class="owned-badge"><i data-lucide="shield-check"></i>{{ __('Owned') }}</span></div>
                                @elseif ($game->canPurchase() || $game->canClaimFree())
                                    @include('partials.price')
                                @endif
                                @include('partials.actions', ['linkToDetails' => true])
                            </div>
                            @if ($game->trailer)
                                <button class="watch" data-video="{{ $game->trailer }}" data-title="{{ $game->title }}"><span><i
                                            data-lucide="play"></i></span>{{ __('Watch Trailer') }}</button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="glow"></div>
            <div id="particles"></div>
            @if (count($slides) > 1)
                <div class="wrap playback">
                    <div class="progress-nav">
                        <button class="round prev" aria-label="Previous game"><i data-lucide="chevron-left"></i></button>
                        <button class="round next" aria-label="Next game"><i data-lucide="chevron-right"></i></button>
                        <b id="slide-number">01</b>
                        <div class="track">
                            <div></div>
                        </div><span>{{ sprintf('%02d', count($slides)) }}</span>
                        <button class="icon pause" aria-label="Pause slideshow"><i data-lucide="pause"></i></button>
                    </div>
                    <div class="thumbs">
                        @foreach ($slides as $g)
                            <button data-index="{{ $loop->index }}" class="{{ $loop->first ? 'selected' : '' }}"
                                aria-label="{{ $g->title }}"><img loading="lazy" src="{{ $g::thumbnail($bannerImages[$g->id] ?? $g->banner) }}" alt=""></button>
                        @endforeach
                    </div>
                </div>
            @endif
        </section>
    @elseif ($sections['Trending Games']->isEmpty())
        <div class="wrap empty">{{ __('No games available yet.') }}</div>
    @endif
    <div class="wrap">
        @foreach ($sections as $label => $games)
            @if ($loop->index === 4)
                <section class="shelf">
                    <div class="section-head">
                        <h2><i data-lucide="layout-grid"></i>{{ __('Browse by Categories') }}</h2>
                    </div>
                    <div class="genres">
                        @foreach ($categories as $c)
                            <a href="/store?category={{ $c->id }}"><i
                                    data-lucide="{{ ['swords', 'compass', 'gauge', 'skull', 'tent', 'crosshair', 'shield', 'trophy', 'plane', 'castle', 'globe'][$loop->index % 11] }}"></i>{{ __($c->name) }}<small>{{ $c->games_count }}</small></a>
                        @endforeach
                    </div>
                </section>
            @endif
            @if ($games->isNotEmpty())
                <section class="shelf {{ $loop->index === 1 ? 'flash' : '' }}">
                    <div class="section-head">
                        <h2><i
                                data-lucide="{{ ['flame', 'zap', 'trending-up', 'trophy', 'sparkles'][$loop->index] }}"></i>{{ __($label) }}
                        </h2>
                        @if ($loop->index === 1)
                            <time data-end="{{ $games->pluck('sale')->min('ends_at')?->getTimestamp() }}"></time>
                        @endif
                        <div class="rail-nav"><a
                                href="/store?show={{ ['featured', 'flash', 'popular', 'best', 'new'][$loop->index] }}">{{ __('View all') }}
                                <i data-lucide="arrow-right"></i></a>
                            <button class="round back" aria-label="Previous"><i data-lucide="chevron-left"></i></button><button
                                class="round forward" aria-label="Next"><i data-lucide="chevron-right"></i></button>
                        </div>
                    </div>
                    <div class="rail">
                        @foreach ($games as $game)
                            @include('partials.card', ['linkToDetails' => true])
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach
        @if ($slides->count())
            <section class="promo" style="--poster:url('{{ $slides->last()->banner }}')">
                <div>
                    @if ($hasOffers)
                        <h2>{{ __('Special Offers') }}</h2><a href="/store?show=offers" class="btn primary">{{ __('Explore deals') }} <i
                            data-lucide="arrow-right"></i></a>
                    @else
                        <h2>{{ $slides->last()->title }}</h2>
                        <a href="/games/{{ $slides->last()->slug }}" class="btn primary">{{ __('View Game Details') }} <i data-lucide="arrow-right"></i></a>
                    @endif
                </div>
            </section>
        @endif
        @if ($reviews->isNotEmpty())
            <section class="shelf">
                <div class="section-head">
                    <h2><i data-lucide="messages-square"></i>{{ __('Player Reviews') }}</h2>
                </div>
                <div class="grid md:grid-cols-3 gap-5">
                    @foreach ($reviews as $review)
                        <article class="panel"><span class="stars">{{ str_repeat('★', $review->rating) }}</span>
                            <p>“{{ $review->body }}”</p><b>{{ $review->user->name }}</b> · <a class="accent"
                                href="/games/{{ $review->game->slug }}">{{ $review->game->title }}</a>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif
        <section class="shelf panel newsletter between">
            <div>
                <h2>{{ __('Get the next drop') }}</h2>
                <p>{{ __('New releases and special offers in your inbox.') }}</p>
            </div>
            <form action="/subscribe" method="post" class="flex gap-2">@csrf<input type="email" name="email"
                    placeholder="{{ __('Your email') }}" required><button class="btn primary">{{ __('Subscribe') }}</button></form>
        </section>
    </div>
@endsection
