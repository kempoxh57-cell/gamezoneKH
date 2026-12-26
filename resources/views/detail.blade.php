@extends('layout')
@section('title', $game->title)
@section('content')
    <div class="backdrop">
        <img src="{{ $game->banner }}" srcset="{{ $game::thumbnail($game->banner) }} 1080w, {{ $game->banner }} 1920w" sizes="100vw" alt="">
    </div>
    <div class="wrap page">
        <section class="details" x-data="{ variant: {{ $selected?->id ?? 0 }}, stock: {{ $game->variants->pluck('purchasable_count', 'id')->toJson() }} }">
            <div><img class="cover" src="{{ $game->cover }}" srcset="{{ $game::thumbnail($game->cover) }} 360w, {{ $game->cover }} 600w" sizes="(max-width: 640px) 90vw, 360px" alt="{{ $game->title }}">
                @if ($game->trailer)
                    <button class="btn secondary w-full mt-3" data-video="{{ $game->trailer }}" data-title="{{ $game->title }}"><i
                            data-lucide="play"></i>{{ __('Watch Trailer') }}</button>
                @endif
            </div>
            <div class="stack">
                <div class="meta">
                    @if ($game->rating)
                        <span class="stars">★ {{ number_format($game->rating, 1) }}</span>
                    @endif {{ $game->categories->pluck('name')->join(' · ') }}
                    @if (! $game->active)
                        <span class="badge-archived">{{ __('Archived') }}</span>
                    @endif
                </div>
                <h1>{{ $game->title }}</h1>
                <p>{{ __($game->summary) }}</p>
                <div class="facts">
                    @if ($game->edition)
                        <div><small>{{ __('Edition') }}</small>{{ $game->edition }}</div>
                    @endif
                    <div><small>{{ __('Platform') }}</small>PC · {{ $game->variants->pluck('platform.name')->join(', ') }}</div>
                    @if ($game->storage_size)
                        <div><small>{{ __('Storage') }}</small>{{ $game->storage_size }}</div>
                    @endif
                    @foreach (['Developer' => $game->developer, 'Publisher' => $game->publisher, 'Release date' => $game->release_date?->format('d M Y') ?? __('To be announced'), 'Activation region' => $game->region] as $k => $v)
                        <div><small>{{ __($k) }}</small>{{ $v }}</div>
                    @endforeach
                    @if ((!$game->is_coming_soon || $ownership) && $game->hasDownload())
                        <div><small>{{ __('Version') }}</small>v{{ $game->version ?: '1.0.0' }}</div>
                        @if ($game->archiveSize())
                            <div><small>{{ __('Download size') }}</small>{{ $game->formatted_file_size }}</div>
                        @endif
                        <div><small>{{ __('Access') }}</small>{{ __('Lifetime Ownership') }}</div>
                    @endif
                </div>
                @if ($ownership)
                    <div class="panel library-detail-banner stack">
                        <div class="between flex-wrap">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="owned-badge"><i data-lucide="shield-check"></i>{{ __('Owned') }}</span>
                                @if ($ownership->hasUpdate())
                                    <span class="badge-update" data-update-badge="{{ $game->id }}"><i data-lucide="sparkles"></i>{{ __('New Update Available') }}</span>
                                @endif
                            </div>
                            <small>{{ __('Purchased') }} {{ $ownership->purchased_at->format('d M Y') }} · {{ __('Downloads') }}: <strong data-dl-count="{{ $game->id }}">{{ $ownership->download_count }}</strong></small>
                        </div>
                        @if ($game->release_notes)
                            <small>{{ __('Latest release notes') }}: {{ $game->release_notes }}</small>
                        @endif
                    </div>
                @elseif ($game->canClaimFree())
                    @include('partials.price')
                @elseif ($game->canPurchase())
                    <div class="flex items-center gap-4"><select form="platform-order" name="variant" x-model="variant" aria-label="Platform" class="max-w-56">
                            @foreach ($game->variants as $variant)
                                <option value="{{ $variant->id }}" @selected($selected?->id === $variant->id)>{{ $variant->platform->name }}</option>
                            @endforeach
                        </select>
                        <span class="positive"><b x-text="stock[variant]">{{ $selected?->purchasable_count ?? 0 }}</b> {{ __('available') }}</span>
                    </div>
                    @include('partials.price')
                @endif
                @include('partials.actions', ['pick' => true])
            </div>
        </section>
        @if ($game->images->isNotEmpty())
            <div class="gallery">
                @foreach ($game->images as $image)
                    <button data-image="{{ $image->path }}"><img src="{{ $image->path }}" loading="lazy" decoding="async"
                            srcset="{{ $game::thumbnail($image->path) }} 560w, {{ $image->path }} 1680w" sizes="(max-width: 760px) 46vw, 23vw"
                            alt="{{ $game->title }} {{ $loop->iteration }}"></button>
                @endforeach
            </div>
        @endif
        <section class="shelf stack">
            <h2>{{ __('About this game') }}</h2>
            <p class="whitespace-pre-line">{{ $game->description }}</p>
        </section>
        @if ($game->requirements?->minimum || $game->requirements?->recommended)
            <section class="shelf stack">
                <h2>{{ __('System Requirements') }}</h2>
                <div class="grid gap-5 md:grid-cols-2">
                    @foreach (['minimum', 'recommended'] as $type)
                        @continue(empty($game->requirements->$type))
                        <div class="panel">
                            <h3>{{ __(ucfirst($type)) }}</h3>
                            @foreach ($game->requirements->$type as $name => $value)
                                <div class="data-row"><span>{{ $name }}</span>{{ $value }}</div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </section>
        @endif
        <section class="shelf stack">
            <h2>{{ __('Player Reviews') }} ({{ $game->review_count }})</h2>
            @foreach ($game->publishedReviews as $review)
                <div class="panel"><b>{{ $review->user->name }}</b> <span
                        class="stars">{{ str_repeat('★', $review->rating) }}</span>
                    <p>{{ $review->body }}</p>
                </div>
            @endforeach
            @if($ownership && ! $game->trashed())<form class="panel stack" action="/reviews/{{ $game->id }}" method="post">@csrf<h3>
                        {{ __('Review your purchase') }}</h3>
                    <select name="rating">
                        @foreach (range(5, 1) as $n)
                            <option value="{{ $n }}">{{ str_repeat('★', $n) }}</option>
                        @endforeach
                    </select>
                    <textarea name="body" required minlength="5" maxlength="800"></textarea><button class="btn primary">{{ __('Submit review') }}</button>
            </form>@endif
        </section>
        @if ($related->count())
            <section class="shelf">
                <div class="section-head">
                    <h2>{{ __('Related Games') }}</h2>
                </div>
                <div class="games">
                    @foreach ($related as $game)
                        @include('partials.card')
                    @endforeach
                </div>
            </section>
        @endif
    </div>
@endsection
