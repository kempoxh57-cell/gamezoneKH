@php($isOwned = in_array($game->id, $ownedGameIds ?? [], true))
<div class="actions {{ $isOwned ? 'owned-actions' : '' }}">
    @include('partials.game-action', ['owned' => $isOwned, 'choosePlatform' => isset($pick)])
    @if ($isOwned)
        <a href="/account/library?game={{ $game->id }}" class="btn secondary">
            <i data-lucide="library"></i>{{ __('View in Library') }}
        </a>
    @elseif ($game->canPurchase())
        <form action="/cart" method="post" data-add @if (isset($pick)) id="platform-order" @endif>
            @csrf
            <input type="hidden" name="expected" value="{{ $game->cost }}">
            @unless (isset($pick))
                <input type="hidden" name="variant" value="{{ $game->primary()->id }}">
            @endunless
            <button class="btn secondary" aria-label="{{ __('Add to Cart') }}" @if (isset($pick)) :disabled="!stock[variant]" @endif>
                <i data-lucide="shopping-cart"></i>{{ __('Add to Cart') }}
            </button>
        </form>
    @endif
    @include('partials.heart')
</div>
