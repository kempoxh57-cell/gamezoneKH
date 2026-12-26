<form method="post" action="/wishlist/{{ $game->id }}" class="favorite" data-wish>@csrf<button
        aria-label="{{ __('Wishlist') }} · {{ $game->title }}" class="icon {{ in_array($game->id, $favorites) ? 'saved' : '' }}"
        data-heart="{{ $game->id }}"><i data-lucide="heart"></i></button></form>
