@php
    $owned = $owned ?? in_array($game->id, $ownedGameIds ?? [], true);
    $comingSoon = $game->is_coming_soon && !$owned;
    $hasFile = !$comingSoon && $game->hasDownload();
    $canDownload = $hasFile && ($owned || $game->canClaimFree());
    $canBuy = !$owned && !$canDownload && $game->canPurchase();
    $browse = $linkToDetails ?? false;
    $adminTest = !$browse && !$canDownload && !$canBuy && $hasFile && $game->usesDownloadLink() && auth()->user()?->isAdmin();
@endphp
<div class="zip-control" @unless ($browse || $comingSoon) data-zip-game="{{ $game->id }}" @endunless>
    @if ($comingSoon)
        @if ($browse)
            <a class="coming-soon" href="{{ $gameUrl }}" data-game-link>
                <i data-lucide="clock"></i>{{ __('Coming Soon') }}
            </a>
        @else
            <span class="coming-soon"><i data-lucide="clock"></i>{{ __('Coming Soon') }}</span>
        @endif
    @elseif ($browse)
        <a class="btn primary zip-btn" href="{{ $gameUrl }}" data-game-link>
            @if ($owned || $game->is_free)
                <i data-lucide="download"></i>{{ __('Download') }}
            @else
                <i data-lucide="zap"></i>{{ __('Buy Now') }}
            @endif
        </a>
    @elseif ($canDownload && $owned)
        <a class="btn primary zip-btn" href="/library/{{ $game->id }}/download" data-download-game="{{ $game->id }}">
            <i data-lucide="download"></i>{{ __('Download') }}
        </a>
    @elseif ($canDownload)
        <form method="post" action="{{ route('games.download', $game, false) }}" data-free-download>
            @csrf
            <button type="submit" class="btn primary zip-btn" @auth data-download-game="{{ $game->id }}" @endauth>
                <i data-lucide="download"></i>{{ __('Download') }}
            </button>
        </form>
    @elseif ($canBuy)
        <form action="{{ $hasFile ? route('games.download', $game, false) : '/cart' }}" method="post" data-zip-checkout>
            @csrf
            <input type="hidden" name="expected" value="{{ $game->cost }}">
            <input type="hidden" name="variant" value="{{ ($choosePlatform ?? false) ? $selected->id : $game->primary()->id }}" @if ($choosePlatform ?? false) :value="variant" @endif>
            <button type="submit" name="buy" value="1" class="btn primary zip-btn" @if ($choosePlatform ?? false) :disabled="!stock[variant]" @endif>
                <i data-lucide="zap"></i>{{ __('Buy Now') }}
            </button>
        </form>
    @elseif ($adminTest)
        <a class="btn primary zip-btn" href="{{ route('admin.games.test-download', $game, false) }}" rel="noreferrer">
            <i data-lucide="download"></i>{{ __('Admin preview') }}
        </a>
    @else
        <button type="button" class="btn primary zip-btn" disabled>{{ __('Unavailable') }}</button>
    @endif
    @if (!$comingSoon && !$canDownload && !$canBuy && !$adminTest)
        <small class="zip-missing">{{ $hasFile ? __('Not for sale') : __('File temporarily unavailable') }}</small>
    @endif
</div>
