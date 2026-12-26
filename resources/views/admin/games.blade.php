@extends('admin.layout')
@section('title', $trash ? 'Game trash' : 'Games')
@section('content')
    <div class="between flex-wrap">
        <form class="flex gap-2">
            @if ($trash)<input type="hidden" name="trash" value="1">@endif
            <input name="q" placeholder="Game title" value="{{ request('q') }}">
            <button class="btn secondary compact">Search</button>
        </form>
        <div class="flex gap-2">
            @if ($trash)
                @if ($games->isNotEmpty())
                    <form method="post" action="{{ route('admin.games.empty-trash', [], false) }}"
                        data-confirm="Permanently remove ALL games in Trash from the website? This cannot be undone.">
                        @csrf
                        @method('DELETE')
                        <button class="btn compact text-pink-400"><i data-lucide="trash-2"></i>Empty Trash</button>
                    </form>
                @endif
                <a class="btn secondary compact" href="/admin/games">Back to games</a>
            @else
                <a class="btn secondary compact" href="/admin/games?trash=1"><i data-lucide="trash-2"></i>Trash</a>
                <a class="btn primary" href="/admin/games/create">Add game</a>
            @endif
        </div>
    </div>
    @if ($trash)
        <p>Deleted games stay available to existing owners until permanently removed. Restore a game as archived to list it again, or delete permanently to remove it completely from the website.</p>
    @endif
    @forelse($games as $game)
        <div class="panel between flex-wrap">
            <img src="{{ $game->cover }}" alt="" class="w-16 rounded-xl aspect-[2/3] object-cover">
            <div class="grow">
                <h3>{{ $game->title }}
                    @if ($trash)<span class="tag">Deleted {{ $game->deleted_at->format('d M Y') }}</span>
                    @elseif (! $game->active)<span class="tag">Archived</span>@endif
                </h3>
                @if ($game->active && !$game->is_checkout_demo)
                    <a class="accent text-sm" href="{{ route('games.show', $game->slug, false) }}">View in store</a>
                @endif
                <small>{{ $game->variants->sum('available_count') }} keys ·
                    {{ $game->variants->sum('sold_count') }} sold ·
                    v{{ $game->version ?: '1.0.0' }} ({{ $game->hasDownload() ? ($game->usesDownloadLink() ? 'Download link' : $game->formatted_file_size) : 'No download' }}) ·
                    <a class="accent" href="/admin/ownerships?game_id={{ $game->id }}">{{ $game->owners_count }} owners</a> ·
                    <a class="accent" href="/admin/downloads?game_id={{ $game->id }}">{{ $game->downloads_count }} downloads</a></small>
            </div>
            @if ($trash)
                <div class="flex flex-wrap gap-2">
                    <form method="post" action="{{ route('admin.games.restore', $game, false) }}">
                        @csrf
                        <button class="btn secondary compact">Restore as archived</button>
                    </form>
                    <form method="post" action="{{ route('admin.games.force', $game, false) }}"
                        data-confirm="Permanently delete “{{ $game->title }}” from the website? This cannot be undone.">
                        @csrf
                        @method('DELETE')
                        <button class="btn compact text-pink-400" aria-label="Delete permanently {{ $game->title }}"><i data-lucide="trash-2"></i>Delete permanently</button>
                    </form>
                </div>
            @else
                @if ($game->usesDownloadLink() && $game->hasDownload())
                    <a class="btn secondary compact" href="{{ route('admin.games.test-download', $game, false) }}"
                        rel="noreferrer" aria-label="Test download for {{ $game->title }}"><i data-lucide="download"></i>Test download</a>
                @endif
                @if ($game->is_coming_soon)
                    <span class="coming-soon"><i data-lucide="clock"></i> Coming Soon</span>
                @else
                    <b>{{ $game->canClaimFree() ? 'Free' : ($game->canPurchase() ? usd($game->cost) : ($game->usesDownloadLink() && !$game->is_available ? 'Sales off' : 'Sales unavailable')) }}</b>
                @endif
                <a class="accent text-sm" href="/admin/games/{{ $game->id }}/edit#download-settings">{{ $game->usesDownloadLink() ? 'Edit link' : 'Add link' }}</a>
                <div class="flex flex-wrap gap-2">
                    <a href="/admin/games/{{ $game->id }}/edit" class="btn secondary compact">Edit</a>
                    <form method="post" action="/admin/games/{{ $game->id }}/archive">
                        @csrf
                        <button class="btn compact">{{ $game->active ? 'Archive' : 'Restore' }}</button>
                    </form>
                    <form method="post" action="{{ route('admin.games.destroy', $game, false) }}"
                        data-confirm="Move “{{ $game->title }}” to Trash? This removes it from the store. Existing owners keep their downloads.">
                        @csrf
                        @method('DELETE')
                        <button class="btn compact text-pink-400" aria-label="Delete {{ $game->title }}"><i data-lucide="trash-2"></i>Delete</button>
                    </form>
                </div>
            @endif
        </div>
    @empty<div class="empty">No games found.</div>
    @endforelse
    {{ $games->links() }}
@endsection
