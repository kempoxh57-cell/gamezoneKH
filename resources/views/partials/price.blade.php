<div class="price">
    @if ($game->canClaimFree())
        <strong class="price-free">{{ __('Free') }}</strong>
    @else
        <strong>{{ usd($game->cost) }}</strong>
    @endif
    @if ($game->saving && !$game->is_free)
        <del>{{ usd($game->offer_price) }}</del><span class="cut">-{{ $game->saving }}%</span>
    @endif
</div>
